<?php

namespace App\Console\Commands;

use App\Models\LearningObject;
use Illuminate\Console\Command;

/**
 * S3a: prints the latest version of learning objects as JSON for ai-service/evaluation/grading_eval.py,
 * which turns it into grading sheets. Read-only.
 *   docker compose exec -T api php artisan evaluation:export-learning-objects 96 97 98 > learning-objects.json
 */
class ExportLearningObjects extends Command
{
    protected $signature = 'evaluation:export-learning-objects {ids* : learning object ids}';

    protected $description = 'Print learning objects (latest version) as JSON for grading';

    /**
     * Xuất phiên bản mới nhất của các học liệu theo danh sách ID dưới dạng JSON để phục vụ chấm điểm.
     */
    public function handle(): int
    {
        $ids = array_map('intval', $this->argument('ids'));
        $objects = LearningObject::with('latestVersion')->whereIn('id', $ids)->get()->keyBy('id');
        $missing = array_diff($ids, $objects->keys()->all());
        if ($missing) {
            $this->error('Không tìm thấy học liệu: '.implode(', ', $missing));
            return self::FAILURE;
        }

        $export = collect($ids)->map(function (int $id) use ($objects) {
            $object = $objects[$id];
            $version = $object->latestVersion;
            $params = $version?->generation_params ?? [];
            return [
                'id' => $object->id,
                'type' => $object->type,
                'title' => $version?->title ?: $object->title,
                'version_number' => $version?->version_number,
                'topic' => $params['topic'] ?? null,
                'scope_mode' => $params['scope_mode'] ?? 'topic',
                'payload' => $version?->content_payload ?? [],
            ];
        });
        // ASCII-only JSON (\u escapes): PowerShell redirection re-encodes raw UTF-8 and breaks Vietnamese.
        $this->line(json_encode($export, JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
