<?php

namespace App\Services;

use App\Models\DocumentProcessingRun;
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
        'announcement_enabled' => ['type' => 'bool', 'default' => false],
        'announcement_message' => ['type' => 'string', 'default' => ''],
        'announcement_level' => ['type' => 'string', 'default' => 'info'],
        'alert_webhook_url' => ['type' => 'string', 'default' => ''],
        'alert_on_pending_lecturer' => ['type' => 'bool', 'default' => true],
        'alert_on_failed_jobs_threshold' => ['type' => 'int', 'default' => 3],
    ];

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

    public function getBool(string $key): bool
    {
        return (bool) $this->get($key, self::SCHEMA[$key]['default'] ?? false);
    }

    public function getInt(string $key): int
    {
        return (int) $this->get($key, self::SCHEMA[$key]['default'] ?? 0);
    }

    public function getString(string $key): string
    {
        return (string) $this->get($key, self::SCHEMA[$key]['default'] ?? '');
    }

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

    public function setMany(array $values, ?int $updatedBy = null): array
    {
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::SCHEMA)) {
                $this->set($key, $value, $updatedBy);
            }
        }

        return $this->all();
    }

    public function announcement(): array
    {
        $all = $this->all();

        return [
            'enabled' => (bool) $all['announcement_enabled'],
            'message' => (string) $all['announcement_message'],
            'level' => (string) $all['announcement_level'],
        ];
    }

    public function ensureGenerationAllowed(User $lecturer): ?string
    {
        if (! $this->getBool('ai_generation_enabled')) {
            return 'Tính năng tạo học liệu AI hiện đang được quản trị viên tạm tắt.';
        }

        $limit = $this->getInt('ai_daily_generation_limit_per_lecturer');
        if ($limit <= 0) {
            return null;
        }

        $todayCount = LearningObjectGenerationRun::query()
            ->whereDate('created_at', today())
            ->whereHas('learningObject.course', fn ($q) => $q->where('lecturer_id', $lecturer->id))
            ->count();

        if ($todayCount >= $limit) {
            return "Bạn đã đạt giới hạn tạo học liệu AI trong ngày ({$limit} lượt/ngày). Vui lòng thử lại vào ngày mai.";
        }

        return null;
    }

    public function ensureDocumentProcessingAllowed(User $lecturer): ?string
    {
        if (! $this->getBool('ai_generation_enabled')) {
            return 'Tính năng xử lý tài liệu và tạo học liệu AI hiện đang được quản trị viên tạm tắt.';
        }

        $limit = $this->getInt('ai_daily_document_limit_per_lecturer');
        if ($limit <= 0) {
            return null;
        }

        $todayCount = DocumentProcessingRun::query()
            ->whereDate('created_at', today())
            ->whereHas('document.course', fn ($q) => $q->where('lecturer_id', $lecturer->id))
            ->count();

        if ($todayCount >= $limit) {
            return "Bạn đã đạt giới hạn xử lý tài liệu AI trong ngày ({$limit} lượt/ngày). Vui lòng thử lại vào ngày mai.";
        }

        return null;
    }

    /** @return array<string, ?string> */
    private function loadStored(): array
    {
        if (! Schema::hasTable('system_settings')) {
            return [];
        }

        return SystemSetting::query()->pluck('value', 'key')->all();
    }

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
