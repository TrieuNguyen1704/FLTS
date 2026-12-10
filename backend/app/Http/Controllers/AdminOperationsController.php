<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessTeachingDocument;
use App\Models\AdminAuditLog;
use App\Models\DocumentProcessingRun;
use App\Models\LearningObjectGenerationRun;
use App\Models\TeachingDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class AdminOperationsController
{
    /** Lấy danh sách lượt xử lý tài liệu, lượt sinh học liệu và tác vụ hàng đợi bị lỗi. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:all,failed,active,completed'],
            'limit' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);
        $status = $data['status'] ?? 'all';
        $limit = (int) ($data['limit'] ?? 20);

        $docQuery = DocumentProcessingRun::query()
            ->with(['document:id,course_id,original_name,processing_status,processing_error', 'document.course:id,name,code', 'requestedBy:id,name,email'])
            ->latest('id');

        $genQuery = LearningObjectGenerationRun::query()
            ->with(['learningObject:id,course_id,type,title,status', 'learningObject.course:id,name,code'])
            ->latest('id');

        if ($status === 'failed') {
            $docQuery->where('status', 'failed');
            $genQuery->where('status', 'failed');
        } elseif ($status === 'active') {
            $docQuery->whereIn('status', ['queued', 'processing']);
            $genQuery->whereIn('status', ['queued', 'generating']);
        } elseif ($status === 'completed') {
            $docQuery->where('status', 'processed');
            $genQuery->where('status', 'completed');
        }

        $documentRuns = $docQuery->limit($limit)->get()->map(fn (DocumentProcessingRun $run) => [
            'id' => $run->id,
            'document_id' => $run->teaching_document_id,
            'document_name' => $run->document?->original_name ?? 'Tài liệu đã xóa',
            'document_status' => $run->document?->processing_status,
            'course_name' => $run->document?->course?->name,
            'course_code' => $run->document?->course?->code,
            'requested_by' => $run->requestedBy?->name,
            'attempt_number' => $run->attempt_number,
            'status' => $run->status,
            'stage' => $run->stage,
            'error_message' => $this->extractDocError($run),
            'can_retry' => $run->document?->processing_status === 'failed',
            'started_at' => $run->started_at?->toISOString(),
            'finished_at' => $run->finished_at?->toISOString(),
            'created_at' => $run->created_at?->toISOString(),
        ]);

        $generationRuns = $genQuery->limit($limit)->get()->map(fn (LearningObjectGenerationRun $run) => [
            'id' => $run->id,
            'learning_object_id' => $run->learning_object_id,
            'title' => $run->learningObject?->title ?? 'Học liệu đã xóa',
            'type' => $run->learningObject?->type,
            'course_name' => $run->learningObject?->course?->name,
            'course_code' => $run->learningObject?->course?->code,
            'attempt_number' => $run->attempt_number,
            'status' => $run->status,
            'error_code' => $run->error_code,
            'error_message' => $run->error_message,
            'started_at' => $run->started_at?->toISOString(),
            'finished_at' => $run->finished_at?->toISOString(),
            'created_at' => $run->created_at?->toISOString(),
        ]);

        $failedJobs = DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->limit($limit)
            ->get()
            ->map(function (object $job) {
                $payload = json_decode((string) $job->payload, true);
                $lines = preg_split('/\r\n|\r|\n/', trim((string) $job->exception));

                return [
                    'id' => $job->id,
                    'uuid' => $job->uuid,
                    'queue' => $job->queue,
                    'connection' => $job->connection,
                    'job_name' => $payload['displayName'] ?? 'UnknownJob',
                    'exception_summary' => $lines[0] ?? 'Lỗi không xác định',
                    'failed_at' => $job->failed_at,
                ];
            });

        return response()->json([
            'summary' => [
                'queued_jobs' => DB::table('jobs')->count(),
                'failed_jobs' => DB::table('failed_jobs')->count(),
                'active_document_runs' => DocumentProcessingRun::query()->whereIn('status', ['queued', 'processing'])->count(),
                'failed_document_runs' => DocumentProcessingRun::query()->where('status', 'failed')->count(),
                'active_generation_runs' => LearningObjectGenerationRun::query()->whereIn('status', ['queued', 'generating'])->count(),
                'failed_generation_runs' => LearningObjectGenerationRun::query()->where('status', 'failed')->count(),
            ],
            'document_runs' => $documentRuns,
            'generation_runs' => $generationRuns,
            'failed_jobs' => $failedJobs,
        ]);
    }

    /** Đưa một tài liệu đang ở trạng thái lỗi vào hàng đợi để xử lý lại. */
    public function retryDocumentRun(Request $request, TeachingDocument $document): JsonResponse
    {
        if ($document->processing_status !== 'failed') {
            return response()->json(['message' => 'Chỉ có thể xử lý lại tài liệu đang ở trạng thái lỗi.'], 422);
        }

        $run = DB::transaction(function () use ($request, $document) {
            $document->refresh();
            $attempt = ((int) $document->processingRuns()->max('attempt_number')) + 1;
            $previousStatus = $document->processing_status;

            $run = $document->processingRuns()->create([
                'requested_by' => $request->user()->id,
                'attempt_number' => $attempt,
                'status' => 'queued',
                'stage' => 'queued',
                'pipeline_config' => [
                    'parser' => 'pypdf/python-docx',
                    'chunking' => 'pending',
                    'embedding_model' => (string) config('rag.embedding_model'),
                    'retried_by_admin' => true,
                ],
            ]);

            $document->update([
                'latest_processing_run_id' => $run->id,
                'processing_status' => 'processing',
                'processing_error' => null,
            ]);

            AdminAuditLog::create([
                'admin_id' => $request->user()->id,
                'target_user_id' => $document->uploaded_by,
                'action' => 'document_run_retried',
                'before_values' => ['document_id' => $document->id, 'processing_status' => $previousStatus],
                'after_values' => ['document_id' => $document->id, 'run_id' => $run->id, 'processing_status' => 'processing'],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);

            return $run;
        });

        ProcessTeachingDocument::dispatch($run->id);

        return response()->json([
            'message' => 'Đã đưa tài liệu vào hàng đợi xử lý lại.',
            'run' => [
                'id' => $run->id,
                'attempt_number' => $run->attempt_number,
                'status' => $run->status,
            ],
        ], 202);
    }

    /** Đưa một tác vụ lỗi trong hàng đợi chạy lại và ghi nhận nhật ký kiểm toán. */
    public function retryFailedJob(Request $request, string $uuid): JsonResponse
    {
        $job = DB::table('failed_jobs')->where('uuid', $uuid)->first();
        if (! $job) {
            return response()->json(['message' => 'Không tìm thấy tác vụ lỗi trong hàng đợi.'], 404);
        }

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        AdminAuditLog::create([
            'admin_id' => $request->user()->id,
            'target_user_id' => null,
            'action' => 'failed_job_retried',
            'before_values' => ['uuid' => $uuid, 'queue' => $job->queue],
            'after_values' => ['status' => 'requeued'],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return response()->json(['message' => 'Đã đưa tác vụ vào hàng đợi chạy lại.']);
    }

    /** Xóa một tác vụ lỗi khỏi hàng đợi và ghi nhận nhật ký kiểm toán. */
    public function deleteFailedJob(Request $request, string $uuid): JsonResponse
    {
        $job = DB::table('failed_jobs')->where('uuid', $uuid)->first();
        if (! $job) {
            return response()->json(['message' => 'Không tìm thấy tác vụ lỗi trong hàng đợi.'], 404);
        }

        DB::table('failed_jobs')->where('uuid', $uuid)->delete();

        AdminAuditLog::create([
            'admin_id' => $request->user()->id,
            'target_user_id' => null,
            'action' => 'failed_job_deleted',
            'before_values' => ['uuid' => $uuid, 'queue' => $job->queue],
            'after_values' => null,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return response()->json(['message' => 'Đã xóa tác vụ lỗi khỏi hàng đợi.']);
    }

    /** Trích xuất thông điệp lỗi từ chi tiết lượt xử lý hoặc trạng thái lỗi của tài liệu. */
    private function extractDocError(DocumentProcessingRun $run): ?string
    {
        if (is_array($run->error_detail) && ! empty($run->error_detail['message'])) {
            return (string) $run->error_detail['message'];
        }

        return $run->document?->processing_error;
    }
}
