# 10. Danh mục API

> Nguồn: `backend/routes/api.php` (71 route, tiền tố `/api`), `ai-service/app/routers/*` (15 route). Xem body chi tiết trong controller và `app/schemas/`. Chưa có đặc tả OpenAPI; FastAPI tự sinh `/docs` theo mặc định (chưa kiểm chứng ở runtime).

Chú giải: **Chủ** = Lecturer sở hữu khóa; **GD** = Student đã ghi danh. LO = `/courses/{course}/learning-objects`. Service = hàm frontend gọi.

## 1. Công khai (5)

| Method, Path | Handler | Validation chính | Service |
|---|---|---|---|
| GET `/health` | closure | | Docker |
| POST `/auth/register` | `AuthController@register` | name ≤120; email unique; password ≥8, confirmed; role lecturer/student | `authService.register` |
| POST `/auth/login` | `@login` | email, password | `.login` |
| POST `/auth/password-reset/request` | `@requestPasswordReset` | email | `.requestPasswordReset` |
| POST `/auth/password-reset` | `@resetPassword` | email, token 64, password | `.resetPassword` |

## 2. Phiên (2), mọi role

GET `/auth/me`, POST `/auth/logout` (`authService.me`, `.logout`).

## 3. Admin (5), `role:admin`

| Method, Path | Handler | Query, Body | Service |
|---|---|---|---|
| GET `/admin/dashboard` | `AdminDashboardController` | | `adminService.dashboard` |
| GET `/admin/users` | `AdminUserController@index` | q, role, status, sort, direction, page, per_page | `.listUsers` |
| GET `/admin/users/{user}` | `@show` | | `.getUser` |
| PATCH `/admin/users/{user}` | `@update` | role, account_status | `.updateUser` |
| GET `/admin/audit-logs` | `AdminAuditLogController@index` | q, action, from, to, page, per_page | `.auditLogs` |

## 4. Khóa học (12)

| Method, Path | Quyền | Handler | Body | Service |
|---|---|---|---|---|
| GET `/courses` | Mọi role | `@index` | | `courseService.list` |
| GET `/courses/{course}` | Admin, Chủ, GD | `@show` | | `.get` |
| POST `/courses` | Lecturer | `@store` | name ≤160, code ≤50, description ≤2000 | `.create` |
| PATCH `/courses/{course}` | Chủ | `@update` | như trên | `.update` |
| DELETE `/courses/{course}` | Chủ | `@destroy` | confirmation | `.destroy` |
| GET `/courses/{course}/students` | Chủ | `@students` | | `.getStudents` |
| GET `/courses/{course}/students/available` | Chủ | `@availableStudents` | q | `.getAvailableStudents` |
| POST `/courses/{course}/enrollments` | Chủ | `@enroll` | student_id | `.enrollStudent` |
| DELETE `/courses/{course}/enrollments/{student}` | Chủ | `@unenroll` | | `.unenrollStudent` |
| POST `/courses/join` | Student | `@join` | code hoặc enrollment_code | `.joinCourse` |
| POST `/courses/{course}/enrollment-code/regenerate` | Chủ | `@regenerateEnrollmentCode` | | `.regenerateEnrollmentCode` |
| PATCH `/courses/{course}/enrollment-code/toggle` | Chủ | `@toggleEnrollment` | | `.toggleEnrollment` |

## 5. Tác vụ nền (1)

GET `/background-tasks` (Lecturer, `BackgroundTaskController@index`, `taskService.getTasks`).

## 6. Tài liệu và RAG (9), Chủ

| Method, Path | Handler | Body | Service |
|---|---|---|---|
| GET `/courses/{course}/documents` | `DocumentController@index` | q | `documentService.list` |
| POST `/courses/{course}/documents` | `@store` | document: pdf/doc/docx, ≤ `DOCUMENT_MAX_KB` | `.upload` |
| GET `.../documents/{document}/download` | `@download` | | `.download` |
| DELETE `.../documents/{document}` | `@destroy` | | `.remove` |
| POST `.../documents/{document}/processing-runs` | `DocumentProcessingController@start` | max_pages 1–500 | `ragService.startProcessing` |
| POST `.../processing-runs/retry` | `@retry` | max_pages | `.retryProcessing`, `taskService` |
| GET `.../documents/{document}/processing` | `@show` | | `.processingStatus` |
| POST `/courses/{course}/retrieval-tests` | `@search` | query 3–2000, top_k 1–10, document_ids | `.search` (**không thấy view dùng**) |
| POST `/courses/{course}/evidence-prototypes` | `@generateEvidence` | prompt 3–2000, top_k | `.generateEvidence` (**không thấy view dùng**) |

## 7. Học liệu (15)

