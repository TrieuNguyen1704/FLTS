<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\TeachingDocument;
use App\Services\RagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController
{
    /**
     * Lấy danh sách tài liệu của khóa học kèm tóm tắt trích xuất và danh sách chương.
     */
    public function index(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $query = trim((string) ($data['q'] ?? ''));
        $documents = $course->documents()
            ->with(['latestProcessingRun' => fn ($run) => $run->withCount('chunks')->with([
                'extraction:id,document_processing_run_id,page_count,metadata',
                // Top-level sections (chapters) for the whole-document chapter picker.
                'sections' => fn ($sections) => $sections->where('level', 1)->orderBy('order_index')
                    ->select(['id', 'document_processing_run_id', 'title', 'page_start', 'page_end']),
            ])])
            ->when($query !== '', fn ($documents) => $documents->where('original_name', 'like', "%{$query}%"))
            ->latest()
            ->get()
            ->map(function (TeachingDocument $document) {
                $summary = self::extractionSummary($document);
                $chapters = $document->latestProcessingRun?->sections ?? collect();
                $document->unsetRelation('latestProcessingRun');
                $document->setAttribute('extraction_summary', $summary);
                // A single section is the whole document (slide decks): nothing to choose.
                $document->setAttribute('chapters', $chapters->count() > 1
                    ? $chapters->map(fn ($chapter) => $chapter->only(['id', 'title', 'page_start', 'page_end']))->values()
                    : []);
                return $document;
            });

        return response()->json(['documents' => $documents]);
    }

    /**
     * Trả về cấu hình giới hạn tải lên tài liệu (dung lượng tối đa và phần mở rộng).
     */
    public function settings(): JsonResponse
    {
        return response()->json([
            'max_mb' => (int) config('documents.max_mb'),
            'max_bytes' => (int) config('documents.max_kb') * 1024,
            'extensions' => config('documents.extensions'),
        ]);
    }

    /**
     * Tổng hợp số liệu trang, trang OCR, trang bỏ qua và số chunk từ lần xử lý mới nhất.
     */
    public static function extractionSummary(TeachingDocument $document): ?array
    {
        $run = $document->latestProcessingRun;
        $extraction = $run?->extraction;
        if (!$run || !$extraction) {
            return null;
        }
        $metadata = is_array($extraction->metadata) ? $extraction->metadata : [];

        return [
            'total_pages' => isset($metadata['total_pages']) ? (int) $metadata['total_pages'] : $extraction->page_count,
            'extracted_pages' => isset($metadata['extracted_pages']) ? (int) $metadata['extracted_pages'] : $extraction->page_count,
            // Runs from before 8a carry no page counts; null means "unknown", not "zero".
            'text_pages' => isset($metadata['text_pages']) ? (int) $metadata['text_pages'] : null,
            'skipped_pages' => isset($metadata['skipped_pages']) ? (int) $metadata['skipped_pages'] : null,
            'skipped_page_numbers' => array_slice(array_map('intval', (array) ($metadata['skipped_page_numbers'] ?? [])), 0, 50),
            // 8b: pages read by OCR. Machine-read text, so the lecturer is told to review it.
            'ocr_pages' => isset($metadata['ocr_pages']) ? (int) $metadata['ocr_pages'] : null,
            'chunk_count' => (int) ($run->chunks_count ?? 0),
        ];
    }

    /**
     * Lưu tệp tài liệu giảng dạy mới vào khóa học ở trạng thái chờ xử lý.
     */
    public function store(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        // config(), not env(): env() returns null once the configuration is cached.
        $maxKb = (int) config('documents.max_kb');
        $request->validate(
            ['document' => ['required', 'file', 'mimes:'.implode(',', config('documents.extensions')), 'max:'.$maxKb]],
            [
                'document.max' => 'Tệp vượt quá giới hạn tải lên '.config('documents.max_mb').' MB.',
                'document.mimes' => 'Chỉ hỗ trợ tài liệu PDF, DOC hoặc DOCX.',
                'document.uploaded' => 'Tệp vượt quá giới hạn tải lên '.config('documents.max_mb').' MB hoặc tải lên bị gián đoạn.',
            ],
        );
        $file = $request->file('document');
        $extension = strtolower($file->getClientOriginalExtension());
        // A UUID prevents colliding or user-controlled storage paths while preserving the original name as metadata.
        $storedPath = $file->storeAs('documents/'.$course->id, Str::uuid().'.'.$extension, 'local');

        $document = TeachingDocument::create([
            'course_id' => $course->id,
            'uploaded_by' => $request->user()->id,
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'extension' => $extension,
            'size_bytes' => $file->getSize(),
            // Upload only stores source + metadata; the Lecturer explicitly starts the separate RAG queue run.
            'processing_status' => 'uploaded_pending_processing',
        ]);

        return response()->json(['document' => $document], 201);
    }

    /**
     * Tải xuống tệp gốc của tài liệu thuộc khóa học.
     */
    public function download(Request $request, Course $course, TeachingDocument $document): StreamedResponse
    {
        $this->ensureOwner($request, $course);
        abort_unless($document->course_id === $course->id, 404);
        return Storage::disk('local')->download($document->stored_path, $document->original_name);
    }

    /**
     * Xóa tài liệu khỏi khóa học, đồng thời dọn vector trên kho tìm kiếm nếu đã xử lý.
     */
    public function destroy(Request $request, Course $course, TeachingDocument $document, RagService $rag): JsonResponse
    {
        $this->ensureOwner($request, $course);
        abort_unless($document->course_id === $course->id, 404);

        // Removing the source while its queued job can still upsert vectors creates an unrecoverable race.
        if ($document->processing_status === 'processing') {
            return response()->json(['message' => 'Tài liệu đang được xử lý nên chưa thể xóa.'], 409);
        }

        if (in_array($document->processing_status, ['processed', 'failed'], true)) {
            try {
                // Failed persistence can leave vectors behind; pending uploads cannot have been indexed yet.
                $rag->deleteDocumentVectors($document);
            } catch (\RuntimeException $exception) {
                return response()->json(['message' => 'Chưa thể xóa tài liệu vì kho tìm kiếm đang không khả dụng. Dữ liệu chưa bị thay đổi.'], 503);
            }
        }
        Storage::disk('local')->delete($document->stored_path);
        $document->delete();
        return response()->json(['message' => 'Đã xóa tài liệu.']);
    }

    /**
     * Kiểm tra người dùng hiện tại là giảng viên sở hữu khóa học.
     */
    private function ensureOwner(Request $request, Course $course): void
    {
        // File endpoints repeat ownership validation because route parameters alone do not authorize a resource.
        abort_unless($request->user()->role === 'lecturer' && $course->lecturer_id === $request->user()->id, 403);
    }
}
