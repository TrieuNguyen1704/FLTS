<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Learning points, streaks and the activity heatmap (R2, R3), computed from what is already stored:
 * learning_events and flashcard_review_logs. Nothing is written, so the rules can change freely.
 *
 * Points per day, before the streak multiplier:
 * - quiz_completed: score / 10 (max 10); only the first 2 attempts of one quiz per day count.
 * - flashcard_test_completed: score / 10; first 2 per test per day.
 * - mindmap_completed, slide_completed: 2; once per learning object per day.
 * - one flashcard review: 1; at most 40 per day.
 * Multiplier: 1 + 0.1 × (streak − 1), at most 2. A streak is consecutive days with any learning activity.
 */
class LearningPoints
{
    public const DAILY_CARD_CAP = 40;

    public const ATTEMPTS_PER_DAY = 2;

    public const COMPLETION_POINTS = 2;

    public const MAX_MULTIPLIER = 2.0;

    public const STREAK_STEP = 0.1;

    private const SCORED = ['quiz_completed', 'flashcard_test_completed'];

    private const COMPLETIONS = ['mindmap_completed', 'slide_completed'];

    /**
     * Tính tổng điểm học tập của từng người dùng trong khoảng thời gian [from, to], có thể lọc theo lớp học phần.
     *
     * @param  array<int>  $userIds
     * @return array<int, float> user id => points (rounded to 1 decimal)
     */
    public function totals(array $userIds, CarbonImmutable $from, CarbonImmutable $to, ?int $classSectionId = null): array
    {
        $daily = $this->dailyRaw($userIds, $from, $to, $classSectionId);
        // The streak counts activity anywhere, so it is read from 10 days earlier (the multiplier caps at 11 days).
        $active = $this->activeDays($userIds, $from->subDays(10), $to);
        $totals = array_fill_keys($userIds, 0.0);
        foreach ($daily as $userId => $days) {
            foreach ($days as $date => $raw) {
                $totals[$userId] += $raw * $this->multiplier($this->streakEndingOn($active[$userId] ?? [], $date));
            }
        }

        return array_map(fn ($points) => round($points, 1), $totals);
    }

    /**
     * Tổng hợp thông tin chuỗi ngày học, điểm hôm nay, điểm tháng và bản đồ nhiệt hoạt động của sinh viên.
     */
    public function summary(int $userId, CarbonImmutable $today): array
    {
        $active = $this->activeDays([$userId], $today->subDays(182), $today)[$userId] ?? [];
        $todayKey = $today->toDateString();
        // Today without activity yet does not break the streak until the day is over.
        $streak = $this->streakEndingOn($active, $todayKey) ?: $this->streakEndingOn($active, $today->subDay()->toDateString());
        $raw = $this->dailyRaw([$userId], $today, $today)[$userId][$todayKey] ?? 0.0;
        $multiplier = $this->multiplier(isset($active[$todayKey]) ? $streak : $streak + 1);
        $cards = $this->reviewCounts([$userId], $today, $today)[$userId][$todayKey] ?? 0;

        return [
            'streak' => $streak,
            'today' => [
                'raw_points' => round($raw, 1),
                'multiplier' => round($multiplier, 1),
                'points' => round($raw * $multiplier, 1),
                'cards_reviewed' => min($cards, self::DAILY_CARD_CAP),
                'card_goal' => self::DAILY_CARD_CAP,
                'activities' => $active[$todayKey] ?? 0,
            ],
            'month_points' => $this->totals([$userId], $today->startOfMonth(), $today)[$userId] ?? 0.0,
            'month_resets_in_days' => (int) $today->diffInDays($today->endOfMonth()->startOfDay()) + 1,
            'heatmap' => collect($active)->map(fn ($count, $date) => ['date' => $date, 'count' => $count])->values()->all(),
            'rules' => [
                'daily_card_cap' => self::DAILY_CARD_CAP,
                'attempts_per_day' => self::ATTEMPTS_PER_DAY,
                'completion_points' => self::COMPLETION_POINTS,
                'max_multiplier' => self::MAX_MULTIPLIER,
                'streak_step' => self::STREAK_STEP,
            ],
        ];
    }

    /**
     * Tính hệ số nhân điểm thưởng dựa trên độ dài chuỗi ngày học liên tiếp.
     */
    public function multiplier(int $streak): float
    {
        return min(self::MAX_MULTIPLIER, 1 + self::STREAK_STEP * max(0, $streak - 1));
    }

