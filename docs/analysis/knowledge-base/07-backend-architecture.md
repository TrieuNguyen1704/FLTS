# 07. Kiến trúc Backend (Laravel)

> Mốc: `201e37e`. Đọc tĩnh toàn bộ `backend/app`, `routes`, `bootstrap/app.php`, `config/`, `database/`. Hành vi chưa chạy kiểm chứng.

## 1. Tổ chức

Laravel 12 ở chế độ **API-only**: `bootstrap/app.php` chỉ đăng ký `routes/api.php` và health `/up`; lỗi dưới `api/*` luôn render JSON (`shouldRenderJsonWhen`).

```text
Route → Middleware (auth.token, role) → Controller → Model / Job / Service → MySQL, FastAPI
```

- **Không có** lớp Repository, FormRequest, Policy, Resource, Event/Listener hay Kernel riêng. Controller giữ validation, phân quyền tài nguyên, nghiệp vụ và định dạng response.
- `App\Models\User` kế thừa `Model` thuần, không phải `Authenticatable`; không dùng guard của Laravel. User được gắn vào request qua `setUserResolver` (`AuthenticateToken.php`).
- Session, cache: driver `file` (`config/session.php`, `config/cache.php`). Log: file `storage/logs/laravel.log` mức `debug` (`config/logging.php`). Filesystem: 1 disk `local` gốc `storage/app`.

## 2. Middleware

| Alias | Class | Hành vi |
|---|---|---|
| `auth.token` | `AuthenticateToken` | Đọc bearer, so SHA-256 với `users.api_token_hash`; 401 nếu thiếu/sai; tài khoản không active thì xóa hash và trả 401 |
| `role` | `EnsureRole` | 403 nếu role không nằm trong danh sách |

## 3. Controllers

| Controller | Dòng | Hàm công khai | Quy tắc đáng chú ý |
|---|---|---|---|
| `AuthController` | 122 | register, login, me, logout, requestPasswordReset, resetPassword | Email hạ chữ thường; role đăng ký chỉ lecturer/student; WelcomeMail lỗi không chặn; reset token hash, hạn 1 giờ, xóa khi dùng |
| `CourseController` | 247 | index, store, show, update, students, availableStudents, enroll, unenroll, join, regenerateEnrollmentCode, toggleEnrollment, destroy | Lọc theo role; join idempotent; unenroll giữ lịch sử; destroy: xác nhận mã → chặn nếu có tác vụ → xóa vector → xóa file → xóa DB |
| `DocumentController` | 87 | index, store, download, destroy | `mimes:pdf,doc,docx`, `max` theo `env('DOCUMENT_MAX_KB')`; lưu `documents/{course}/{uuid}.{ext}`; không xóa khi đang processing |
| `DocumentProcessingController` | 183 | start, retry, show, search, generateEvidence | `max_pages` 1–500; retry hỏi khóa FastAPI, 503 nếu không xác minh được, 409 nếu còn chạy |
| `LearningObjectController` | 881 | index, storeQuiz, storeFlashcards, storeMindmap, storeSlides, retryGeneration, regenerate, versions, restoreVersion, show, update, publish, archive, destroy | Xem mục 5 |
| `LearningObjectSourcePreviewController` | 63 | store | Giới hạn `requested_count` theo loại |
| `QuizAttemptController` | 252 | start, saveDraft, submit, history | Xem mục 6 |
| `LecturerQuizResultController` | 111 | index, show | `pass_rate` tính theo lần làm **mới nhất** của mỗi sinh viên, gộp mọi version Quiz |
| `FlashcardStudyController` | 392 | dashboard, startSession, review, toggleStar, startTest, saveTestDraft, submitTest, testHistory | Xem mục 7 |
| `LearningEventController` | 33 | store | Chỉ 3 loại event từ client; `metadata` là mảng tự do |
| `LearningAnalyticsController` | 417 | show, students, student, learningObject, activity | Nạp toàn bộ dữ liệu khóa vào bộ nhớ, tính bằng Collection |
| `StudentProgressController` | 248 | dashboard, course | Chỉ học liệu published; đọc nội dung từ `publishedVersion` |
| `BackgroundTaskController` | 126 | index | 20 run mỗi loại, gộp còn 25 |
| `AdminDashboardController` | 91 | `__invoke` | Đếm tổng hợp; gồm `jobs`, `failed_jobs` |
| `AdminUserController` | 181 | index, show, update | Không tự sửa mình; giữ ít nhất 1 admin active; audit trong transaction |
| `AdminAuditLogController` | 67 | index | Lọc `q`, `action`, `from`, `to`; phân trang |

