<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Teaching calendar (L1–L3).
 *
 * Lecturers plan the sessions of their class sections (one-off or weekly), attach learning objects that
 * students prepare before the session (deadline = start), and see which upcoming sessions still lack
 * published material. Students see the sessions of their classes, what to prepare with done/late status,
 * and the flashcards due each day. Upcoming items feed the dashboards; the calendar exports to .ics.
 */
class ClassSessionController
{
    private const COMPLETION_EVENTS = ['quiz_completed', 'flashcard_session_completed', 'flashcard_test_completed', 'mindmap_completed', 'slide_completed'];

    private const MAX_SERIES = 52;

    /** Upcoming window in which a session without published material is flagged. */
    private const ATTENTION_DAYS = 7;

    /** Lấy danh sách buổi học trong khoảng thời gian và thẻ ghi nhớ đến hạn (nếu là sinh viên). */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after:from']]);
        $from = CarbonImmutable::parse($data['from'])->startOfDay();
        $to = CarbonImmutable::parse($data['to'])->endOfDay();
        abort_if($from->diffInDays($to) > 120, 422, 'Chỉ xem được tối đa 4 tháng mỗi lần.');
        $user = $request->user();
        $sections = $this->sectionsFor($user);
        $sessions = $this->sessionsBetween($sections->keys(), $from, $to);

        $payload = ['sessions' => $this->present($sessions, $sections, $user)];
        if ($user->role === 'student') {
            $payload['due_cards'] = $this->dueCards($user->id, $from, $to);
        }