| Method, Path | Quyền | Handler | Trả về |
|---|---|---|---|
| GET LO | Chủ, GD | `@index` | Danh sách, Student chỉ published |
| GET LO`/{id}` | Chủ, GD | `@show` | Chi tiết, ẩn đáp án với Student |
| POST LO`/source-preview` | Chủ | `SourcePreviewController@store` | Đánh giá nguồn |
| POST LO`/quizzes` | Chủ | `@storeQuiz` | 202 |
| POST LO`/flashcards` | Chủ | `@storeFlashcards` | 202 |
| POST LO`/mindmaps` | Chủ | `@storeMindmap` | 202 |
| POST LO`/slides` | Chủ | `@storeSlides` | 202 |
| POST LO`/{id}/generation-runs/retry` | Chủ | `@retryGeneration` | 202 |
| POST LO`/{id}/regenerate` | Chủ | `@regenerate` | 202 |
| GET LO`/{id}/versions` | Chủ | `@versions` | |
| POST LO`/{id}/versions/{version}/restore` | Chủ | `@restoreVersion` | 201 |
| PATCH LO`/{id}` | Chủ | `@update` | Version mới |
| POST LO`/{id}/publish` | Chủ | `@publish` | |
| POST LO`/{id}/archive` | Chủ | `@archive` | |
| DELETE LO`/{id}` | Chủ | `@destroy` | |

Tham số sinh: xem `07-backend-architecture.md` mục 5.

## 8. Quiz (6)

| Method, Path (dưới LO`/{id}`) | Quyền | Handler |
|---|---|---|
| POST `/quiz-attempts` | GD | `QuizAttemptController@start` |
| GET `/quiz-attempts` | GD | `@history` |
| PATCH `/quiz-attempts/{attempt}` | GD, chủ bài | `@saveDraft` |
| POST `/quiz-attempts/{attempt}/submit` | GD, chủ bài | `@submit` |
| GET `/quiz-results` | Chủ | `LecturerQuizResultController@index` |
| GET `/quiz-results/attempts/{attempt}` | Chủ | `@show` |

## 9. Flashcard (8), GD, `FlashcardStudyController`

GET `/flashcard-study` (`@dashboard`); POST `/flashcard-study/sessions` (`@startSession`: mode, limit, filter, shuffle); POST `/flashcard-study/reviews` (`@review`: card_uuid, rating 1–4, request_id, study_session_id, review_duration_ms); PATCH `/flashcard-study/cards/{cardUuid}/star` (`@toggleStar`); POST `/flashcard-tests` (`@startTest`: question_count 3–50, question_types, time_limit_minutes 1–180, reverse); GET `/flashcard-tests` (`@testHistory`); PATCH `/flashcard-tests/{attempt}` (`@saveTestDraft`); POST `/flashcard-tests/{attempt}/submit` (`@submitTest`).

## 10. Sự kiện, tiến độ, phân tích (8)

| Method, Path | Quyền | Handler |
|---|---|---|
| POST LO`/{id}/events` | GD | `LearningEventController@store` |
| GET `/student/progress` | Student | `StudentProgressController@dashboard` |
| GET `/student/courses/{course}/progress` | GD | `@course` |
| GET `/courses/{course}/learning-analytics` | Chủ | `LearningAnalyticsController@show` |
| GET `.../students` | Chủ | `@students` |
| GET `.../students/{student}` | Chủ | `@student` |
| GET `.../learning-objects/{learningObject}` | Chủ | `@learningObject` |
| GET `.../activity` | Chủ | `@activity` |

Bộ lọc: from, to, learning_object_id, search, activity, event_type, page, per_page.

## 11. FastAPI nội bộ (15)

Mọi route trừ `/health` cần `Authorization: Bearer <AI_SERVICE_TOKEN>`. Lỗi: `{detail: {code, message, stage}}`.

| Method, Path | Handler | Bên gọi (Laravel) | Schema |
|---|---|---|---|
| GET `/health` | `system.health` | Docker | |
| POST `/internal/v1/documents/process` | `documents.process_document` | `RagService::processDocument` | multipart |
| GET `/internal/v1/documents/{id}/processing-status` | | `documentProcessingStatus` | |
| DELETE `/internal/v1/documents/{id}/vectors` | | `deleteDocumentVectors` | |
| DELETE `/internal/v1/courses/{id}/vectors` | | `deleteCourseVectors` | |
| DELETE `/internal/v1/documents/{id}/processing-runs/{run}/vectors` | | `deleteProcessingRunVectors` | |
| DELETE `/internal/v1/documents/{id}/processing-runs/{run}/finalize/{checkpoint}` | | `finalizeDocumentIngestion` | |
| POST `/internal/v1/retrieval/search` | `retrieval_search` | `search` | `SearchRequest` |
| POST `/internal/v1/retrieval/source-preview` | `source_preview` | `previewSources` | `SourcePreviewRequest` |
| POST `/internal/v1/evidence/generate` | `generate_evidence` | `generateEvidence` | `EvidenceRequest` |
| POST `/internal/v1/generation/quiz` | `generate_quiz` | `generateQuiz` | `QuizGenerationRequest` |
| POST `/internal/v1/learning-objects/generate-flashcards` | | `generateFlashcards` | `FlashcardGenerationRequest` |
| POST `/internal/v1/learning-objects/generate-mindmap` | | `generateMindmap` | `MindmapGenerationRequest` |
| POST `/internal/v1/learning-objects/generate-slides` | | `generateSlides` | `SlideGenerationRequest` |
| POST `/internal/v1/fsrs/schedule` | `schedule_fsrs_review` | `FsrsService::review` | `FsrsScheduleRequest` |

## 12. Quy ước

- Không có versioning cho API công khai (`/api/...`); API nội bộ có `/internal/v1`.
- Xác thực: `Authorization: Bearer`.
- Mã trạng thái: 200, 201, 202, 401, 403, 404, 409, 413, 422, 429, 502, 503.
- Thông báo trộn Anh, Việt.