## 4. Jobs và xử lý nền

Hàng đợi: driver `database`, bảng `jobs`, `failed_jobs`.

| Job | Queue | `$tries` | `$timeout` | Ghi chú |
|---|---|---|---|---|
| `ProcessTeachingDocument` | `documents` | 1 | 600 | Bỏ qua nếu không phải run mới nhất; `failed()` ghi lỗi an toàn |
| `GenerateQuizLearningObject` | `generation` | 1 | 1800 | `failOnTimeout`; tạo `quizzes` chỉ khi chưa có |
| `GenerateFlashcardLearningObject` | `generation` | 1 | 1800 | Sinh `card_uuid` **mới** mỗi lần chạy |
| `GenerateMindmapLearningObject` | `generation` | 1 | 1800 | Lưu `{root, markdown}` |
| `GenerateSlideLearningObject` | `generation` | 1 | 1800 | Lưu `{slides}` |

Mẫu chung của 4 job sinh học liệu: kiểm tra `status === queued` (và đúng `type`) → `generating` → gọi `RagService` → transaction với `lockForUpdate` tạo version mới → `completed`. Bắt `RagServiceException` để lưu `error_code` và thông điệp tiếng Việt an toàn. `$tries=1` của job thắng `--tries=3` của worker.

## 5. Vòng đời học liệu (`LearningObjectController`)

- **Tạo:** `request_id` UUID chống trùng; tài liệu được chọn phải thuộc khóa và `processed`; `whole_document` bắt buộc chọn tài liệu; trả 202.
- **Giới hạn tham số:**

| Loại | Trường | Khoảng | Mặc định `top_k` |
|---|---|---|---|
| Quiz | `question_count` | 3–20 | 8 |
| Flashcard | `card_count` | 5–15 | 10 |
| Mindmap | `depth` | 2–5 (regenerate: 2–4) | 10 |
| Mindmap | `target_node_count` | 10–120, mặc định 30 | |
| Slide | `slide_count` | 5–10 | 10 |
| Chung | `top_k` 3–15; `max_pages` 1–10, mặc định 5 (Quiz không gửi `max_pages`) | | |

- **Sửa:** chỉ khi `draft` hoặc có version chưa publish; luôn tạo version mới với `change_type=edited`.
  - Quiz, Flashcard: citation lấy từ request (`:310-314`, `:563-567`).
  - Mindmap: `mergeMindmapLabels` chỉ đổi nhãn, giữ cấu trúc và citation.
  - Slide: giữ citation theo `slide_number`.
- **Regenerate:** chặn khi `archived` hoặc đang có run; tham số = version mới nhất + giá trị gửi lên.
- **Restore:** sao chép version cũ thành version mới `change_type=restored`.
- **Publish:** luôn publish **version mới nhất**; kiểm định theo loại; Quiz materialize `quizzes/questions/options` nếu version chưa có; đổi `published_version_id`, `status=published`.
- **Archive:** một chiều; không có API bỏ archive.
- **Xóa:** không chặn khi đang sinh hoặc đã có bài làm (`:405-415`).
- **Thông tin trả cho Student:** `detail(studentView: true)` ẩn đáp án, giải thích, citation của Quiz và speaker notes; nhưng vẫn trả danh sách `versions` (`:510-515`).

## 6. Bài Quiz (`QuizAttemptController`)

- `start`: tiếp tục bài `in_progress` nếu còn hạn; bài hết hạn được chấm từ `draft_answers`; tạo bài mới với `expires_at`.
- `saveDraft`: nếu hết hạn thì chấm luôn, trả `timed_out`.
- `submit`: hết hạn thì chỉ chấm nháp; còn hạn yêu cầu trả lời đủ mọi câu. Chỉ tại đây mới ghi event `quiz_completed`.
- `history`: chốt bài đã hết hạn và trả lịch sử gộp mọi version.
- Điểm = đúng/tổng × 100, làm tròn 2 chữ số.

**Hệ quả đã xác nhận từ code:** bài bị chốt bởi `start`, `saveDraft` hoặc `history` **không ghi** `quiz_completed`. `LearningAnalyticsController` chỉ tính hoàn thành theo event, còn `StudentProgressController::objectProgress` còn tính theo bài làm (`:151-153`). Hai màn hình có thể cho kết quả khác nhau.

## 7. Flashcard (`FlashcardStudyController`)

