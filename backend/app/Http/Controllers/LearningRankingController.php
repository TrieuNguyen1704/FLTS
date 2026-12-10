<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\User;
use App\Services\LearningPoints;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Student activity page (R2) and class leaderboard (R3).
 *
 * The leaderboard compares students of one class section only; students see the top 10 plus their own
 * row, and classmates who chose "Ẩn danh" without name or avatar. The course lecturer sees every student
 * with real names (to follow the class) and can turn the leaderboard off for a section.
 */
class LearningRankingController
{
    private const TOP = 10;

    /**
     * Trả về thống kê điểm hoạt động và chuỗi ngày học của sinh viên hiện tại.
     */
    public function activity(Request $request, LearningPoints $points): JsonResponse
    {
        abort_unless($request->user()->role === 'student', 403);

        return response()->json($points->summary($request->user()->id, CarbonImmutable::today()));
    }

    /**
     * Liệt kê các khóa học và lớp học phần mà người dùng có quyền xem bảng xếp hạng.
     */
    public function scopes(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role === 'student') {
            $courses = $user->enrolledCourses()->orderBy('name')->get()->map(function (Course $course) {
                $section = ClassSection::find($course->pivot->class_section_id);

                return ['id' => $course->id, 'name' => $course->name, 'code' => $course->code,
                    'class_sections' => $section ? [ClassSectionController::present($section, withCode: false)] : []];
            });
        } else {
            abort_unless($user->role === 'lecturer', 403);
            $courses = $user->courses()->orderBy('name')->with('classSections')->get()->map(fn (Course $course) => [
                'id' => $course->id, 'name' => $course->name, 'code' => $course->code,
                'class_sections' => $course->classSections->map(fn ($section) => ClassSectionController::present($section, withCode: false))->values(),
            ]);
        }

        return response()->json(['courses' => $courses->values()]);
    }

    /**
     * Lấy bảng xếp hạng điểm học tập theo tuần hoặc tháng của một lớp học phần.
     */
    public function show(Request $request, Course $course, LearningPoints $points): JsonResponse
    {
        $data = $request->validate([
            'period' => ['nullable', 'in:week,month'],
            'class_section_id' => ['nullable', 'integer'],
        ]);
        $viewer = $request->user();
        $lecturer = $viewer->role === 'lecturer' && $course->lecturer_id === $viewer->id;
        if ($lecturer) {
            $section = isset($data['class_section_id'])
                ? $course->classSections()->whereKey($data['class_section_id'])->firstOrFail()
                : $course->classSections()->orderBy('id')->firstOrFail();
        } else {
            abort_unless($viewer->role === 'student', 403);
            $sectionId = CourseEnrollment::where('course_id', $course->id)->where('student_id', $viewer->id)->value('class_section_id');
            abort_unless($sectionId, 403);
            $section = ClassSection::findOrFail($sectionId);
        }

        $period = $data['period'] ?? 'week';
        $today = CarbonImmutable::today();
        $from = $period === 'month' ? $today->startOfMonth() : $today->subDays(6);
        $payload = [
            'course' => ['id' => $course->id, 'name' => $course->name],
            'class_section' => ClassSectionController::present($section, withCode: false),
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $today->toDateString(),
            'enabled' => (bool) $section->ranking_enabled,
            'viewer_is_lecturer' => $lecturer,
        ];
        if (!$section->ranking_enabled && !$lecturer) {
            return response()->json([...$payload, 'rows' => [], 'me' => null]);
        }

        $students = User::whereIn('id', CourseEnrollment::where('class_section_id', $section->id)->pluck('student_id'))->get();
        $totals = $points->totals($students->pluck('id')->all(), $from, $today, $section->id);
        $ordered = $students->sortBy(fn (User $student) => [-$totals[$student->id], mb_strtolower($student->name)])->values();
        $rows = [];
        $previous = null;
        $rank = 0;
        foreach ($ordered as $index => $student) {
            // Equal points share a rank ("1, 2, 2, 4").
            if ($previous !== $totals[$student->id]) {
                $rank = $index + 1;
                $previous = $totals[$student->id];
            }
            $isMe = $student->id === $viewer->id;
            $hidden = !$lecturer && !$isMe && $student->rankingAnonymous();
            $rows[] = [
                'rank' => $rank,
                'user_id' => $hidden ? null : $student->id,
                'name' => $hidden ? 'Ẩn danh' : $student->name,
                'avatar_url' => $hidden ? null : $student->avatar_url,
                'anonymous' => $student->rankingAnonymous(),
                'points' => $totals[$student->id],
                'is_me' => $isMe,
            ];
        }
        $me = collect($rows)->firstWhere('is_me', true);

        return response()->json([
            ...$payload,
            'student_count' => count($rows),
            'rows' => $lecturer ? $rows : array_slice($rows, 0, self::TOP),
            'me' => $me,
            // "Bạn đang ở top X%": share of the class at or above the viewer's rank.
            'me_top_percent' => $me ? (int) ceil($me['rank'] / max(1, count($rows)) * 100) : null,
        ]);
    }
}
