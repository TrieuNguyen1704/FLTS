<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\LearningObject;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Epic "Lớp học phần" C2: one place that decides which class section a request may touch.
 *
 * - Students only reach learning objects of their own section; anything else is a 404, the same
 *   answer as a missing object, so section membership of other classes is not revealed.
 * - Lecturers create learning objects for an explicit section of their course; a course that still
 *   has a single section keeps working without the field, so the pre-C3 frontend is not broken.
 * - Lecturer analytics accept an optional class_section_id filter that must belong to the course.
 */
class ClassSectionScope
{
    /**
     * Lấy ID lớp học phần mà sinh viên đang theo học trong khóa học, hoặc null nếu chưa ghi danh.
     */
    public function studentSectionId(Course $course, User $student): ?int
    {
        $id = CourseEnrollment::where('course_id', $course->id)->where('student_id', $student->id)->value('class_section_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Đảm bảo sinh viên đã ghi danh vào khóa học (403 nếu chưa) và học liệu thuộc đúng lớp học phần của sinh viên (404 nếu sai).
     */
    public function ensureStudentCanReach(Course $course, User $student, LearningObject $object): void
    {
        $sectionId = $this->studentSectionId($course, $student);
        abort_if($sectionId === null, 403);
        abort_unless((int) $object->class_section_id === $sectionId, 404);
    }

    /**
     * Xác định lớp học phần hợp lệ khi giảng viên tạo mới học liệu từ dữ liệu request.
     */
    public function sectionForCreation(Request $request, Course $course): ClassSection
    {
        $request->validate(['class_section_id' => ['nullable', 'integer']]);
        $id = $request->input('class_section_id');
        if ($id === null) {
            $sections = $course->classSections()->limit(2)->get();
            if ($sections->count() === 1) {
                return $sections->first();
            }
            throw ValidationException::withMessages(['class_section_id' => 'Vui lòng chọn lớp học phần cho học liệu này.']);
        }

        $section = $course->classSections()->whereKey($id)->first();
        if (!$section) {
            throw ValidationException::withMessages(['class_section_id' => 'Lớp học phần không thuộc khóa học này.']);
        }

        return $section;
    }

    /**
     * Đọc bộ lọc tùy chọn theo class_section_id từ query string cho màn hình thống kê của giảng viên.
     */
    public function optionalFilter(Request $request, Course $course): ?ClassSection
    {
        $request->validate(['class_section_id' => ['nullable', 'integer']]);
        $id = $request->query('class_section_id');
        if ($id === null || $id === '') {
            return null;
        }
        $section = $course->classSections()->whereKey($id)->first();
        abort_unless($section !== null, 404);

        return $section;
    }

    /**
     * Chuyển đổi bản ghi lớp học phần sang mảng dữ liệu rút gọn để trả về API.
     */
    public static function present(?ClassSection $section): ?array
    {
        return $section ? ['id' => $section->id, 'name' => $section->name, 'code' => $section->code] : null;
    }
}
