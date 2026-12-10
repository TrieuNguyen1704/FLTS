<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\User;
use App\Services\RagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CourseController
{
    /** Lấy danh sách khóa học phù hợp với vai trò của người dùng hiện tại. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role === 'lecturer') {
            $courses = Course::with('lecturer:id,name,email')->withCount('classSections')->where('lecturer_id', $user->id)->latest()->get();
        } elseif ($user->role === 'student') {
            $courses = Course::with('lecturer:id,name,email')->whereHas('students', fn ($q) => $q->where('users.id', $user->id))->latest()->get()
                ->each(fn (Course $course) => $this->presentForStudent($course, $user));
        } else {
            $courses = Course::with('lecturer:id,name,email')->latest()->get();
        }
        return response()->json(['courses' => $courses]);
    }

    /** Tạo khóa học mới thuộc quyền sở hữu của giảng viên đang đăng nhập. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $course = $request->user()->courses()->create($data);
        $course->setAttribute('class_sections', ClassSectionController::sectionsWithCounts($course));
        return response()->json(['course' => $course], 201);
    }

    /** Xem chi tiết thông tin khóa học kèm lớp học phần tương ứng với người dùng. */
    public function show(Request $request, Course $course): JsonResponse
    {
        $this->ensureCanAccess($request, $course);
        $course->load('lecturer:id,name,email');
        if ($request->user()->role === 'student') {
            $this->presentForStudent($course, $request->user());
        } else {
            $course->setAttribute('class_sections', ClassSectionController::sectionsWithCounts($course));
        }
        return response()->json(['course' => $course]);
    }

    /** Cập nhật thông tin cơ bản của khóa học. */
    public function update(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'code' => ['sometimes', 'required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $course->update($data);
        return response()->json(['course' => $course]);
    }

    /** Lấy danh sách sinh viên đã ghi danh vào khóa học kèm lớp học phần và số lượt làm bài. */
    public function students(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $students = $course->students()
            ->select('users.id', 'users.name', 'users.email', 'users.account_status', 'course_enrollments.created_at as enrolled_at')
            ->withCount(['quizAttempts as attempts_count' => function ($query) use ($course) {
                $query->whereHas('quiz.learningObject', function ($q) use ($course) {
                    $q->where('course_id', $course->id);
                });
            }])
            ->orderBy('course_enrollments.created_at', 'desc')
            ->get();
        $sections = $course->classSections()->get()->keyBy('id');
        $students->each(function (User $student) use ($sections) {
            $section = $sections->get($student->pivot?->class_section_id);
            $student->setAttribute('class_section', $section ? ClassSectionController::present($section, withCode: false) : null);
        });

        return response()->json(['students' => $students]);
    }

    /** Tìm kiếm tối đa 30 sinh viên đang hoạt động chưa ghi danh vào khóa học. */
    public function availableStudents(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['q'] ?? ''));

        $query = User::query()
            ->where('role', 'student')
            ->where('account_status', 'active')
            ->whereNotIn('id', $course->students()->select('users.id'));

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $students = $query->select('id', 'name', 'email')
            ->orderBy('name')
            ->limit(30)
            ->get();

        return response()->json(['students' => $students]);
    }

    /** Ghi danh thủ công một sinh viên vào lớp học phần mặc định của khóa học. */
    public function enroll(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate(['student_id' => ['required', 'integer', 'exists:users,id']]);
        $student = User::findOrFail($data['student_id']);
        if ($student->role !== 'student') {
            return response()->json(['message' => 'Chỉ có thể ghi danh tài khoản sinh viên.'], 422);
        }
        if ($student->account_status !== 'active') {
            return response()->json(['message' => 'Chỉ có thể ghi danh tài khoản sinh viên đang hoạt động.'], 422);
        }
        // Course-level enrollment keeps working: a new student lands in the primary section.
        $course->students()->syncWithoutDetaching([$student->id]);
        return response()->json([
            'message' => 'Đã ghi danh sinh viên vào khóa học.',
            'class_section' => $this->studentSection($course, $student),
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
                'account_status' => $student->account_status,
            ],
        ]);
    }

    /** Hủy ghi danh một sinh viên khỏi khóa học. */
    public function unenroll(Request $request, Course $course, User $student): JsonResponse
    {
        $this->ensureOwner($request, $course);
        if (!$course->students()->where('users.id', $student->id)->exists()) {
            return response()->json(['message' => 'Sinh viên không có trong khóa học này.'], 404);
        }
        $course->students()->detach($student->id);
        return response()->json(['message' => 'Đã hủy ghi danh sinh viên khỏi khóa học.']);
    }

    /** Cho phép sinh viên tự tham gia lớp học phần bằng mã ghi danh hợp lệ. */
    public function join(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'student', 403, 'Chỉ tài khoản sinh viên mới có thể tham gia khóa học.');
        if ($user->account_status !== 'active') {
            return response()->json(['message' => 'Tài khoản của bạn đang bị tạm khóa.'], 422);
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:32'],
            'enrollment_code' => ['nullable', 'string', 'max:32'],
        ]);
        $inputCode = trim($data['code'] ?? $data['enrollment_code'] ?? '');
        if (empty($inputCode)) {
            return response()->json(['message' => 'Vui lòng cung cấp mã ghi danh.'], 422);
        }

        // Codes belong to class sections; a course's original code became its default section's code.
        $section = ClassSection::where('enrollment_code', $inputCode)->first();
        if (!$section) {
            return response()->json(['message' => 'Mã tham gia không hợp lệ hoặc không tồn tại.'], 404);
        }
        $course = $section->course;

        if (!$section->is_enrollment_open) {
            return response()->json(['message' => 'Lớp học phần này hiện đã đóng nhận sinh viên mới.'], 422);
        }

        $current = $course->sectionOf($user);
        if ($current && $current->id !== $section->id) {
            return response()->json([
                'message' => "Bạn đã thuộc lớp {$current->name} của khóa học này nên không thể tham gia thêm lớp khác.",
                'class_section' => ClassSectionController::present($current, withCode: false),
            ], 422);
        }
        if ($current) {
            return response()->json([
                'message' => 'Bạn đã tham gia lớp này từ trước.',
                'course' => $course->load('lecturer:id,name,email')->makeHidden(['enrollment_code', 'is_enrollment_open']),
                'class_section' => ClassSectionController::present($current, withCode: false),
            ]);
        }

        $course->students()->attach($user->id, ['class_section_id' => $section->id]);

        return response()->json([
            'message' => 'Tham gia lớp học phần thành công!',
            'course' => $course->load('lecturer:id,name,email')->makeHidden(['enrollment_code', 'is_enrollment_open']),
            'class_section' => ClassSectionController::present($section, withCode: false),
        ]);
    }

    /** Tạo lại mã ghi danh mới cho lớp học phần chính của khóa học. */
    public function regenerateEnrollmentCode(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $primary = $course->primarySection();
        $primary->update(['enrollment_code' => ClassSection::generateEnrollmentCode()]);
        $course->syncLegacyEnrollmentFields();

        return response()->json([
            'message' => 'Đã tạo mã ghi danh mới.',
            'enrollment_code' => $primary->enrollment_code,
            'class_section' => ClassSectionController::present($primary->fresh()),
        ]);
    }

    /** Đóng hoặc mở trạng thái cho phép ghi danh trên lớp học phần chính của khóa học. */
    public function toggleEnrollment(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $primary = $course->primarySection();
        $isOpen = !$primary->is_enrollment_open;
        $primary->update(['is_enrollment_open' => $isOpen]);
        $course->syncLegacyEnrollmentFields();

        return response()->json([
            'message' => $isOpen ? 'Đã mở ghi danh khóa học.' : 'Đã khóa ghi danh khóa học.',
            'is_enrollment_open' => $isOpen,
            'class_section' => ClassSectionController::present($primary->fresh()),
        ]);
    }

    /** Xóa khóa học, toàn bộ dữ liệu liên quan, vector tìm kiếm và tệp tài liệu đính kèm. */
    public function destroy(Request $request, Course $course, RagService $rag): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate(['confirmation' => ['required', 'string']]);
        if (!hash_equals($course->code, $data['confirmation'])) {
            return response()->json(['message' => 'Mã xác nhận không khớp với mã khóa học.'], 422);
        }

        // Deleting while a worker can still write results would leave files or vectors without their parent course.
        if ($course->documents()->where('processing_status', 'processing')->exists()
            || $course->learningObjects()->whereHas('generationRuns', fn ($query) => $query->whereIn('status', ['queued', 'generating']))->exists()) {
            return response()->json(['message' => 'Khóa học đang có tác vụ xử lý. Vui lòng chờ tác vụ kết thúc trước khi xóa.'], 409);
        }

        $documents = $course->documents()->get(['stored_path', 'processing_status']);
        $hasVectors = $documents->whereIn('processing_status', ['processed', 'failed'])->isNotEmpty();

        try {
            DB::transaction(function () use ($course, $rag, $hasVectors) {
                // Rows that point at class sections go first. Enrollments and learning objects reference a
                // section with ON DELETE RESTRICT, and MySQL rejects the course -> class_sections cascade
                // while they still exist (SQLite happens to order the cascade differently).
                $course->learningObjects()->delete();
                DB::table('course_enrollments')->where('course_id', $course->id)->delete();
                $course->delete();
                // Vectors are removed last inside the transaction: if Chroma fails, every row above is
                // rolled back, so the course is never left without its search index or the reverse.
                if ($hasVectors) {
                    $rag->deleteCourseVectors($course);
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'Chưa thể xóa khóa học vì kho tìm kiếm hoặc cơ sở dữ liệu đang không khả dụng. Dữ liệu chưa bị thay đổi.'], 503);
        }

        // Files go only after the database commit. A file that cannot be removed is logged and left as an
        // orphan on disk instead of blocking a deletion that already happened.
        $paths = $documents->pluck('stored_path')->filter()->values()->all();
        if ($paths !== [] && !Storage::disk('local')->delete($paths)) {
            Log::warning('Course deleted but some document files could not be removed.', ['course_id' => $course->id, 'paths' => $paths]);
        }

        return response()->json(['message' => 'Đã xóa khóa học và dữ liệu liên quan.']);
    }

    /** Ẩn mã ghi danh khóa học và gắn thông tin lớp học phần riêng của sinh viên. */
    private function presentForStudent(Course $course, User $student): void
    {
        $course->makeHidden(['enrollment_code', 'is_enrollment_open']);
        $course->setAttribute('class_section', $this->studentSection($course, $student));
    }

    /** Lấy thông tin lớp học phần hiện tại của sinh viên trong khóa học (không kèm mã tham gia). */
    private function studentSection(Course $course, User $student): ?array
    {
        $section = $course->sectionOf($student);

        return $section ? ClassSectionController::present($section, withCode: false) : null;
    }

    /** Kiểm tra người dùng hiện tại có phải giảng viên sở hữu khóa học hay không. */
    private function ensureOwner(Request $request, Course $course): void
    {
        // Route role middleware is not enough: a lecturer must not modify another lecturer's course.
        abort_unless($request->user()->role === 'lecturer' && $course->lecturer_id === $request->user()->id, 403);
    }

    /** Kiểm tra quyền truy cập khóa học của quản trị viên, giảng viên sở hữu hoặc sinh viên đã ghi danh. */
    private function ensureCanAccess(Request $request, Course $course): void
    {
        $user = $request->user();
        if ($user->role === 'admin' || ($user->role === 'lecturer' && $course->lecturer_id === $user->id)) {
            return;
        }
        // Student visibility is granted by the pivot table, not by a frontend-only filter.
        abort_unless($user->role === 'student' && $course->students()->where('users.id', $user->id)->exists(), 403);
    }
}
