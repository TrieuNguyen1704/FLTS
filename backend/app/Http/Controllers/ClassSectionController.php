<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Epic "Lớp học phần" C1: the course owner manages class sections and their students.
 * Learning objects and analytics per section arrive in C2.
 */
class ClassSectionController
{
    /** Lấy danh sách các lớp học phần kèm số lượng sinh viên và học liệu của khóa học. */
    public function index(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);

        return response()->json(['class_sections' => $this->sectionsWithCounts($course)]);
    }

    /** Tạo một lớp học phần mới trong khóa học. */
    public function store(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate($this->rules($course), $this->messages());
        $section = $course->classSections()->create($data);

        return response()->json([
            'message' => 'Đã tạo lớp học phần.',
            'class_section' => $this->present($section->fresh()),
        ], 201);
    }

    /** Cập nhật thông tin của một lớp học phần thuộc khóa học. */
    public function update(Request $request, Course $course, ClassSection $classSection): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate($this->rules($course, $classSection, partial: true), $this->messages());
        $classSection->update($data);

        return response()->json([
            'message' => 'Đã cập nhật lớp học phần.',
            'class_section' => $this->present($classSection->fresh()),
        ]);
    }

    /** Xóa lớp học phần nếu không phải lớp duy nhất và không còn sinh viên hay học liệu. */
    public function destroy(Request $request, Course $course, ClassSection $classSection): JsonResponse
    {
        $this->ensureOwner($request, $course);
        if ($course->classSections()->count() <= 1) {
            return response()->json(['message' => 'Khóa học phải có ít nhất một lớp học phần.'], 422);
        }
        if ($classSection->students()->exists()) {
            return response()->json(['message' => 'Không thể xóa lớp còn sinh viên. Hãy bớt sinh viên khỏi lớp trước.'], 422);
        }
        if ($classSection->learningObjects()->exists()) {
            return response()->json(['message' => 'Không thể xóa lớp còn học liệu.'], 422);
        }

        DB::transaction(function () use ($course, $classSection) {
            $classSection->delete();
            // Deleting the primary section promotes the next one; the legacy course columns follow it.
            $course->syncLegacyEnrollmentFields();
        });

        return response()->json(['message' => 'Đã xóa lớp học phần.']);
    }

    /** Tạo mới mã tham gia cho lớp học phần và đồng bộ trường kế thừa của khóa học. */
    public function regenerateEnrollmentCode(Request $request, Course $course, ClassSection $classSection): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $classSection->update(['enrollment_code' => ClassSection::generateEnrollmentCode()]);
        $course->syncLegacyEnrollmentFields();

        return response()->json([
            'message' => 'Đã tạo mã tham gia mới cho lớp.',
            'enrollment_code' => $classSection->enrollment_code,
            'class_section' => $this->present($classSection->fresh()),
        ]);
    }

    /** Bật hoặc tắt trạng thái cho phép sinh viên tham gia lớp học phần. */
    public function toggleEnrollment(Request $request, Course $course, ClassSection $classSection): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $classSection->update(['is_enrollment_open' => !$classSection->is_enrollment_open]);
        $course->syncLegacyEnrollmentFields();

        return response()->json([
            'message' => $classSection->is_enrollment_open ? 'Đã mở tham gia cho lớp.' : 'Đã đóng tham gia cho lớp.',
            'is_enrollment_open' => $classSection->is_enrollment_open,
            'class_section' => $this->present($classSection->fresh()),
        ]);
    }

    /** Lấy danh sách sinh viên đang theo học trong lớp học phần. */
    public function students(Request $request, Course $course, ClassSection $classSection): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $students = $classSection->students()
            ->select('users.id', 'users.name', 'users.email', 'users.account_status', 'course_enrollments.created_at as enrolled_at')
            ->orderBy('users.name')
            ->get()
            ->map(fn (User $student) => [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
                'account_status' => $student->account_status,
                'enrolled_at' => $student->enrolled_at,
            ]);

        return response()->json(['class_section' => $this->present($classSection), 'students' => $students]);
    }

    /** Thêm một sinh viên đang hoạt động vào lớp học phần. */
    public function addStudent(Request $request, Course $course, ClassSection $classSection): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate(['student_id' => ['required', 'integer', 'exists:users,id']]);
        $student = User::findOrFail($data['student_id']);
        if ($student->role !== 'student' || $student->account_status !== 'active') {
            return response()->json(['message' => 'Chỉ có thể thêm tài khoản sinh viên đang hoạt động.'], 422);
        }

        $current = $course->sectionOf($student);
        if ($current && $current->id !== $classSection->id) {
            // Decision 1 of the epic: one section per student per course.
            return response()->json([
                'message' => "Sinh viên đã thuộc lớp {$current->name} của khóa học này.",
                'class_section' => $this->present($current),
            ], 422);
        }
        if (!$current) {
            $course->students()->attach($student->id, ['class_section_id' => $classSection->id]);
        }

        return response()->json([
            'message' => $current ? 'Sinh viên đã ở trong lớp này.' : 'Đã thêm sinh viên vào lớp.',
            'student' => ['id' => $student->id, 'name' => $student->name, 'email' => $student->email, 'account_status' => $student->account_status],
            'class_section' => $this->present($classSection),
        ], $current ? 200 : 201);
    }

    /** Xóa sinh viên khỏi lớp học phần và hủy ghi danh khỏi khóa học. */
    public function removeStudent(Request $request, Course $course, ClassSection $classSection, User $student): JsonResponse
    {
        $this->ensureOwner($request, $course);
        if (!$classSection->students()->where('users.id', $student->id)->exists()) {
            return response()->json(['message' => 'Sinh viên không có trong lớp này.'], 404);
        }
        $course->students()->detach($student->id);

        return response()->json(['message' => 'Đã bớt sinh viên khỏi lớp.']);
    }

    /** Chuẩn hóa dữ liệu lớp học phần theo định dạng thống nhất cho API. */
    public static function present(ClassSection $section, bool $withCode = true): array
    {
        $payload = [
            'id' => $section->id,
            'course_id' => $section->course_id,
            'name' => $section->name,
            'code' => $section->code,
            'ranking_enabled' => (bool) ($section->ranking_enabled ?? true),
        ];
        if ($withCode) {
            $payload['enrollment_code'] = $section->enrollment_code;
            $payload['is_enrollment_open'] = (bool) $section->is_enrollment_open;
        }
        foreach (['students_count', 'learning_objects_count'] as $count) {
            if (isset($section->{$count})) {
                $payload[$count] = (int) $section->{$count};
            }
        }

        return $payload;
    }

    /** Lấy toàn bộ lớp học phần của khóa học kèm số lượng sinh viên và học liệu. */
    public static function sectionsWithCounts(Course $course): array
    {
        return $course->classSections()->withCount(['students', 'learningObjects'])->get()
            ->map(fn (ClassSection $section) => self::present($section))->all();
    }

    /** Trả về các quy tắc kiểm tra dữ liệu khi tạo hoặc cập nhật lớp học phần. */
    private function rules(Course $course, ?ClassSection $section = null, bool $partial = false): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];
        $unique = fn (string $column) => Rule::unique('class_sections', $column)
            ->where('course_id', $course->id)
            ->ignore($section?->id);

        return [
            'name' => [...$required, 'string', 'max:120', $unique('name')],
            'code' => [...$required, 'string', 'max:30', 'regex:/^[A-Za-z0-9._-]+$/', $unique('code')],
            'ranking_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /** Trả về thông báo lỗi tiếng Việt cho biểu mẫu lớp học phần. */
    private function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên lớp.',
            'name.unique' => 'Khóa học đã có lớp mang tên này.',
            'name.max' => 'Tên lớp tối đa 120 ký tự.',
            'code.required' => 'Vui lòng nhập mã lớp.',
            'code.unique' => 'Khóa học đã có lớp mang mã này.',
            'code.max' => 'Mã lớp tối đa 30 ký tự.',
            'code.regex' => 'Mã lớp chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.',
        ];
    }

    /** Kiểm tra người dùng hiện tại có phải giảng viên sở hữu khóa học hay không. */
    private function ensureOwner(Request $request, Course $course): void
    {
        abort_unless($request->user()->role === 'lecturer' && $course->lecturer_id === $request->user()->id, 403);
    }
}