- `card_uuid`: từ payload, hoặc `legacy-{object}-{id}` với dữ liệu cũ; `content_hash` = SHA-256 của mặt trước và sau.
- `review`: chống trùng bằng `request_id`; nếu nội dung thẻ đổi thì bỏ trạng thái FSRS cũ; gọi `FsrsService` **ngoài** transaction, lỗi trả 503; lưu progress và log trong transaction; tăng tiến độ phiên, phiên hoàn thành thì ghi `flashcard_session_completed`.
- `startSession`: chế độ browse, review, learn; lọc all, due, new, starred, difficult (`difficulty >= 7` hoặc có lapse).
- `startTest`: 3–50 câu; `multiple_choice`, `true_false`; snapshot đề; `correct_index` bị ẩn khi trả về; tiếp tục bài đang dở.
- Hoàn thành phiên chỉ tăng qua `review`, nên chế độ **browse không tự hoàn thành** (suy ra từ code).
- Test không đổi FSRS.
- Bài test tự chốt (qua `startTest`, `saveTestDraft`) cũng không ghi event.

**Hệ quả từ `GenerateFlashcardLearningObject`:** regenerate sinh `card_uuid` mới, nên tiến độ FSRS của thẻ cũ không nối sang version mới. `updateFlashcards` thì cố giữ `card_uuid`.

## 8. Services

| Service | Trách nhiệm |
|---|---|
| `RagService` | HTTP client tới FastAPI: bearer token, connect timeout 5 giây; timeout 600 giây mặc định, 120 giây (topic), 1.500 giây (whole-document), 30 giây (preview, xóa vector khóa học), 10 giây (status). `unwrap` đổi lỗi: 429/`GEMINI_RATE_LIMITED`, 422/`NO_GROUNDED_CONTEXT`, 502/`UNGROUNDABLE_CITATION`, `LEARNING_OBJECT_QUALITY_INSUFFICIENT`, còn lại 503 |
| `RagServiceException` | Giữ `reason`; `generationRunCode()`, `generationUserMessage()` |
| `FsrsService` | `POST /internal/v1/fsrs/schedule`, timeout 10 giây, `desiredRetention` 0,9 |
| `LearningEventRecorder` | Chống trùng theo `request_id` (409 nếu đã dùng cho đối tượng khác) |

## 9. Models và quan hệ

| Model | Quan hệ chính |
|---|---|
| `User` | courses, enrolledCourses, learningObjects, quizAttempts, uploadedDocuments, learningEvents, adminAuditLogs, accountAuditLogs; ẩn `password`, `api_token_hash` |
| `Course` | lecturer, students, documents, learningObjects; hook `creating` sinh `FLTS-XXXXXX`; **không ẩn** `enrollment_code` |
| `TeachingDocument` | course, processingRuns, latestProcessingRun |
| `DocumentProcessingRun` | document, requestedBy, extraction, chunks, sections |
| `DocumentChunk` | processingRun, section, vectorReference |
| `DocumentSection` | processingRun, parent, children, chunks |
| `LearningObject` | course, creator, versions, latestVersion, publishedVersion, quiz, quizzes, generationRuns, latestGenerationRun, flashcard*, learningEvents |
| `LearningObjectVersion` | learningObject, creator, quiz |
| `Quiz` | learningObject, learningObjectVersion, questions, attempts |
| `QuizAttempt` | quiz, student, answers |
| `Flashcard*`, `LearningEvent`, `AdminAuditLog` | Xem `09-database-design.md` |

`LearningObject::quiz()` là `hasOne` nhưng một học liệu có thể có nhiều Quiz, nên `total_questions` trong `summary()` không chắc thuộc version đang xét.

## 10. Xử lý lỗi

- Validation → 422 `{message, errors}` của Laravel.
- `abort_unless`, `abort_if` với mã 403, 404, 409, 422.
- Lỗi AI service → thông điệp an toàn, không lộ chẩn đoán.
- Lỗi job → lưu vào run; chi tiết nằm ở log.
- **Ngôn ngữ thông báo không đồng nhất:** trộn tiếng Anh và tiếng Việt, kể cả trong cùng controller (`CourseController`).
- `login` sai trả 422, không phải 401.

## 11. Email

| Mailable | Khi nào | Cơ chế |
|---|---|---|
| `WelcomeMail` | Đăng ký | Đồng bộ; có `try/catch` |
| `PasswordResetMail` | Yêu cầu đặt lại | Đồng bộ; **không** `try/catch`; link gồm email và token, dựa `FRONTEND_URL` |

Mẫu: `resources/views/emails/{welcome,password-reset}.blade.php`.

## 12. Seeder

`DatabaseSeeder`: `firstOrCreate` 3 tài khoản demo (admin, lecturer, student), khóa `FLIP-101`, ghi danh student. Chạy ở mỗi lần `api` khởi động (`backend/Dockerfile:21`). Không phân biệt môi trường.