        return response()->json($payload);
    }

    /** Lấy tối đa 5 buổi học sắp tới cần chú ý (thiếu học liệu hoặc chưa hoàn thành chuẩn bị). */
    public function upcoming(Request $request): JsonResponse
    {
        $user = $request->user();
        $sections = $this->sectionsFor($user);
        $now = CarbonImmutable::now();
        $sessions = $this->sessionsBetween($sections->keys(), $now, $now->addDays(self::ATTENTION_DAYS)->endOfDay())
            ->where('status', 'scheduled')->values();
        $rows = collect($this->present($sessions, $sections, $user));

        return response()->json([
            'sessions' => $rows->take(5)->values(),
            'attention_count' => $user->role === 'student'
                ? $rows->sum(fn ($row) => collect($row['learning_objects'])->where('done', false)->count())
                : $rows->where('readiness', '!=', 'ready')->count(),
        ]);
    }

    /** Tạo một buổi học đơn lẻ hoặc chuỗi buổi học lặp lại hằng tuần cho lớp học phần. */
    public function store(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate($this->rules($course, creating: true), $this->messages());
        $section = $course->classSections()->whereKey($data['class_section_id'])->firstOrFail();
        $objectIds = $this->validObjectIds($section, $data['learning_object_ids'] ?? []);
        $start = CarbonImmutable::parse($data['date'].' '.$data['start_time']);
        $end = CarbonImmutable::parse($data['date'].' '.$data['end_time']);
        $until = isset($data['repeat_weekly_until']) ? CarbonImmutable::parse($data['repeat_weekly_until'])->endOfDay() : null;
        $seriesId = $until ? (string) Str::uuid() : null;

        $created = DB::transaction(function () use ($data, $section, $objectIds, $start, $end, $until, $seriesId) {
            $sessions = [];
            for ($week = 0; $week < self::MAX_SERIES; $week++) {
                $startsAt = $start->addWeeks($week);
                if ($week > 0 && (!$until || $startsAt->greaterThan($until))) {
                    break;
                }
                $session = ClassSession::create([
                    'class_section_id' => $section->id,
                    'series_id' => $seriesId,
                    'title' => $data['title'],
                    'starts_at' => $startsAt,
                    'ends_at' => $end->addWeeks($week),
                    'location' => $data['location'] ?? null,
                    'meeting_url' => $data['meeting_url'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'chapters' => $data['chapters'] ?? null,
                ]);
                // Material belongs to one session: only the first of a series gets the ones picked here.
                if ($week === 0 && $objectIds) {
                    $session->learningObjects()->sync($objectIds);
                }
                $sessions[] = $session;
            }

            return $sessions;
        });

        return response()->json([
            'message' => count($created) > 1 ? 'Đã tạo '.count($created).' buổi học hằng tuần.' : 'Đã tạo buổi học.',
            'created' => count($created),
        ], 201);
    }

    /** Cập nhật thông tin một buổi học hoặc các buổi tiếp theo trong cùng chuỗi lặp. */
    public function update(Request $request, Course $course, ClassSession $session): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $this->ensureSessionInCourse($course, $session);
        $data = $request->validate([...$this->rules($course, creating: false), 'scope' => ['nullable', 'in:this,following']], $this->messages());
        $targets = $this->targets($session, $data['scope'] ?? 'this');

        DB::transaction(function () use ($data, $session, $targets) {
            $fields = collect($data)->only(['title', 'location', 'meeting_url', 'notes', 'chapters', 'status'])->all();
            // Moving the time of a series keeps each session on its own date.
            $startShift = isset($data['start_time']) ? $data['start_time'] : null;
            $endShift = isset($data['end_time']) ? $data['end_time'] : null;
            foreach ($targets as $target) {
                $date = $target->is($session) && isset($data['date']) ? $data['date'] : $target->starts_at->toDateString();
                $changes = $fields;
                if ($startShift || $endShift || ($target->is($session) && isset($data['date']))) {
                    $changes['starts_at'] = CarbonImmutable::parse($date.' '.($startShift ?? $target->starts_at->format('H:i')));
                    $changes['ends_at'] = CarbonImmutable::parse($date.' '.($endShift ?? $target->ends_at->format('H:i')));
                }
                $target->update($changes);
            }
            if (array_key_exists('learning_object_ids', $data)) {
                $session->learningObjects()->sync($this->validObjectIds($session->classSection, $data['learning_object_ids'] ?? []));
            }
        });
        $session->refresh();
        abort_if($session->ends_at->lessThanOrEqualTo($session->starts_at), 422, 'Giờ kết thúc phải sau giờ bắt đầu.');

        return response()->json(['message' => count($targets) > 1 ? 'Đã cập nhật '.count($targets).' buổi học.' : 'Đã cập nhật buổi học.']);
    }

    /** Xóa một buổi học hoặc các buổi tiếp theo trong cùng chuỗi lặp. */
    public function destroy(Request $request, Course $course, ClassSession $session): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $this->ensureSessionInCourse($course, $session);
        $data = $request->validate(['scope' => ['nullable', 'in:this,following']]);
        $targets = $this->targets($session, $data['scope'] ?? 'this');
        ClassSession::whereIn('id', $targets->pluck('id'))->delete();

        return response()->json(['message' => count($targets) > 1 ? 'Đã xóa '.count($targets).' buổi học.' : 'Đã xóa buổi học.']);
    }

    /** Gắn một học liệu thuộc cùng lớp học phần vào buổi học. */
    public function attach(Request $request, Course $course, ClassSession $session, LearningObject $learningObject): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $this->ensureSessionInCourse($course, $session);
        abort_unless($learningObject->class_section_id === $session->class_section_id, 422, 'Học liệu phải thuộc cùng lớp học phần với buổi học.');
        $session->learningObjects()->syncWithoutDetaching([$learningObject->id]);

        return response()->json(['message' => 'Đã gắn học liệu vào buổi học.']);
    }

    /** Xuất lịch học của người dùng hiện tại dưới dạng tệp tải xuống .ics. */
    public function export(Request $request): Response
    {
        return $this->ics($request->user(), 'attachment');
    }

    /** Tạo liên kết đăng ký lịch riêng tư (.ics) mới và thay thế liên kết cũ nếu có. */
    public function createFeed(Request $request): JsonResponse
    {
        $token = bin2hex(random_bytes(24));
        $user = $request->user();
        $user->update(['profile' => [...($user->profile ?? []), 'calendar_feed_hash' => hash('sha256', $token)]]);

        return response()->json(['path' => '/api/calendar/feed/'.$token.'.ics', 'message' => 'Đã tạo link đăng ký lịch. Link cũ (nếu có) không còn dùng được.']);
    }

    /** Hủy liên kết đăng ký lịch riêng tư hiện tại của người dùng. */
    public function revokeFeed(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->profile ?? [];
        unset($profile['calendar_feed_hash']);
        $user->update(['profile' => $profile]);

        return response()->json(['message' => 'Đã tắt đồng bộ lịch. Ứng dụng lịch sẽ không nhận cập nhật mới.']);
    }

    /** Phục vụ luồng lịch .ics công khai qua token đăng ký cho các ứng dụng lịch. */
    public function feed(string $token): Response
    {
        abort_unless(preg_match('/^[a-f0-9]{48}$/', $token) === 1, 404);
        $user = User::where('profile->calendar_feed_hash', hash('sha256', $token))->where('account_status', '!=', 'suspended')->first();
        abort_unless($user, 404);

        return $this->ics($user, 'inline');
    }

    /** Tạo nội dung tệp lịch iCalendar (.ics) từ các buổi học đã lên lịch của người dùng. */
    private function ics(User $user, string $disposition): Response
    {
        $sections = $this->sectionsFor($user);
        $now = CarbonImmutable::now();
        $sessions = $this->sessionsBetween($sections->keys(), $now->subDays(30), $now->addDays(180))->where('status', 'scheduled');
        $escape = fn (?string $value) => str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], (string) $value);
        $stamp = fn ($time) => CarbonImmutable::parse($time)->utc()->format('Ymd\THis\Z');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//FLTS//Lich hoc//VI', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:FLTS', 'X-WR-TIMEZONE:Asia/Ho_Chi_Minh', 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];
        foreach ($sessions as $session) {
            $section = $sections[$session->class_section_id];
            $lines = [...$lines,
                'BEGIN:VEVENT',
                'UID:flts-session-'.$session->id.'@flts',
                'DTSTAMP:'.$stamp($session->updated_at ?? $now),
                'DTSTART:'.$stamp($session->starts_at),
                'DTEND:'.$stamp($session->ends_at),
                'SUMMARY:'.$escape($session->title.' · '.$section->course->name),
                'LOCATION:'.$escape($session->location ?: $session->meeting_url),
                'DESCRIPTION:'.$escape(trim($section->name."\n".($session->meeting_url ?? '')."\n".($session->notes ?? ''))),
                'END:VEVENT',
            ];
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines)."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => $disposition.'; filename="flts-lich.ics"',
            // Calendar apps poll the feed; a short cache keeps edits visible within minutes.
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Lấy danh sách lớp học phần thuộc quyền quản lý hoặc tham gia của người dùng.
     *
     * @return Collection<int, ClassSection> keyed by id
     */
    private function sectionsFor($user): Collection
    {
        $query = ClassSection::with('course');
        if ($user->role === 'lecturer') {
            $query->whereIn('course_id', $user->courses()->select('id'));
        } elseif ($user->role === 'student') {
            $query->whereIn('id', CourseEnrollment::where('student_id', $user->id)->select('class_section_id'));
        } else {
            abort(403);
        }

        return $query->get()->keyBy('id');
    }

    /** Truy vấn các buổi học của danh sách lớp trong khoảng thời gian chỉ định. */
    private function sessionsBetween(Collection $sectionIds, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return ClassSession::with('learningObjects:id,title,type,status,class_section_id')
            ->whereIn('class_section_id', $sectionIds)
            ->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)
            ->orderBy('starts_at')->get();
    }

    /** Định dạng danh sách buổi học kèm trạng thái chuẩn bị hoặc mức độ sẵn sàng học liệu. */
    private function present(Collection $sessions, Collection $sections, $user): array
    {
        $student = $user->role === 'student';
        $objectIds = $sessions->flatMap(fn ($session) => $session->learningObjects->pluck('id'))->unique()->values();
        // First completion per (student, object): the student's own, or every student's for the lecturer view.
        $completions = LearningEvent::whereIn('learning_object_id', $objectIds)->whereIn('event_type', self::COMPLETION_EVENTS)
            ->when($student, fn ($query) => $query->where('user_id', $user->id))
            ->selectRaw('user_id, learning_object_id, MIN(occurred_at) as first_done')
            ->groupBy('user_id', 'learning_object_id')->get();
        $doneAt = $completions->mapWithKeys(fn ($row) => [$row->user_id.':'.$row->learning_object_id => CarbonImmutable::parse($row->first_done)]);
        $roster = $student ? collect() : CourseEnrollment::whereIn('class_section_id', $sessions->pluck('class_section_id')->unique())
            ->get(['class_section_id', 'student_id'])->groupBy('class_section_id');

        return $sessions->map(function (ClassSession $session) use ($sections, $student, $user, $doneAt, $roster) {
            $section = $sections[$session->class_section_id];
            $objects = $session->learningObjects
                ->filter(fn ($object) => !$student || $object->status === 'published')
                ->map(function ($object) use ($student, $user, $doneAt, $session) {
                    $row = ['id' => $object->id, 'title' => $object->title, 'type' => $object->type, 'status' => $object->status];
                    if ($student) {
                        $done = $doneAt[$user->id.':'.$object->id] ?? null;
                        $row['done'] = (bool) $done;
                        $row['late'] = $done ? $done->greaterThan($session->starts_at) : false;
                    }

                    return $row;
                })->values();
            $published = $objects->where('status', 'published');
            $row = [
                'id' => $session->id,
                'series_id' => $session->series_id,
                'course' => ['id' => $section->course->id, 'name' => $section->course->name, 'code' => $section->course->code],
                'class_section' => ['id' => $section->id, 'name' => $section->name],
                'title' => $session->title,
                'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'location' => $session->location,
                'meeting_url' => $session->meeting_url,
                'notes' => $session->notes,
                'chapters' => $session->chapters ?? [],
                'status' => $session->status,
                'learning_objects' => $objects,
            ];
            if ($student) {
                $row['prepared'] = $objects->isNotEmpty() && $objects->every(fn ($object) => $object['done']);
            } else {
                // ready: published material and no draft left; draft: something still unpublished; missing: nothing attached.
                $row['readiness'] = $objects->isEmpty() ? 'missing' : ($objects->count() === $published->count() ? 'ready' : ($published->isEmpty() ? 'draft' : 'partial'));
                $studentIds = ($roster[$session->class_section_id] ?? collect())->pluck('student_id');
                $row['student_count'] = $studentIds->count();
                $row['prepared_count'] = $published->isEmpty() ? 0 : $studentIds->filter(
                    fn ($id) => $published->every(fn ($object) => isset($doneAt[$id.':'.$object['id']]) && $doneAt[$id.':'.$object['id']]->lessThanOrEqualTo($session->starts_at))
                )->count();
            }

            return $row;
        })->values()->all();
    }

    /** Thống kê số lượng thẻ flashcard đến hạn ôn tập theo từng ngày (thẻ quá hạn gộp vào hôm nay). */
    private function dueCards(int $studentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $today = CarbonImmutable::today();
        $counts = [];
        $rows = DB::table('flashcard_progress')
            ->join('learning_objects', 'learning_objects.id', '=', 'flashcard_progress.learning_object_id')
            ->where('flashcard_progress.student_id', $studentId)->where('learning_objects.status', 'published')
            ->whereNotNull('flashcard_progress.due_at')->where('flashcard_progress.due_at', '<=', $to)
            ->pluck('flashcard_progress.due_at');
        foreach ($rows as $due) {
            $day = CarbonImmutable::parse($due)->startOfDay();
            $day = $day->lessThan($today) ? $today : $day;
            if ($day->betweenIncluded($from->startOfDay(), $to)) {
                $counts[$day->toDateString()] = ($counts[$day->toDateString()] ?? 0) + 1;
            }
        }
        ksort($counts);

        return collect($counts)->map(fn ($count, $date) => ['date' => $date, 'count' => $count])->values()->all();
    }

    /** Kiểm tra và trả về danh sách ID học liệu hợp lệ thuộc cùng lớp học phần. */
    private function validObjectIds(ClassSection $section, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $valid = LearningObject::whereIn('id', $ids)->where('class_section_id', $section->id)->pluck('id')->all();
        abort_unless(count($valid) === count($ids), 422, 'Học liệu phải thuộc cùng lớp học phần với buổi học.');

        return $valid;
    }

    /** Xác định tập hợp các buổi học mục tiêu dựa theo phạm vi chỉnh sửa hoặc xóa. */
    private function targets(ClassSession $session, string $scope): Collection
    {
        if ($scope !== 'following' || !$session->series_id) {
            return collect([$session]);
        }

        return ClassSession::where('series_id', $session->series_id)->where('starts_at', '>=', $session->starts_at)->orderBy('starts_at')->get();
    }

    /** Trả về các quy tắc kiểm tra dữ liệu đầu vào khi tạo hoặc cập nhật buổi học. */
    private function rules(Course $course, bool $creating): array
    {
        $required = $creating ? ['required'] : ['sometimes', 'required'];

        return [
            'class_section_id' => $creating ? ['required', 'integer', Rule::exists('class_sections', 'id')->where('course_id', $course->id)] : ['prohibited'],
            'title' => [...$required, 'string', 'max:160'],
            'date' => [...$required, 'date_format:Y-m-d'],
            'start_time' => [...$required, 'date_format:H:i'],
            'end_time' => [...$required, 'date_format:H:i', ...($creating ? ['after:start_time'] : [])],
            'repeat_weekly_until' => $creating ? ['nullable', 'date_format:Y-m-d', 'after:date'] : ['prohibited'],
            'location' => ['nullable', 'string', 'max:160'],
            'meeting_url' => ['nullable', 'string', 'max:255', 'url:https,http'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'chapters' => ['nullable', 'array', 'max:20'],
            'chapters.*.document_id' => ['required', 'integer'],
            'chapters.*.section_id' => ['required', 'integer'],
            'chapters.*.title' => ['required', 'string', 'max:255'],
            'learning_object_ids' => ['nullable', 'array', 'max:50'],
            'learning_object_ids.*' => ['integer'],
            'status' => $creating ? ['prohibited'] : ['sometimes', 'in:scheduled,cancelled'],
        ];
    }

    /** Trả về thông báo lỗi tiếng Việt cho biểu mẫu buổi học. */
    private function messages(): array
    {
        return [
            'end_time.after' => 'Giờ kết thúc phải sau giờ bắt đầu.',
            'repeat_weekly_until.after' => 'Ngày kết thúc lặp lại phải sau ngày của buổi đầu tiên.',
            'meeting_url.url' => 'Link học online phải bắt đầu bằng http:// hoặc https://.',
        ];
    }

    /** Kiểm tra người dùng hiện tại có phải giảng viên sở hữu khóa học hay không. */
    private function ensureOwner(Request $request, Course $course): void
    {
        abort_unless($request->user()->role === 'lecturer' && $course->lecturer_id === $request->user()->id, 403);
    }

    /** Kiểm tra buổi học có thuộc về khóa học được chỉ định hay không. */
    private function ensureSessionInCourse(Course $course, ClassSession $session): void
    {
        abort_unless($session->classSection?->course_id === $course->id, 404);
    }
}
