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
 * Personal profile pages. Who can see whom:
 * - students of the same class section see each other, unless the owner hid the profile or is anonymous
 *   on the leaderboard;
 * - a lecturer sees the students of their own courses, always;
 * - students see the lecturer of a course they take.
 * Contact details come from User::contactDetails(): e-mail only when its owner shares it.
 */
class ProfileController
{
    /**
     * Hiển thị hồ sơ cá nhân của người dùng theo quyền truy cập giữa bạn cùng lớp và giảng viên.
     */
    public function show(Request $request, User $user, LearningPoints $points): JsonResponse
    {
        $viewer = $request->user();
        $self = $viewer->id === $user->id;
        $lecturerOfStudent = $viewer->role === 'lecturer' && $user->role === 'student'
            && CourseEnrollment::where('student_id', $user->id)->whereIn('course_id', $viewer->courses()->select('id'))->exists();
        $sharedSections = $viewer->role === 'student' && $user->role === 'student'
            ? $this->sectionIds($viewer)->intersect($this->sectionIds($user))->values()
            : collect();
        $teacherOfViewer = $viewer->role === 'student' && $user->role === 'lecturer'
            && CourseEnrollment::where('student_id', $viewer->id)->whereIn('course_id', $user->courses()->select('id'))->exists();
        abort_unless($self || $lecturerOfStudent || $sharedSections->isNotEmpty() || $teacherOfViewer, 403, 'Bạn chỉ xem được hồ sơ của bạn cùng lớp và giảng viên của mình.');

        $profile = $user->profile ?? [];
        $hidden = !$self && !$lecturerOfStudent && $user->role === 'student'
            && (($profile['profile_visible'] ?? true) === false || $user->rankingAnonymous());
        abort_if($hidden, 403, 'Bạn này đã ẩn hồ sơ cá nhân.');

        $payload = [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'avatar_url' => $user->avatar_url,
            'cover_url' => $user->cover_url,
            'bio' => $profile['bio'] ?? null,
            'links' => $profile['links'] ?? [],
            'contact' => $user->contactDetails(),
            'is_me' => $self,
            'joined_at' => $user->created_at?->toDateString(),
        ];
        if ($user->role === 'student') {
            $summary = $points->summary($user->id, CarbonImmutable::today());
            $payload['activity'] = ['streak' => $summary['streak'], 'heatmap' => $summary['heatmap']];
            // Rank and points are already public on the class leaderboard; show them for one class the viewer shares.
            $sectionId = $sharedSections->first()
                ?? ($lecturerOfStudent || $self ? CourseEnrollment::where('student_id', $user->id)
                    ->when(!$self, fn ($query) => $query->whereIn('course_id', $viewer->courses()->select('id')))
                    ->value('class_section_id') : null);
            $payload['class'] = $sectionId ? $this->classStanding($user, ClassSection::with('course')->find($sectionId), $points) : null;
        } else {
            $payload['courses'] = $user->courses()->orderBy('name')->get(['id', 'name', 'code'])
                ->map(fn (Course $course) => ['id' => $course->id, 'name' => $course->name, 'code' => $course->code])->values();
        }

        return response()->json(['profile' => $payload]);
    }

    /**
     * Lấy danh sách giảng viên và bạn cùng lớp học phần của sinh viên trong khóa học.
     */
    public function members(Request $request, Course $course): JsonResponse
    {
        $viewer = $request->user();
        $sectionId = CourseEnrollment::where('course_id', $course->id)->where('student_id', $viewer->id)->value('class_section_id');
        abort_unless($viewer->role === 'student' && $sectionId, 403);
        $lecturer = $course->lecturer;
        $classmates = User::whereIn('id', CourseEnrollment::where('class_section_id', $sectionId)->select('student_id'))
            ->orderBy('name')->get()
            ->map(function (User $student) use ($viewer) {
                $visible = $student->id === $viewer->id || (($student->profile['profile_visible'] ?? true) !== false && !$student->rankingAnonymous());

                return [
                    'id' => $student->id,
                    'name' => $student->name,
                    'avatar_url' => $student->avatar_url,
                    'is_me' => $student->id === $viewer->id,
                    // Hidden profiles stay in the roster (it is the class list) but cannot be opened.
                    'profile_visible' => $visible,
                    'contact' => $visible ? $student->contactDetails() : null,
                ];
            })->values();

        return response()->json([
            'lecturer' => $lecturer ? [
                'id' => $lecturer->id, 'name' => $lecturer->name, 'avatar_url' => $lecturer->avatar_url, 'contact' => $lecturer->contactDetails(),
            ] : null,
            'class_section' => ClassSection::find($sectionId)?->only(['id', 'name']),
            'members' => $classmates,
        ]);
    }

    /**
     * Lấy danh sách ID các lớp học phần mà sinh viên đang theo học.
     */
    private function sectionIds(User $user)
    {
        return CourseEnrollment::where('student_id', $user->id)->pluck('class_section_id')->filter();
    }

    /**
     * Tính thứ hạng và điểm tháng hiện tại của sinh viên trong một lớp học phần.
     */
    private function classStanding(User $user, ?ClassSection $section, LearningPoints $points): ?array
    {
        if (!$section || !$section->ranking_enabled) {
            return $section ? ['course' => $section->course?->name, 'class_section' => $section->name, 'rank' => null, 'month_points' => null, 'student_count' => null] : null;
        }
        $today = CarbonImmutable::today();
        $studentIds = CourseEnrollment::where('class_section_id', $section->id)->pluck('student_id')->all();
        $totals = $points->totals($studentIds, $today->startOfMonth(), $today, $section->id);
        $mine = $totals[$user->id] ?? 0.0;

        return [
            'course' => $section->course?->name,
            'class_section' => $section->name,
            'month_points' => $mine,
            // Same ranking rule as the leaderboard: equal points share a rank.
            'rank' => 1 + count(array_filter($totals, fn ($value) => $value > $mine)),
            'student_count' => count($studentIds),
        ];
    }
}
