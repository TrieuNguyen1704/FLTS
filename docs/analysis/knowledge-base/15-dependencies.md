# 15. Phụ thuộc

## 1. Thư viện trực tiếp

| Khu vực | Runtime | Dev/Test | Nguồn |
|---|---|---|---|
| Backend | `php ^8.2`, `laravel/framework ^12.0` | `mockery/mockery ^1.6`, `phpunit/phpunit ^11.0` | `backend/composer.json` |
| Frontend | `vue ^3.5.0`, `vue-router ^4.5.0`, `katex ^0.19.0` | `vite ^5.4.0`, `@vitejs/plugin-vue ^5.1.0` | `frontend/package.json` |
| AI | `fastapi==0.115.0`, `uvicorn[standard]==0.30.6`, `pypdf==5.0.1`, `python-docx==1.1.2`, `chromadb==0.5.23`, `google-genai==2.28.0`, `python-multipart==0.0.12`, `fsrs==6.3.2` | `pytest==8.3.3` (cùng file) | `ai-service/requirements.txt` |
| Hệ điều hành | `antiword` trong AI image; extension PHP | | Dockerfile |

Nhận xét: backend, frontend có lockfile; AI pin trực tiếp nhưng không có lockfile cho phụ thuộc gián tiếp. Image frontend không dùng lockfile (R25). `PROJECT_CONTEXT.md` §24 từng ghi `npm audit` có 2 lỗ hổng, chưa rõ hiện trạng (`UNKNOWN`).

## 2. Phụ thuộc thời gian chạy

| Bên gọi | Phụ thuộc | Nếu mất |
|---|---|---|
| web | api | Không gọi được API; Nginx trả lỗi |
| api | mysql | Toàn bộ API lỗi |
| api | ai | Retry, tìm thử, preview, ôn Flashcard, xóa tài liệu đã xử lý, xóa khóa học lỗi; **đọc học liệu, làm Quiz vẫn hoạt động** (theo code) |
| api | SMTP | Đặt lại mật khẩu có thể 500; đăng ký vẫn thành công |
| workers | mysql, ai | Tác vụ nền thất bại, có thể retry |
| ai | chroma | Xử lý tài liệu, truy xuất, sinh học liệu lỗi 503 |
| ai | Gemini | Embedding, sinh học liệu lỗi; **FSRS vẫn hoạt động** |

## 3. Phụ thuộc giữa module backend

```text
Controllers → Models
LearningObjectController → Generate*LearningObject → RagService
DocumentController, CourseController, DocumentProcessingController, SourcePreviewController → RagService
DocumentProcessingController → ProcessTeachingDocument → RagService
FlashcardStudyController → FsrsService, LearningEventRecorder
QuizAttemptController, LearningEventController → LearningEventRecorder
```

## 4. Phụ thuộc giữa module AI

```text
routers/documents → services/ingestion, vector_store
routers/retrieval → services/retrieval, generators/evidence
routers/learning_objects → generators/{quiz,flashcard,mindmap,slides}
routers/fsrs → services/fsrs
generators/* → services/{grounding,retrieval,citations}, generators/{document_outline,quality,mindmap_structure}
services/grounding → services/gemini, generators/mindmap_structure (phụ thuộc ngược lớp), schemas/*
services/ingestion → rag_pipeline, services/{gemini,vector_store}
Mọi module → rag_pipeline.PipelineError
```

## 5. Phụ thuộc frontend

`views` → `services`, `stores`, `components`; `services` → `api.js`; `stores/backgroundTasks` → `taskService`, `auth`, `toast`, `taskTransitions`; `stores/auth` → `authService`; `router` → `stores/auth`, mọi view.

## 6. Hợp đồng ngầm giữa các dịch vụ

Không có file contract dùng chung; hai bên tự giữ. Cần đổi đồng bộ khi sửa:

- Tham số sinh: `LearningObjectController` ↔ `RagService::generate*` ↔ `app/schemas/*`.
- Payload: `Generate*LearningObject::persistResult` ↔ `*Output`, `*Payload`.
- Kết quả ingestion: `ProcessTeachingDocument::persistResult` ↔ `process_document_content`.
- Mã lỗi: `RagService::unwrap`, `RagServiceException` ↔ `PipelineError`.
- Giới hạn tham số xuất hiện ở 3 nơi: frontend preset, Laravel validation, Pydantic.
- Regex font: `rag_pipeline.clean_text` ↔ `MathText.vue`.
- Danh sách `COMPLETION_EVENTS`: `LearningAnalyticsController`, `StudentProgressController`.
