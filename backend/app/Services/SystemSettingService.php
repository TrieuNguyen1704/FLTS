<?php

namespace App\Services;

use App\Models\DocumentProcessingRun;
use App\Models\LearningEvent;
use App\Models\LearningObjectGenerationRun;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class SystemSettingService
{
    public const ALLOWED_ANNOUNCEMENT_LEVELS = ['info', 'warning', 'danger'];

    /** @var array<string, array{type: 'bool'|'int'|'string', default: bool|int|string}> */
    public const SCHEMA = [
        'ai_generation_enabled' => ['type' => 'bool', 'default' => true],
        'ai_daily_generation_limit_per_lecturer' => ['type' => 'int', 'default' => 0],
        'ai_daily_document_limit_per_lecturer' => ['type' => 'int', 'default' => 0],
        'ai_daily_qa_limit_per_student' => ['type' => 'int', 'default' => 0],
        'ai_daily_global_generation_limit' => ['type' => 'int', 'default' => 0],
        'announcement_enabled' => ['type' => 'bool', 'default' => false],
        'announcement_message' => ['type' => 'string', 'default' => ''],
        'announcement_level' => ['type' => 'string', 'default' => 'info'],
        'alert_webhook_url' => ['type' => 'string', 'default' => ''],
        'alert_on_pending_lecturer' => ['type' => 'bool', 'default' => true],
        'alert_on_failed_jobs_threshold' => ['type' => 'int', 'default' => 3],
    ];

    /**
     * Lấy toàn bộ cấu hình hệ thống sau khi gộp giá trị đã lưu với giá trị mặc định.
     */
    public function all(): array
    {
        $stored = $this->loadStored();
        $result = [];

        foreach (self::SCHEMA as $key => $spec) {
            $result[$key] = array_key_exists($key, $stored)
                ? $this->castValue($key, $stored[$key])
                : $spec['default'];
        }

        return $result;
    }

    /**
     * Lấy giá trị cấu hình theo khóa và ép kiểu theo schema, trả về mặc định nếu chưa lưu.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (! array_key_exists($key, self::SCHEMA)) {
            return $default;
        }

        if (! Schema::hasTable('system_settings')) {
            return $default ?? self::SCHEMA[$key]['default'];
        }

        $record = SystemSetting::query()->where('key', $key)->first();
        if (! $record) {
            return $default ?? self::SCHEMA[$key]['default'];
        }

        return $this->castValue($key, $record->value);
    }

    /**
     * Lấy giá trị cấu hình dạng boolean theo khóa.
     */
    public function getBool(string $key): bool
    {
        return (bool) $this->get($key, self::SCHEMA[$key]['default'] ?? false);
    }

    /**
     * Lấy giá trị cấu hình dạng số nguyên theo khóa.
     */
    public function getInt(string $key): int
    {
        return (int) $this->get($key, self::SCHEMA[$key]['default'] ?? 0);
    }

    /**
     * Lấy giá trị cấu hình dạng chuỗi theo khóa.
     */
    public function getString(string $key): string
    {
        return (string) $this->get($key, self::SCHEMA[$key]['default'] ?? '');
    }

    /**
     * Lưu hoặc cập nhật một cấu hình hệ thống theo khóa và người thực hiện.
     */
    public function set(string $key, mixed $value, ?int $updatedBy = null): void
    {
        if (! array_key_exists($key, self::SCHEMA)) {
            return;
        }

        SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $this->serializeValue($key, $value),
                'updated_by' => $updatedBy,
            ],
        );
    }

    /**
     * Cập nhật hàng loạt nhiều cấu hình hệ thống hợp lệ và trả về danh sách cấu hình mới nhất.
     */
    public function setMany(array $values, ?int $updatedBy = null): array
    {
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::SCHEMA)) {
                $this->set($key, $value, $updatedBy);
            }
        }

        return $this->all();
    }

    /**
     * Trả về cấu hình thông báo toàn hệ thống gồm trạng thái bật, nội dung và mức độ.
     */
    public function announcement(): array
    {
        $all = $this->all();

        return [
            'enabled' => (bool) $all['announcement_enabled'],
            'message' => (string) $all['announcement_message'],
            'level' => (string) $all['announcement_level'],
        ];
    }

    /**
     * Kiểm tra giảng viên có được phép tạo học liệu AI dựa trên công tắc hệ thống và hạn mức trong ngày hay không.
     */
    public function ensureGenerationAllowed(User $lecturer): ?string
    {
        if (! $this->getBool('ai_generation_enabled')) {
            return 'Tính năng tạo học liệu AI hiện đang được quản trị viên tạm tắt.';
        }

        [$start, $end] = $this->vietnamDayRange();

        $globalLimit = $this->getInt('ai_daily_global_generation_limit');
        if ($globalLimit > 0) {
            $globalCount = LearningObjectGenerationRun::query()
                ->whereBetween('created_at', [$start, $end])
                ->where('status', '!=', 'failed')
                ->count();
            if ($globalCount >= $globalLimit) {
                return "Hệ thống đã đạt trần lượt sinh học liệu AI trong ngày ({$globalLimit} lượt/ngày). Vui lòng thử lại vào ngày mai.";
            }
        }

        $limit = $this->getInt('ai_daily_generation_limit_per_lecturer');
        if ($limit <= 0) {
            return null;
        }

        $todayCount = LearningObjectGenerationRun::query()
            ->whereBetween('created_at', [$start, $end])
            ->where('status', '!=', 'failed')
            ->whereHas('learningObject.course', fn ($q) => $q->where('lecturer_id', $lecturer->id))
            ->count();

        if ($todayCount >= $limit) {
            return "Bạn đã đạt giới hạn tạo học liệu AI trong ngày ({$limit} lượt/ngày). Vui lòng thử lại vào ngày mai.";
        }

        return null;
    }

    /**
     * Kiểm tra giảng viên có được phép xử lý tài liệu AI dựa trên công tắc hệ thống và hạn mức trong ngày hay không.
     */
    public function ensureDocumentProcessingAllowed(User $lecturer): ?string
    {
        if (! $this->getBool('ai_generation_enabled')) {
            return 'Tính năng xử lý tài liệu và tạo học liệu AI hiện đang được quản trị viên tạm tắt.';
        }

        $limit = $this->getInt('ai_daily_document_limit_per_lecturer');
        if ($limit <= 0) {
            return null;
        }

        [$start, $end] = $this->vietnamDayRange();

        $todayCount = DocumentProcessingRun::query()
            ->whereBetween('created_at', [$start, $end])
            ->where('status', '!=', 'failed')
            ->whereHas('document.course', fn ($q) => $q->where('lecturer_id', $lecturer->id))
            ->count();

        if ($todayCount >= $limit) {
            return "Bạn đã đạt giới hạn xử lý tài liệu AI trong ngày ({$limit} lượt/ngày). Vui lòng thử lại vào ngày mai.";
        }

        return null;
    }

    /**
     * Kiểm tra người dùng có được phép hỏi trợ lý AI dựa trên công tắc hệ thống và hạn mức hằng ngày của sinh viên hay không.
     */
    public function ensureStudyQaAllowed(User $user): ?string
    {
        if (! $this->getBool('ai_generation_enabled')) {
            return 'Tính năng AI hiện đang được quản trị viên tạm dừng.';
        }

        if ($user->role !== 'student') {
            return null;
        }

        $limit = $this->getInt('ai_daily_qa_limit_per_student');
        if ($limit <= 0) {
            return null;
        }

        [$start, $end] = $this->vietnamDayRange();
        $todayCount = LearningEvent::query()
            ->where('user_id', $user->id)
            ->where('event_type', 'study_qa_asked')
            ->whereBetween('occurred_at', [$start, $end])
            ->count();

        if ($todayCount >= $limit) {
            return "Bạn đã đạt giới hạn hỏi trợ lý AI trong ngày ({$limit} câu/ngày). Vui lòng thử lại vào ngày mai.";
        }

        return null;
    }

    /**
     * Tổng hợp hạn mức sử dụng AI trong ngày hiện tại theo vai trò của người dùng.
     */
    public function quotaSnapshot(User $user): array
    {
        [$start, $end] = $this->vietnamDayRange();
        $snapshot = [
            'ai_enabled' => $this->getBool('ai_generation_enabled'),
            'reset_timezone' => 'Asia/Ho_Chi_Minh',
        ];

        if ($user->role === 'student') {
            $limit = $this->getInt('ai_daily_qa_limit_per_student');
            $used = LearningEvent::query()
                ->where('user_id', $user->id)
                ->where('event_type', 'study_qa_asked')
                ->whereBetween('occurred_at', [$start, $end])
                ->count();
            $snapshot['study_qa'] = $this->quotaItem($used, $limit);
        } elseif ($user->role === 'lecturer') {
            $genUsed = LearningObjectGenerationRun::query()
                ->whereBetween('created_at', [$start, $end])
                ->where('status', '!=', 'failed')
                ->whereHas('learningObject.course', fn ($q) => $q->where('lecturer_id', $user->id))
                ->count();
            $docUsed = DocumentProcessingRun::query()
                ->whereBetween('created_at', [$start, $end])
                ->where('status', '!=', 'failed')
                ->whereHas('document.course', fn ($q) => $q->where('lecturer_id', $user->id))
                ->count();
            $globalUsed = LearningObjectGenerationRun::query()
                ->whereBetween('created_at', [$start, $end])
                ->where('status', '!=', 'failed')
                ->count();

            $snapshot['generation'] = $this->quotaItem($genUsed, $this->getInt('ai_daily_generation_limit_per_lecturer'));
            $snapshot['document'] = $this->quotaItem($docUsed, $this->getInt('ai_daily_document_limit_per_lecturer'));
            $snapshot['global_generation'] = $this->quotaItem($globalUsed, $this->getInt('ai_daily_global_generation_limit'));
        }

        return $snapshot;
    }

    /**
     * Định dạng một mục hạn mức gồm số lượt đã dùng, giới hạn và số lượt còn lại.
     */
    private function quotaItem(int $used, int $limit): array
    {
        return [
            'used' => $used,
            'limit' => $limit,
            'remaining' => $limit > 0 ? max(0, $limit - $used) : null,
        ];
    }

    /**
     * Tính khoảng thời gian đầu ngày và cuối ngày hiện tại theo múi giờ Việt Nam quy đổi về múi giờ ứng dụng.
     *
     * @return array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon}
     */
    private function vietnamDayRange(): array
    {
        $appTz = (string) config('app.timezone', 'Asia/Ho_Chi_Minh');
        $vnNow = now('Asia/Ho_Chi_Minh');

        return [
            $vnNow->copy()->startOfDay()->setTimezone($appTz),
            $vnNow->copy()->endOfDay()->setTimezone($appTz),
        ];
    }

    /**
     * Đọc toàn bộ cặp key-value cấu hình đang lưu trong bảng system_settings.
     *
     * @return array<string, ?string>
     */
    private function loadStored(): array
    {
        if (! Schema::hasTable('system_settings')) {
            return [];
        }

        return SystemSetting::query()->pluck('value', 'key')->all();
    }

    /**
     * Chuyển đổi giá trị chuỗi lưu trong cơ sở dữ liệu sang đúng kiểu dữ liệu khai báo trong schema.
     */
    private function castValue(string $key, ?string $raw): bool|int|string
    {
        $spec = self::SCHEMA[$key];
        if ($raw === null) {
            return $spec['default'];
        }

        return match ($spec['type']) {
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'int' => (int) $raw,
            'string' => $key === 'announcement_level' && ! in_array($raw, self::ALLOWED_ANNOUNCEMENT_LEVELS, true)
                ? (string) $spec['default']
                : $raw,
        };
    }

    /**
     * Chuẩn hóa và chuyển giá trị cấu hình thành chuỗi để lưu vào cơ sở dữ liệu.
     */
    private function serializeValue(string $key, mixed $value): string
    {
        $spec = self::SCHEMA[$key];

        return match ($spec['type']) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            'int' => (string) max(0, (int) $value),
            'string' => $key === 'announcement_level' && ! in_array((string) $value, self::ALLOWED_ANNOUNCEMENT_LEVELS, true)
                ? (string) $spec['default']
                : (string) ($value ?? ''),
        };
    }
}