    /**
     * Đếm số ngày có hoạt động học tập liên tiếp kết thúc tại ngày chỉ định.
     *
     * @param  array<string, int>  $active  date => activity count
     */
    public function streakEndingOn(array $active, string $date): int
    {
        $streak = 0;
        $day = CarbonImmutable::parse($date);
        while (isset($active[$day->toDateString()])) {
            $streak++;
            $day = $day->subDay();
        }

        return $streak;
    }

    /**
     * Tính điểm thô hằng ngày của từng người dùng trước khi nhân hệ số chuỗi ngày học.
     *
     * @return array<int, array<string, float>> user => date => raw points
     */
    private function dailyRaw(array $userIds, CarbonImmutable $from, CarbonImmutable $to, ?int $classSectionId = null): array
    {
        $events = DB::table('learning_events')
            ->whereIn('user_id', $userIds)
            ->whereIn('event_type', [...self::SCORED, ...self::COMPLETIONS])
            ->whereBetween('occurred_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($classSectionId, fn ($query) => $query->where('class_section_id', $classSectionId))
            ->orderBy('occurred_at')
            ->get(['user_id', 'learning_object_id', 'event_type', 'metadata', 'occurred_at']);
        $points = [];
        $seen = [];
        foreach ($events as $event) {
            $date = CarbonImmutable::parse($event->occurred_at)->toDateString();
            $slot = "{$event->user_id}|{$event->learning_object_id}|{$event->event_type}|{$date}";
            $seen[$slot] = ($seen[$slot] ?? 0) + 1;
            if (in_array($event->event_type, self::SCORED, true)) {
                if ($seen[$slot] > self::ATTEMPTS_PER_DAY) {
                    continue;
                }
                $score = (float) (json_decode((string) $event->metadata, true)['score'] ?? 0);
                $value = max(0.0, min(10.0, $score / 10));
            } else {
                if ($seen[$slot] > 1) {
                    continue;
                }
                $value = self::COMPLETION_POINTS;
            }
            $points[$event->user_id][$date] = ($points[$event->user_id][$date] ?? 0.0) + $value;
        }
        foreach ($this->reviewCounts($userIds, $from, $to, $classSectionId) as $userId => $days) {
            foreach ($days as $date => $count) {
                $points[$userId][$date] = ($points[$userId][$date] ?? 0.0) + min($count, self::DAILY_CARD_CAP);
            }
        }

        return $points;
    }

    /**
     * Đếm số lượt ôn tập flashcard theo từng ngày của danh sách người dùng.
     *
     * @return array<int, array<string, int>> user => date => flashcard reviews
     */
    private function reviewCounts(array $userIds, CarbonImmutable $from, CarbonImmutable $to, ?int $classSectionId = null): array
    {
        $rows = DB::table('flashcard_review_logs')
            ->join('flashcard_progress', 'flashcard_progress.id', '=', 'flashcard_review_logs.flashcard_progress_id')
            ->whereIn('flashcard_progress.student_id', $userIds)
            ->whereBetween('flashcard_review_logs.reviewed_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($classSectionId, fn ($query) => $query
                ->join('learning_objects', 'learning_objects.id', '=', 'flashcard_progress.learning_object_id')
                ->where('learning_objects.class_section_id', $classSectionId))
            ->get(['flashcard_progress.student_id', 'flashcard_review_logs.reviewed_at']);
        $counts = [];
        foreach ($rows as $row) {
            $date = CarbonImmutable::parse($row->reviewed_at)->toDateString();
            $counts[$row->student_id][$date] = ($counts[$row->student_id][$date] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Thống kê số lượng hoạt động học tập theo từng ngày của danh sách người dùng.
     *
     * @return array<int, array<string, int>> user => date => number of learning activities that day
     */
    private function activeDays(array $userIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $active = [];
        $events = DB::table('learning_events')
            ->whereIn('user_id', $userIds)
            ->whereBetween('occurred_at', [$from->startOfDay(), $to->endOfDay()])
            ->get(['user_id', 'occurred_at']);
        foreach ($events as $event) {
            $date = CarbonImmutable::parse($event->occurred_at)->toDateString();
            $active[$event->user_id][$date] = ($active[$event->user_id][$date] ?? 0) + 1;
        }
        foreach ($this->reviewCounts($userIds, $from, $to) as $userId => $days) {
            foreach ($days as $date => $count) {
                $active[$userId][$date] = ($active[$userId][$date] ?? 0) + $count;
            }
        }

        return $active;
    }
}
