# FLTS — AI Agents Collaboration & Task Sync (Antigravity ↔ Codex)

> **Ghi chú 11/11/2026:** đây là nhật ký lịch sử giữa Antigravity và Codex, dừng ở 16/10/2026; snapshot và số liệu bên dưới là của thời điểm đó. Từ 03/11/2026 nhật ký bàn giao hiện hành là [`SESSION_HANDOVER.md`](SESSION_HANDOVER.md). Các tệp `docs/SPRINT_*` được nhắc tới bên dưới đã được gỡ khỏi repo ngày 11/11/2026 (còn trong lịch sử Git).

> **Mục đích:** File này là nhật ký bàn giao công việc (Handoff Log) và đồng bộ tiến độ giữa các AI Agent (**Antigravity** và **Codex**) cùng làm việc trên dự án **FLTS**.  
> **Quy tắc cho Agent:** 
> 1. Đọc file này cùng với [`PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) trước khi bắt đầu bất kỳ tác vụ nào.
> 2. Cập nhật file này sau mỗi phiên làm việc để Agent tiếp theo nắm bắt chính xác hiện trạng.
> 3. Tuyệt đối **không ghi các thông tin nhạy cảm** (API Key, Mật khẩu ứng dụng, Token thật) vào file này.

---

## 1. Trạng thái hiện tại của hệ thống (Snapshot: 26/09/2026)

* **Giai đoạn:** Đã đóng gói Sprint 1 (Foundation), sẵn sàng bước vào Sprint 2 (RAG Vertical Slice theo [`docs/SPRINT_2_EXECUTION_PLAN.md`](docs/SPRINT_2_EXECUTION_PLAN.md)).
* **Hạ tầng Docker:** 5 containers đang chạy:
  * `flts-web-1` (Vue 3 + Vite, Nginx proxy port 8080)
  * `flts-api-1` (Laravel 12 / PHP 8.4 port 8000)
  * `flts-mysql-1` (MySQL 8.4 port 3306, volume `mysql_data`)
  * `flts-mailpit-1` (Mailpit port 8025 / 1025)
  * `flts-ai-1` (FastAPI port 8001, hiện là placeholder `/health`)
* **Test Suite:** PHPUnit `docker compose exec -T api php vendor/bin/phpunit` pass **7/7 tests, 49 assertions**.

---

## 2. Nhật ký công việc vừa hoàn thành (Phiên làm việc: 26/09/2026 — Antigravity)

### Tác vụ: Tích hợp Google Mail (Gmail SMTP) & Bổ sung email chào mừng khi đăng ký

#### A. Thay đổi về mặt tính năng & kiến trúc
1. **Chuyển đổi SMTP từ Mailpit sang Gmail:**
   * Cho phép cấu hình linh hoạt qua biến môi trường trong file `.env`. Nếu không khai báo Gmail credentials, hệ thống tự động fallback về Mailpit local.
   * Đã kiểm thử gửi email thật thành công qua Google SMTP (`smtp.gmail.com:587`, TLS) tới hộp thư của Scrum Master/Dev (`shellingofficial@gmail.com`).
2. **Luồng Đăng ký (PB05 / US-05):**
   * Sau khi tài khoản được tạo thành công, hệ thống tự động gửi `WelcomeMail` thông báo kích hoạt tài khoản và cung cấp link đăng nhập.
   * Gói bọc trong `try...catch` để việc gửi mail không làm gián đoạn response 201 nếu gặp lỗi mạng.
3. **Luồng Quên mật khẩu (PB07 / US-07):**
   * Giữ nguyên cơ chế bảo mật (token SHA-256 một lần, hạn 60 phút). Khi có yêu cầu, email gửi trực tiếp về Gmail thật của người dùng kèm link đặt lại mật khẩu.

#### B. Danh sách file thay đổi & tạo mới
* **Tạo mới:**
  * [`backend/app/Mail/WelcomeMail.php`](backend/app/Mail/WelcomeMail.php): Mailable class xử lý gửi mail chào mừng.
  * [`backend/resources/views/emails/welcome.blade.php`](backend/resources/views/emails/welcome.blade.php): Template Blade email tiếng Việt.
* **Chỉnh sửa:**
  * [`backend/config/mail.php`](backend/config/mail.php): Thêm cấu hình `'encryption' => env('MAIL_ENCRYPTION')`.
  * [`backend/app/Http/Controllers/AuthController.php`](backend/app/Http/Controllers/AuthController.php): Kích hoạt gửi `WelcomeMail` trong action `register`.
  * [`docker-compose.yml`](docker-compose.yml): Truyền động các biến môi trường `MAIL_*` từ `.env` vào container `api`.
  * [`backend/tests/Feature/SprintOneApiTest.php`](backend/tests/Feature/SprintOneApiTest.php): Bổ sung `Mail::fake()` và kiểm tra `Mail::assertSent(WelcomeMail::class)`.
  * [`.env.example`](.env.example) & [`backend/.env.example`](backend/.env.example): Bổ sung template cấu hình SMTP.
  * [`.env`](.env) (local): Đã nạp cấu hình Gmail thật (file này được `.gitignore` bảo vệ tuyệt đối).

### Tác vụ 2: Việt hóa toàn bộ giao diện Frontend & Chuẩn hóa trải nghiệm như sản phẩm thật

#### A. Thay đổi về mặt giao diện & trải nghiệm (UX/UI)
1. **Trang Đăng nhập (`/login`):**
   * Lược bỏ hoàn toàn các đoạn text ám chỉ demo (bỏ các ghi chú "Sprint 1 demo", "không phải MVP", v.v.).
   * Lược bỏ toàn bộ các nút chọn nhanh tài khoản demo (`.demo-accounts`, "Lecturer", "Student", "Administrator") và mật khẩu mặc định. Người dùng tự nhập tài khoản thủ công.
   * Để trống ô email và mật khẩu khi mới tải trang (sẵn sàng cho người dùng thật).
   * Việt hóa toàn bộ nhãn, thông báo, nút bấm, tiêu đề và thông điệp chào mừng.
2. **Các màn hình & Thành phần còn lại:**
   * Việt hóa 100% tất cả các màn hình: `RegisterView`, `PasswordRecoveryView`, `LecturerDashboardView`, `CourseManagementView`, `CourseDetailView`, `StudentDashboardView`, `AdminDashboardView`, `AccessUnavailableView`, `NotFoundView`.
   * Việt hóa các components: `AppSidebar`, `AppTopbar`, `AppModal`, `CourseCard`, `FileDropzone`, `StatusBadge`.
   * Định dạng ngày giờ chuẩn tiếng Việt (`vi-VN`) trong `formatters.js`.
   * Chuẩn hóa thẻ `<title>` và `<html lang="vi">` trong `index.html`.
   * Giữ nguyên toàn bộ cấu trúc tên biến, API contract, routes và logic backend nội bộ.
   * Đã build thành công bản production Vite và cập nhật container `flts-web-1`.

---

## 3. Hướng dẫn bàn giao cho Codex (Next Steps)

Khi **Codex** tiếp nhận công việc, hãy chú ý các định hướng tiếp theo:

1. **Về Git:**
   * Tính năng Google Mail SMTP đã được merge vào `main` (PR #4, `050691e`).
   * Các thay đổi Việt hóa giao diện đang được đưa lên qua nhánh `feature/vietnamese-ui-localization` và mở Pull Request vào `main`.
2. **Về Sprint 2 Backlog (Ưu tiên tiếp theo):**
   * **Task 1 (Queue Worker):** Hiện tại email gửi đồng bộ (sync) nên request API mất ~1-2s chờ Google SMTP. Bước tiếp theo nên cấu hình `queue-worker` trong `docker-compose.yml` (`php artisan queue:work`) và chuyển `Mail::to()->send()` sang `Mail::to()->queue()`. Queue này cũng sẽ dùng cho pipeline xử lý tài liệu Sprint 2.
   * **Task 2 (PB13 State Machine & Schema):** Tạo migration cho `document_processing_runs` (lưu các stage: `queued`, `extracting`, `cleaning`, `chunking`, `embedding`, `persisting`).
   * **Task 3 (PB15/PB16 Text Extraction):** Triển khai trích xuất văn bản trong `ai-service` bằng `pypdf` (PDF text-based) và `python-docx` (DOCX).

---

## 4. Codex verification & AI decision update — 02/10/2026

- Đã đọc toàn bộ handoff, master context, codebase guide và Sprint 2 execution plan; không triển khai feature/package Sprint 2 trong phiên xác minh này.
- Git sạch trên `main` tại `371ddca`; PR #4 và PR #5 đã merge.
- Đã xác minh source Gmail SMTP/`WelcomeMail`, fallback Mailpit, UI tiếng Việt và login không còn nút/text tài khoản demo.
- `docker compose ps` xác nhận `api`, `web`, `mysql`, `mailpit`, `ai` đều Up; MySQL và Mailpit healthy.
- PHPUnit trong API container pass **7 tests, 50 assertions**. Con số 49 trong snapshot cũ đã tăng một assertion do test `WelcomeMail` của PR #4.
- Quyết định mới của project lead: Google Gemini thay OpenAI cho Sprint 2 — embedding `text-embedding-004` (768 dimensions), generation `gemini-1.5-flash`; ChromaDB local là vector store chính thức của vertical slice.
- Không ghi Gemini API key vào tài liệu hoặc source. `PROJECT_CONTEXT.md` và `docs/SPRINT_2_EXECUTION_PLAN.md` đã được đồng bộ quyết định; package/image versions và các tham số còn TBD phải được pin khi bắt đầu branch triển khai.

## 5. Sprint 2 implementation handoff — 05/10/2026

- Branch in progress: `feature/sprint2-rag-vertical-slice`; do not merge or report Sprint 2 complete without PR/review and the evidence below.
- The 5-service snapshot is obsolete. Compose now has 7 services: `api`, `queue-worker`, `ai`, `chroma`, `mysql`, `mailpit`, `web`. `api` must be healthy before worker starts.
- Implemented code: Laravel queue/processing-runs/chunk/vector-reference migrations, authorized processing/retry/status/retrieval/evidence endpoints, FastAPI PDF/DOC/DOCX parser + cleaner/chunker + Chroma + Gemini SDK, and real Lecturer RAG controls in Course Detail. Legacy DOC uses `antiword` with a timeout; OCR is not implemented.
- Verified at this checkpoint: Docker services Up (API/AI/MySQL/Chroma/Mailpit healthy), Laravel test suite 15 tests / 80 assertions, FastAPI 9 tests. Laravel covers queue/retry/ownership, the multipart Laravel→FastAPI file contract, deletion-vs-processing protection, vector cleanup and safe public errors. The FastAPI suite covers a real local Chroma process/retrieve/course-filter/delete lifecycle with deterministic test vectors and rejects a missing service token; it does not claim Gemini verification. A missing key results in an explicit error; it is not a processed document.
- Security blocker: the Gemini key shared in chat must be revoked/rotated. Never copy it from chat. Put only the replacement in ignored `.env` (`GEMINI_API_KEY`); set a non-default `AI_SERVICE_TOKEN` too. Real embedding/generation E2E has not run until that is done.

## 6. Gemini API & Service Token verification — 05/10/2026 (Antigravity)

- **Cấu hình Secret Local:** Đã nạp thành công `AI_SERVICE_TOKEN` và `GEMINI_API_KEY` vào file local `.env` (được `.gitignore` bảo vệ).
- **Phát hiện & Sửa lỗi tương thích Gemini SDK:**
  1. Mô hình `text-embedding-004` bị lỗi 404 trên API v1beta của `google-genai` SDK. Đã chuyển sang `gemini-embedding-001` và cấu hình `output_dimensionality=768` để chuẩn hóa đúng vector 768 chiều theo kiến trúc của nhóm.
  2. Khắc phục lỗi đóng kết nối `RuntimeError: Cannot send a request, as the client has been closed` do SDK garbage-collect `Client` ẩn danh: đã gán biến tường minh `client = gemini_client()`.
  3. Mô hình sinh văn bản hoạt động ổn định với `gemini-2.5-flash`.
- **Trạng thái kiểm thử thực tế:**
  * Toàn bộ 7 services Docker đều đang chạy Up và Healthy (`api`, `ai`, `chroma`, `mysql`, `mailpit`, `queue-worker`, `web`).
  * Gọi trực tiếp Gemini Embedding tạo vector 768 chiều: **Thành công 100%**.
  * Gọi trực tiếp Gemini Generation với `gemini-2.5-flash`: **Thành công 100%**.
  * Chạy `pytest` trong container `ai`: **9/9 tests passed**.
  * Chạy `phpunit` trong container `api`: **15/15 tests, 80 assertions passed**.

## 7. RAG Processing Failure Diagnosis, Root Cause Fix & Full E2E Verification — 05/10/2026 (Antigravity)

### A. Nguyên nhân gốc rễ lỗi "Processing could not be completed" (HTTP 502 Bad Gateway)
1. **Payload quá lớn:** Ban đầu `embed(contents=contents)` gửi toàn bộ các chunks (ví dụ 294 chunks của file PDF 89 trang) trong **1 request duy nhất**. Gemini API từ chối payload lớn, dẫn đến HTTP 502 `EMBEDDING_FAILED`.
2. **Gemini Free Tier Quota:**
   - Quota embedding trên gói Free của Google là **100 requests / phút** và **1.000 requests / ngày** trên model `gemini-embedding-001`.
   - Quá trình test liên tục trước đó làm cạn kiệt quota ngày (1.000 requests) của `gemini-embedding-001`.
3. **Queue Worker timeout & thiếu cơ chế retry 429 ở AI service:**
   - Queue worker của Laravel có `backoff = 5` giây và `timeout = 180` giây. Khi Gemini trả về lỗi `429 RESOURCE_EXHAUSTED` (yêu cầu chờ 30s - 50s để reset hạn ngạch phút), FastAPI lập tức quăng lỗi 502 thay vì chờ và thử lại.
   - Worker thử lại 3 lần trong vòng 15 giây (vẫn trong khoảng thời gian quota bị khóa) khiến job bị đánh dấu `failed` và ghi nhận `Processing could not be completed`.

### B. Các giải pháp đã triển khai & tối ưu hóa mã nguồn
1. **Chuyển sang `gemini-embedding-2`:** Cập nhật `.env` và `.env.example` sang `GEMINI_EMBEDDING_MODEL=gemini-embedding-2` (hạn ngạch ngày còn nguyên vẹn, hỗ trợ native 768 dimensions).
2. **Batching & định dạng chuẩn `list[types.Content]`:**
   - Chia nhỏ dữ liệu thành từng batch 40 chunks (`batch_size = 40`).
   - Đóng gói mỗi chunk thành `types.Content(parts=[types.Part.from_text(text=item)])` để đảm bảo mỗi chunk trả về đúng 1 vector 768 chiều độc lập trong `resp.embeddings`.
3. **Cơ chế tự động backoff & retry thông minh cho 429:**
   - Viết hàm `extract_retry_delay(err_str)` tự động bóc tách thời gian chờ chính xác từ Gemini (`retry in Xs` hoặc `retryDelay`), giới hạn cận an toàn trong khoảng `[15s, 60s]`.
   - Thiết lập `max_retries = 15` cho mỗi batch, tự động sleep và tiếp tục xử lý khi quota reset thay vì throw exception.
4. **Nâng Timeout hệ thống lên 600 giây (10 phút):**
   - [`backend/app/Services/RagService.php`](backend/app/Services/RagService.php): Tăng `$this->client()->timeout(600)`.
   - [`backend/app/Jobs/ProcessTeachingDocument.php`](backend/app/Jobs/ProcessTeachingDocument.php): Tăng `public int $timeout = 600`.
   - [`docker-compose.yml`](docker-compose.yml): Cập nhật queue worker `--timeout=600`.
   - Đảm bảo các tài liệu PDF sách giáo trình dung lượng lớn (hàng trăm trang) có đủ thời gian chờ quota reset mà không bị worker kill.

### C. Kết quả kiểm thử End-to-End (E2E) thực tế
1. **Xử lý tài liệu Document 4 (`C1SE32-Proposal_FLTS_ver1.1.docx` — 46 chunks):**
   - Queue worker chạy thành công sau 6 giây.
   - `processing_status`: **`processed`** (Thành công).
2. **Xử lý tài liệu Document 5 (`[studocu.com] - Tập Bài Giảng Kinh Tế Chính Trị Mác - Lênin.pdf` — 89 trang, 294 chunks):**
   - AI service tự động chia 8 batches, tự động vượt qua các đợt rate limit (chờ 20s - 55s mỗi đợt) và hoàn tất sau 3 phút 35 giây.
   - `processing_status`: **`processed`** (Thành công).
   - Toàn bộ 294 vectors và chunks đã được lưu trữ an toàn trong ChromaDB và MySQL database (`flts_document_chunks`).
3. **Kiểm thử RAG Search (ChromaDB Retrieval):**
   - Query: `"kinh tế thị trường định hướng xã hội chủ nghĩa"`.
   - Trả về 3 chunks có độ tương đồng cực cao (score ~ 0.795), trích xuất chính xác nội dung từ tài liệu vừa nạp.
4. **Kiểm thử Grounded Evidence Generation (`gemini-2.5-flash`):**
   - Prompt: `"Nêu tính ưu việt của kinh tế thị trường định hướng xã hội chủ nghĩa"`.
   - Trả về câu trả lời tiếng Việt mạch lạc, kèm đầy đủ trích dẫn `citations` (vector IDs chính xác) và đánh giá giới hạn `limitations`.

## 8. Codex follow-up verification — 05/10/2026

- Xác minh độc lập runtime: cả 7 service đang chạy; health AI trả `gemini-embedding-2`, `gemini-2.5-flash`, ChromaDB và trạng thái Gemini configured.
- Hiện còn hai chứng cứ có thể đối chiếu trực tiếp: run 14/document 5 có 294 chunks + 294 vector references; run 15/document 2 có 257 chunks + 257 vector references. Chroma giữ vector có course/document metadata tương ứng.
- Source/config đã được đồng bộ để model fallback của Compose, Laravel và FastAPI đều là `gemini-embedding-2` / `gemini-2.5-flash`; batch size 40 và retry limit 15 được đưa thành biến môi trường. Bổ sung FastAPI regression test cho batching, vector order, retry 429 và lỗi provider an toàn.
- Re-run regression: Laravel **15 tests / 80 assertions**; FastAPI **13 passed** (một cảnh báo deprecation không chặn test). Chi tiết evidence/boundary ở `docs/SPRINT_2_E2E_EVIDENCE.md`.
- Không suy diễn rằng toàn Sprint 2 đã Done: document DOCX 4 trong handoff đã bị xóa nên cần chạy lại để có evidence DB/Chroma; cần capture mới UI retrieval/evidence, Chroma restart với document thật và fixture/authorization/error matrix.

## 9. Codex evidence-response repair verification — 05/10/2026

- Sửa nguyên nhân 502 sau khi khắc phục 504: Gemini không còn phải sinh vector ID. Service yêu cầu `citation_indexes`, kiểm tra index nằm trong tập source retrieve, rồi map phía server sang vector ID/metadata thật.
- Retrieval/context redact địa chỉ e-mail; page/paragraph/table locator còn đúng khi chunk overlap. Tương tác UI gặp quota Gemini trả 429 an toàn/thử lại thay vì chờ retry dài; Nginx có timeout RAG tương ứng.
- Kiểm chứng sau recreate app services: 7 service Compose running (API/AI/MySQL/Chroma/Mailpit healthy); real internal Gemini evidence request thành công và trả 2 citations. FastAPI: **16 passed** (1 warning không chặn); Laravel: **16 tests / 83 assertions**.
- Phần chưa đủ evidence vẫn giữ nguyên: DOCX fixture/run mới, real-document Chroma restart, cross-account/UI capture, corrupt/empty fixture matrix và PR/review/ceremony evidence.

## 10. Sprint 3 Architectural Decisions & Master Execution Blueprint — 06/10/2026 (Antigravity)

### A. Quyết định phạm vi & định mức công việc (Scope vs Capacity)
* **Khung năng lực nhóm:** 128 giờ cho 4 thành viên.
* **Quyết định cam kết Core Sprint 3 (Tổng estimate: 110 giờ):** Tập trung xây dựng trọn vẹn chu trình học tập tương tác trắc nghiệm (Quiz Learning Object Vertical Slice):
  1. `PB24 / US-15` — Sinh câu hỏi Quiz tự động bằng RAG (22h)
  2. `PB28 / US-19` — Kiểm định cấu trúc Schema JSON đầu ra (10h)
  3. `PB29 / US-20` — Tùy biến tham số sinh câu hỏi: độ khó, số lượng, chủ đề (8h)
  4. `PB30 / US-21` — Xem trước bộ câu hỏi Quiz (Preview) (12h)
  5. `PB31 / US-22` — Giảng viên chỉnh sửa câu hỏi/đáp án/giải thích (Edit) (12h)
  6. `PB33 / US-24` — Phê duyệt và Xuất bản học liệu (Approve & Publish) (14h)
  7. `PB34 / US-25` — Quản lý trạng thái (`draft`, `published`, `archived`) & Lịch sử phiên bản (8h)
  8. `PB35 / US-27` — Không gian học tập của Sinh viên (Student Course Workspace) (10h)
  9. `PB36 / US-28` — Sinh viên làm bài, nộp bài, chấm điểm & xem giải thích (Quiz Interaction) (16h)
* **Quyết định Stretch Goals:** `PB25 / US-16` (Flashcard Generation — 18h) và `PB32 / US-23` (Regeneration — 10h) được xếp vào Stretch Goals, chỉ triển khai khi chu trình Quiz hoàn thành và pass toàn bộ test/evidence.

### B. Quyết định nghiệp vụ sư phạm (Pedagogical & Business Rules)
1. **Làm lại bài Quiz (Retake Policy):** Sinh viên được phép làm bài nhiều lần (không giới hạn lượt làm mặc định). Hệ thống lưu lại toàn bộ các lần làm (`attempt_number`, điểm số, thời gian) trong bảng `quiz_attempts`, hiển thị điểm số lần mới nhất và điểm cao nhất.
2. **Phản hồi tức thì & Minh bạch nguồn học liệu (Instant Feedback & Grounding):** Khi sinh viên nộp bài, hệ thống chấm điểm tự động ngay lập tức, hiển thị đáp án đúng/sai kèm lời giải thích trích dẫn chính xác từ tài liệu giáo trình (phục vụ phương pháp Lớp học đảo ngược - Flipped Learning).
3. **Chống ảo giác (Anti-hallucination):** Toàn bộ câu hỏi Quiz chỉ được tạo từ các chunks RAG có thật của môn học. Gemini trả về `citation_indexes` và FastAPI map sang vector ID / metadata thật tương tự cơ chế đã kiểm chứng ở PR #8.

### C. Thiết kế CSDL (Database Schema Design)
* `learning_objects`: `id`, `course_id`, `type` (`quiz`, `flashcard`), `title`, `description`, `status` (`draft`, `published`, `archived`), `created_by`, `published_at`, `timestamps`.
* `learning_object_versions`: `id`, `learning_object_id`, `version_number`, `content_payload` (JSON), `generation_params` (JSON), `created_by`, `timestamps`.
* `quizzes`: `id`, `learning_object_id`, `time_limit_minutes`, `passing_score` (default 60), `total_questions`, `timestamps`.
* `quiz_questions`: `id`, `quiz_id`, `question_index`, `question_text`, `question_type` (`single_choice`), `explanation`, `citations` (JSON), `timestamps`.
* `quiz_options`: `id`, `quiz_question_id`, `option_index`, `option_text`, `is_correct` (boolean), `timestamps`.
* `quiz_attempts`: `id`, `quiz_id`, `student_id`, `attempt_number`, `score` (0-100), `total_correct`, `started_at`, `submitted_at`, `status` (`in_progress`, `completed`), `timestamps`.
* `quiz_attempt_answers`: `id`, `quiz_attempt_id`, `quiz_question_id`, `selected_option_id`, `is_correct` (boolean), `timestamps`.

### D. Contract FastAPI: `POST /internal/v1/generation/quiz`
* **Input:** `course_id`, `topic`, `difficulty` (`easy`, `medium`, `hard`), `question_count` (3–20), `document_ids` (tùy chọn), `top_k`.
* **Output:** JSON tuân thủ Pydantic schema với `questions`: `[ { question, options: [str], correct_index: int, explanation: str, citation_indexes: [int] } ]`.
* **Chống rò rỉ:** Header `Authorization: Bearer <AI_SERVICE_TOKEN>`. Sinh bằng `gemini-2.5-flash` qua `response_schema`.

### E. Quy tắc an toàn Git & Triển khai
* Tạo nhánh mới từ `main` mới nhất: `feature/sprint3-quiz-learning-objects`.
* Tuyệt đối không push trực tiếp vào `main`. Mọi thay đổi phải đi qua Pull Request.
* Tuyệt đối không xóa volumes Docker, dữ liệu MySQL hoặc ChromaDB hiện có.

## 11. Codex Sprint 3 implementation handoff — 06/10/2026

- Nhánh `feature/sprint3-quiz-learning-objects` đã triển khai 9 PB core của Quiz vertical slice; không triển khai PB25 Flashcards hoặc PB32 Regenerate.
- FastAPI có `/internal/v1/generation/quiz`, Pydantic structured schema và server-side citation mapping. Laravel có 7 migration/model, ownership/enrollment RBAC, draft edit/version, publish/archive và Student attempt/score/feedback/retake.
- Vue có Lecturer generation/preview/editor và Student course/attempt views, đều gọi backend thật qua `learningObjectService`; không có mock learning-object data.
- Kiểm chứng: PHPUnit 23 tests/136 assertions; Pytest 19 passed; 7 Compose services running; Chroma giữ 551 vectors; real Gemini tạo 3/3 câu grounded. Browser E2E tạo Learning Object #1 ở Course 4, lưu Version 2, publish, Student làm hai lượt 33.33 và 100.
- Dữ liệu browser E2E được giữ lại để demo. Không reset volume. Tài liệu bằng chứng đầy đủ: `docs/SPRINT_3_EXECUTION_STATUS.md`.
- Việc còn lại ngoài code local: push branch, PR, CI/review/merge; không tự điền Actual hours trong workbook. Các giới hạn còn lại gồm timer chưa cưỡng chế, chưa restore version, chưa Flashcards/Regenerate/analytics.

## 12. Codex async generation, course deletion and UI handoff — 06/10/2026

- Đã thay synchronous Quiz generation từng gây cURL timeout 600 giây bằng `learning_object_generation_runs` và `GenerateQuizLearningObject` trên queue riêng `generation`. API trả `202`; Vue poll 3 giây, hiển thị trạng thái/retry; UUID `request_id` làm request idempotent.
- `ProcessTeachingDocument` chạy queue `documents`; Compose có `queue-worker` và `generation-worker`. FastAPI dùng `run_in_threadpool()` cho extraction/chunk/embed/Chroma write để health và request tương tác không bị khóa bởi retry document dài.
- Đã thêm `DELETE /api/courses/{course}` và FastAPI `DELETE /internal/v1/courses/{course_id}/vectors`. Chỉ owner Lecturer được xóa, phải nhập chính xác course code; chặn task active; vector failure giữ nguyên course/file; foreign-key cascade xóa enrollment/document/learning object/Quiz/attempt.
- UI được tinh gọn theo hướng sản phẩm: bỏ icon trang trí, banner/slogan kỹ thuật, workbench RAG khỏi Course Detail, giảm radius/shadow/card lồng nhau; nút và nội dung dùng tiếng Việt theo tác vụ.
- Evidence: 8 services running; migration 21 ran; PHPUnit 29/167; Pytest 20; Vite production build pass. Smoke test Course 5 tạo Learning Object #2: HTTP `202` sau 135 ms, worker chạy 16 giây và hoàn thành 3 câu/version 1. Volumes không bị reset.
- Nhánh vẫn là `feature/sprint3-quiz-learning-objects`; cần commit/push, mở PR và chờ CI/review. Không push trực tiếp `main`.

## 13. Antigravity Sprint 3 UX, Background Task Center & Student Enrollment completion — 06/10/2026

- **Nhánh triển khai:** `feature/sprint3-ux-enrollment-progress` tạo từ commit `4892115`.
- **Background Task Center (Toàn cục & Bất đồng bộ):**
  - Endpoint `GET /api/background-tasks`: Tổng hợp toàn bộ tác vụ nền (Document Processing Runs & Quiz Generation Runs) của các khóa học thuộc Lecturer.
  - Trả về cấu trúc chuẩn: `id`, `type`, `course_id`, `course_name`, `course_code`, `title`, `status`, `stage`, `stage_label`, `started_at`, `finished_at`, `error_message`, `retryable`, `target_url`, `is_active`.
  - Store `backgroundTasks.js`: Polling tập trung 3.5s khi bận, 15s khi nhàn rỗi; tự động dừng khi tab ẩn (`document.visibilityState === 'hidden'`) và refresh tức thì khi tab hiển thị lại; thông báo toast chính xác 1 lần khi task xong hoặc lỗi (không spam).
  - Component `BackgroundTaskCenter.vue` tích hợp tại `AppTopbar.vue`: Icon và badge số lượng task đang chạy, ngăn kéo slide-over hiển thị chi tiết, thanh tiến trình indeterminate kèm tên stage backend (không giả lập phần trăm), nút thử lại và điều hướng nhanh.
- **Quản lý sinh viên (Student Enrollment Management):**
  - Endpoints backend trong `CourseController`:
    - `GET /api/courses/{course}/students`: Danh sách sinh viên đã ghi danh kèm số lượt làm bài Quiz (`attempts_count`).
    - `GET /api/courses/{course}/students/available`: Tìm kiếm sinh viên khả dụng (`role = 'student'`, `account_status = 'active'`, chưa ghi danh vào khóa).
    - `POST /api/courses/{course}/enrollments`: Ghi danh sinh viên, kiểm tra bắt buộc tài khoản đang active.
    - `DELETE /api/courses/{course}/enrollments/{student}`: Hủy ghi danh, bảo lưu toàn bộ lịch sử điểm số và bài thi (`quiz_attempts`) trong CSDL.
  - Phân quyền (RBAC): Chỉ Giảng viên sở hữu khóa học mới có quyền truy cập và thao tác (chặn 403 cho người dùng khác).
- **Tái thiết kế giao diện (UI Redesign):**
  - `CourseDetailView.vue` cấu trúc lại thành 4 tab: "Tổng quan", "Tài liệu", "Quiz trắc nghiệm", "Sinh viên", đồng bộ URL query `?tab=...`.
  - Bổ sung modal tìm kiếm và ghi danh sinh viên, modal xác nhận hủy ghi danh an toàn.
  - Cập nhật số liệu thống kê bài Quiz chính xác trên `LecturerDashboardView.vue`.
  - Loại bỏ hoàn toàn slogan quảng cáo và icon trang trí không cần thiết, đạt chuẩn giáo dục chuyên nghiệp.
- **Kết quả kiểm chứng:**
  - PHPUnit test suite: **33 tests, 195 assertions PASSED (100%)** bao gồm test suite mới `SprintThreeEnrollmentAndTasksTest`.
  - FastAPI Pytest: **20 tests PASSED (100%)**.
  - Production build web: **Vite build thành công (67 modules, 0 errors)**.
  - ChromaDB: **551 vectors nguyên vẹn**.
  - Docker Compose: Toàn bộ 8 services hoạt động bình thường, healthy.
  - Kiểm thử Live API: Endpoint background-tasks, danh sách sinh viên, ghi danh và hủy ghi danh hoạt động chính xác với HTTP 200.

## 14. Antigravity Course Join Code & Math Formulas Normalization (KaTeX) completion — 06/10/2026

- **Nhánh triển khai:** `feature/sprint3-ux-enrollment-progress`
- **Mã ghi danh khóa học (Course Join Code):**
  - Migration `2026_10_06_000022_add_enrollment_code_to_courses_table.php` bổ sung `enrollment_code` (string 16, unique) và `is_enrollment_open` (boolean, default true). Tự động tạo mã `FLTS-XXXXXX` cho các khóa học hiện có.
  - `Course.php`: Tự động gán mã ghi danh và trạng thái mở khi tạo khóa học qua booted hook `creating`.
  - Backend Endpoints trong `CourseController`:
    - `POST /api/courses/join`: Cho phép sinh viên (`role = 'student'`, `active`) tự tham gia khóa học qua mã; kiểm tra trạng thái mở/đóng và xử lý idempotent nếu đã ghi danh từ trước.
    - `POST /api/courses/{course}/enrollment-code/regenerate`: Giảng viên tạo mã mới khi mã cũ bị lộ; mã cũ mất hiệu lực ngay, sinh viên đã ghi danh không bị ảnh hưởng.
    - `PATCH /api/courses/{course}/enrollment-code/toggle`: Giảng viên tạm dừng hoặc mở lại việc nhận sinh viên mới.
  - Giao diện người dùng:
    - `StudentDashboardView.vue`: Nút "+ Tham gia bằng mã" trên tiêu đề và modal nhập mã `FLTS-XXXXXX`.
    - `CourseDetailView.vue` Tab Sinh viên: Thẻ thông tin mã ghi danh nổi bật (phông chữ monospace lớn), huy hiệu trạng thái mở/đóng, nút sao chép vào clipboard, nút đổi mã mới kèm modal xác nhận an toàn, và nút chuyển đổi đóng/mở ghi danh.
- **Khắc phục lỗi ký hiệu toán học & Tích hợp KaTeX:**
  - Khắc phục triệt để lỗi mã hóa ký tự font Symbol legacy từ tệp Word/PDF xuất sang (`0xC8` $\rightarrow$ `È` $\rightarrow$ `∪`, `0xC7` $\rightarrow$ `Ç` $\rightarrow$ `∩`, `Î` $\rightarrow$ `∈`, `Ï` $\rightarrow$ `∉`, `Ì` $\rightarrow$ `⊂`, `Í` $\rightarrow$ `⊆`).
  - Giải pháp 3 tầng:
    1. **Tầng tiền xử lý văn bản AI (`rag_pipeline.py`):** Regex chuẩn hóa các ký hiệu toán học trong `clean_text` trước khi chunking và vector embedding.
    2. **Tầng Prompt AI (`main.py`):** Tối ưu hóa prompt bằng tiếng Anh ngắn gọn, phổ quát cho mọi lĩnh vực khoa học/kỹ thuật/kinh tế/xã hội, yêu cầu bao bọc công thức trong dấu `$ ... $`.
    3. **Tầng hiển thị Frontend (`MathText.vue`):** Tự động chuẩn hóa ký tự lỗi thừa kế và biên dịch công thức LaTeX bằng thư viện KaTeX; tích hợp trong `QuizAttemptView.vue` (làm bài) và `QuizEditorView.vue` (xem trước khi biên soạn).
- **Kết quả kiểm chứng và chất lượng:**
  - PHPUnit: **34 tests, 212 assertions PASSED (100%)** với test tự động bổ sung `test_student_can_join_course_by_code_and_lecturer_can_manage_code`.
  - AI Service Pytest: **21 tests PASSED (100%)** với test bổ sung `test_clean_text_normalizes_legacy_symbol_font_encodings`.
  - Frontend Build: **73 modules transformed, 0 errors**.
  - ChromaDB: **551 vectors nguyên vẹn 100%**.
  - Docker Compose: Toàn bộ 8 services Up & Healthy.

## 15. Codex Sprint 4 Phase 1 Flashcard handoff — 16/10/2026

- Nhánh làm việc: `feature/sprint4-flashcard-vertical-slice`, base `4698773`; không push trực tiếp `main`.
- Đã triển khai PB25/US-16 carry-over: migration enum, FastAPI structured generation/citation mapping/`max_pages`, Laravel queue job/API/version/publish/RBAC, Vue Lecturer editor/preview + Student player.
- File entry points: `GenerateFlashcardLearningObject.php`, `LearningObjectController@storeFlashcards/updateFlashcards`, `RagService::generateFlashcards`, `ai-service/main.py::generate_flashcards`, `LearningObjectsView.vue`, `FlashcardEditorView.vue`, `FlashcardPlayer.vue`, `StudentFlashcardView.vue`.
- E2E thật: course 5 `MTH-254`, object 9 `Ôn tập Quan hệ và Hàm`, 5 cards, published; generation-worker khoảng 20 giây; Student mở/lật/chuyển thẻ thành công.
- Tests: PHPUnit 41/41 (266 assertions), Pytest 26/26, Vite build 86 modules; Compose 8 services Up.
- Chroma count thực tế trước Phase 1 là 645, khác snapshot 551 ở Section 14. Không xóa/reset để ép về 551; cần coi 645 là baseline runtime hiện tại và truy Git/processing history nếu cần giải thích nguồn 94 vectors tăng thêm.
- Runtime thật: Laravel 12/PHP 8.4/Python 3.12/MySQL 8.4; prompt Sprint 4 ghi các version cũ. Frontend không có Tailwind/Pinia/Lucide; không cài thêm package trong Phase 1.
- Đã redaction Gemini key thật bị ghi trong `docs/SPRINT_2_EXECUTION_PLAN.md` từ lịch sử trước; cần rotate key vì xóa khỏi working tree không xóa secret khỏi Git history.
- Chưa làm: Mindmap, Slides, persistent spaced repetition, analytics, restore version. Xem `docs/SPRINT_4_PHASE1_EVIDENCE.md` và Section 7 của `docs/SPRINT_4_EXECUTION_PLAN.md`.

## 16. Codex handoff — Sprint 4 Mindmap & Interactive Slides (16/10/2026)

- Branch làm việc: `feature/sprint4-mindmap-and-slides`, bắt đầu từ `main@e594a9d`. Không push trực tiếp `main`.
- Đã triển khai PB26/US-17 và PB27/US-18 end-to-end: FastAPI endpoints/schema/prompt/citation mapping; Laravel owner-only routes, queue jobs, retry, version, publish/archive; Background Task Center; Vue Lecturer editor/viewer; Student learning hub/viewer.
- File chính mới: `GenerateMindmapLearningObject.php`, `GenerateSlideLearningObject.php`, `MindmapViewer.vue`, `MindmapNodeEditor.vue`, `SlidePlayer.vue`, `MindmapEditorView.vue`, `SlideEditorView.vue`, `StudentMindmapView.vue`, `StudentSlideView.vue`, hai Pytest file và `SprintFourMindmapSlideApiTest.php`.
- Mindmap chỉ cho Lecturer sửa label. Backend ghép label mới với cấu trúc/citation từ snapshot cũ để chống giả nguồn. Slide cho sửa nội dung và notes nhưng cũng giữ citation server-side. Student API xóa speaker notes.
- E2E thật: Mindmap LO 11, Slide LO 12, Course 4/Document 5; cả hai `published` và Student xem được. Mindmap attempt 4 mới thành công sau một Gemini 503 và một recursive output có null child; Slide attempt 2 thành công. Đây là evidence hữu ích cho queue/retry, không được xóa lịch sử run.
- Đã kiểm tra: PHPUnit 47/47 (314 assertions), Pytest 33/33, Vite build 98 modules, đủ 8 container Up, Chroma 645 vectors.
- Phần chưa làm vẫn gồm persistent spaced repetition, analytics, restore version, export Mindmap/Slides, media-rich slides và báo cáo/PR governance. Xem `docs/SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md`.

## 17. Codex handoff — Quiz results, timer và Flashcard FSRS (17/10/2026)

- Nhánh làm việc: `codex/quiz-results-timed-flashcard-study`, tạo từ `main@1d43f19`. Không push trực tiếp `main`.
- Lecturer Quiz results: route nằm trong `backend/routes/api.php`, logic tại `LecturerQuizResultController.php`, giao diện tại `QuizResultsView.vue`; link “Xem kết quả” xuất hiện trên Quiz card trong Course Detail. Báo cáo gồm summary, latest/best/all attempts và từng câu/đáp án/giải thích/citation.
- Timed Quiz: migration `000024`; `QuizAttemptController` tạo `expires_at`, lưu draft, khôi phục phiên, tự nộp và chỉ chấm dữ liệu đã lưu trước deadline. `QuizAttemptView.vue` dùng giờ server để countdown/autosave, cảnh báo rời trang và tự nộp. Không tin thời gian hoặc payload muộn từ browser.
- Flashcard learning: migration `000025` tạo bảng và `000026` thêm draft/autosubmit cho Flashcard Test; model/controller chính là `FlashcardProgress`, `FlashcardStudySession`, `FlashcardReviewLog`, `FlashcardTestAttempt`, `FlashcardStudyController`. FastAPI có `/internal/v1/fsrs/schedule`, package `fsrs==6.3.2`; Laravel gọi qua `FsrsService` với internal bearer token.
- Student Flashcard UI có 6 tab: Tổng quan, Flashcards, Ôn tập, Học, Kiểm tra, Tiến độ. `FlashcardPlayer.vue` hỗ trợ Space, ←/→, H, S, R, F, 1–4; tiến độ, sao, review log và test history đều ở backend, không còn là state tạm trong component.
- An toàn dữ liệu: migration tăng dần; không dùng `migrate:fresh`, không xóa volume. Chroma còn 645 vectors sau thay đổi. FSRS không gọi Gemini nên không phụ thuộc quota.
- Kiểm chứng: Docker 8 service chạy; PHPUnit 51 tests, Pytest 36 tests, Vite build pass. Browser E2E đã mở report/detail Quiz và đã ghi một review FSRS thật rồi reload xác minh persistence.
- Giới hạn còn lại: chưa export/report chart nâng cao; chưa có matching/audio/image/written Flashcard; chưa tối ưu bộ tham số FSRS; Flashcard Test không tác động lịch FSRS; PB32 Regenerate và restore version vẫn chưa có.
- Tài liệu chuẩn để tiếp tục: `docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md`.

