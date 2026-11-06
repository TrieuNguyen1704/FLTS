# FLTS — Flipped Learning Teaching System

Repository hiện có các vertical slice đã kiểm chứng cho tài khoản/RBAC, khóa học, tài liệu, xử lý/truy xuất tài liệu, Quiz, Flashcard, Mindmap và Interactive Slides. Quiz hiện có giới hạn thời gian được backend cưỡng chế và báo cáo kết quả cho giảng viên; Flashcard có tiến độ FSRS lưu trên server, chế độ ôn tập, học và kiểm tra. Đây chưa phải toàn bộ MVP; export học liệu và các mục được ghi là chưa triển khai không được xem là hoàn thành.

Xem [hướng dẫn đọc toàn bộ codebase bằng tiếng Việt](docs/CODEBASE_GUIDE_VI.md) để phân biệt code framework/dependency với code Sprint 1, và để lần theo các luồng login, phân quyền, course và upload.

Thiết kế chunk có cấu trúc, retrieval mở rộng ngữ cảnh và chế độ Mindmap tổng hợp toàn tài liệu được mô tả tại [kiến trúc chất lượng RAG cho Learning Object](docs/LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md). Chế độ toàn tài liệu là tác vụ nền nhiều giai đoạn có cache tiếp tục; không nên đánh đồng với Top-K theo chủ đề.

Tài liệu xử lý mới (hoặc được xử lý lại có chủ đích) còn lưu outline chương/mục chuẩn hóa từ PDF bookmark, DOCX Heading style hoặc heading được suy luận. Mindmap dùng outline này làm xương sống và trình xem progressive thay vì co toàn bộ cây vào một màn hình. Migration không tự reprocess tài liệu cũ để tránh thay đổi vector và tiêu thụ quota; Learning Object cũ vẫn giữ nguyên cho tới khi Lecturer tạo version mới.

Trải nghiệm Student hiện có Dashboard tổng hợp, Course Workspace có lọc học liệu và trang tiến độ lấy từ dữ liệu học thật. Phạm vi, API và bằng chứng kiểm thử được ghi tại [docs/STUDENT_PROGRESS_EXPERIENCE_STATUS.md](docs/STUDENT_PROGRESS_EXPERIENCE_STATUS.md).

Trạng thái closeout có bằng chứng thực tế, giới hạn còn lại và điểm bắt đầu Sprint 2: [docs/SPRINT_1_CLOSEOUT_STATUS.md](docs/SPRINT_1_CLOSEOUT_STATUS.md).

## Sprint 2 RAG vertical slice (05/10/2026)

This section records the Sprint 2 slice as of 05/10/2026; later work is described in the sections below. Sprint 2 is still not reported as complete: PB22 Re-ranking has not been implemented (retrieval uses Chroma similarity plus neighbouring-chunk expansion, with no re-ranking step). The Sprint 2 slice added a real Laravel database queue/worker, FastAPI PDF/DOC/DOCX parser, text cleaning/chunking, local ChromaDB, Gemini embedding/generation integration, and Lecturer-only retrieval/evidence APIs. The current runtime uses `gemini-embedding-2` with 768-dimensional vectors and `gemini-3.5-flash-lite`; batching and bounded rate-limit retry are configured for document embedding. See [the execution-plan progress log](docs/SPRINT_2_EXECUTION_PLAN.md).

For the Lecturer's evidence-backed response, the AI receives only the current course's retrieved chunks and returns validated source indexes; the service maps those indexes back to authoritative Chroma vector metadata. If Gemini temporarily rate-limits an interactive query, the UI receives a retryable message rather than waiting through long background-style retries. E-mail addresses found in retrieved source text are redacted from the browser-facing RAG result.

`gemini-3.5-flash-lite` is the currently verified generation model for the active free-tier key. Moving to a higher-quality paid Gemini model is a future configuration decision: benchmark structured-output compatibility, grounded quality, latency, quota and cost before changing `GEMINI_GENERATION_MODEL`. Do not change the embedding model or vector dimension without a planned Chroma re-index.

For the repeatable live-provider verification procedure and the record fields required at Sprint Review, use [the Sprint 2 E2E evidence runbook](docs/SPRINT_2_E2E_EVIDENCE.md).

Document embedding now has a level-1 resumable ingestion reliability layer: each successful batch is checkpointed in a separate Chroma staging collection, retries embed only missing chunks, and incomplete documents never enter retrieval. This is a technical-backlog improvement, not a new Product Backlog/User Story commitment. See [the Vietnamese reliability design and limitations](docs/RAG_INGESTION_RELIABILITY.md).

Embedding retries default to four attempts with bounded exponential backoff (`5s`, `10s`, `20s` when Gemini supplies no longer delay). FastAPI permits only one active request per document, and Laravel checks that lock before creating a manual retry run. These values can be overridden with `GEMINI_EMBEDDING_MAX_RETRIES`, `GEMINI_EMBEDDING_RETRY_BASE_SECONDS`, and `GEMINI_EMBEDDING_RETRY_MAX_SECONDS`; recreate `ai` after changing them.

## Sprint 3 Quiz learning objects (06/10/2026)

The current Sprint 3 branch adds the core Quiz learning-object vertical slice: grounded Quiz generation, strict structured-output validation, Lecturer preview/edit/version/publish, Student published-course workspace, attempts, scoring, immediate grounded feedback and retakes with latest/best scores. See [the verified Sprint 3 implementation status](docs/SPRINT_3_EXECUTION_STATUS.md).

Lecturer flow: open a course with at least one processed document, select **Tạo và quản lý Quiz**, submit the generation request, continue working while the background worker runs, then review/edit and publish the completed draft. Student flow: open **Khóa học của tôi**, choose a course and published Quiz, submit answers, review explanations/citations and retake when needed.

Quiz generation returns `202 Accepted` immediately and is processed by the dedicated `generation-worker`. The UI polls `queued → generating → completed/failed`, offers a safe retry after failure and never exposes internal cURL/provider diagnostics. Document ingestion remains on the separate `queue-worker` queue so a large embedding job cannot sit in front of an interactive Quiz job.

PB25 Flashcards được hoàn thành ngày 16/10/2026 như carry-over từ Sprint 3 sang Sprint 4 Phase 1. Xem [bằng chứng Flashcard vertical slice](docs/SPRINT_4_PHASE1_EVIDENCE.md). PB32 Regenerate đã có code từ 20/10/2026: Lecturer có thể regenerate Quiz/Flashcard/Mindmap/Slides thành version draft mới và restore một version cũ (`LearningObjectController@regenerate`, `@restoreVersion`); xem [trạng thái Priority 3/4](docs/PRIORITY_3_4_EXECUTION_STATUS.md). Từ 17/10/2026, Quiz time limit có đồng hồ đếm ngược, lưu nháp và cưỡng chế hạn nộp tại backend; giảng viên có trang báo cáo kết quả theo sinh viên/lượt làm.

## Sprint 4 Phase 1 — Flashcard (16/10/2026)

Lecturer mở thư viện học liệu của một course có document đã processed, chọn tab **Flashcard**, cấu hình topic/difficulty/số thẻ/`max_pages`, rồi tiếp tục làm việc trong khi `generation-worker` xử lý. Kết quả draft có thể xem trước, chỉnh sửa thành version mới và xuất bản. Student đã enroll chỉ nhìn thấy bộ published; có thể dùng bàn phím để lật/chuyển/đánh giá thẻ, ôn theo lịch FSRS, đánh dấu thẻ, học bằng câu hỏi lựa chọn, làm bài kiểm tra và xem tiến độ được lưu trên server.

Chi tiết triển khai, contract, migration và bằng chứng kiểm thử ngày 17/10/2026: [docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md](docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md).

Admin Control Center cung cấp dashboard vận hành, quản lý tài khoản có kiểm tra ảnh hưởng và audit trail cho thay đổi quyền truy cập. Xem [trạng thái Package B](docs/ADMIN_CONTROL_CENTER_STATUS.md).

Mindmap và Interactive Slides đã có vertical slice thật: Lecturer tạo bất đồng bộ từ tài liệu processed, review/edit/publish; Student đã enrolled xem bản published bằng sơ đồ tương tác hoặc trình chiếu. Xem [bằng chứng Sprint 4 Mindmap/Slides](docs/SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md). Generation phụ thuộc Gemini nên có thể gặp tải cao; dùng trạng thái tác vụ và nút thử lại, không chờ giữ request trình duyệt.

After `Copy-Item .env.example .env`, edit the ignored `.env` and set a newly generated `GEMINI_API_KEY`; the key must never be committed. Also set a different high-entropy `AI_SERVICE_TOKEN` for this local stack. Without either value, containers still start, but internal RAG requests intentionally fail instead of using a predictable default or pretending they succeeded.

## Yêu cầu

- Windows 10/11 với Docker Desktop đang chạy và Docker Compose v2.
- Cổng `8080`, `8000`, `8001`, `8025`, `3306` còn trống (có thể đổi bằng `.env`).

## Chạy demo

```powershell
Copy-Item .env.example .env
docker compose up --build -d
docker compose ps
```

Chờ trạng thái `api`, `ai`, `chroma`, `mysql`, `mailpit` là healthy và `queue-worker`, `generation-worker`, `web` là running, rồi mở `http://localhost:8080`. Mailpit chỉ dùng cho email reset mật khẩu khi chạy local tại `http://localhost:8025`.

Tài khoản seed:

| Vai trò | Email | Mật khẩu |
|---|---|---|
| Lecturer | `lecturer@flts.test` | `DemoPass123!` |
| Student | `student@flts.test` | `DemoPass123!` |
| Administrator | `admin@flts.test` | `DemoPass123!` |

Khóa học `FLIP-101` đã được cấp quyền cho `student@flts.test`.

## Bổ sung Sprint 1 đã kiểm chứng (26/09/2026)

- Người dùng có thể tự đăng ký **Lecturer** hoặc **Student**; Admin được seed hoặc được Admin khác gán role, không thể tự đăng ký role Admin.
- Password recovery tạo token một lần, hết hạn sau một giờ. Với Docker local, email được xem trong Mailpit, không gửi ra Internet.
- Admin có Account Management để tìm danh sách, đổi role/status của tài khoản khác. Suspend thu hồi token đang hoạt động; Admin không thể tự hạ role/tự suspend.
- Lecturer có thể sửa course, tìm kiếm document theo tên và tải xuống document của course mình sở hữu.
- `uploaded_pending_processing` chỉ có nghĩa file đã lưu. Lecturer phải chủ động trigger processing; chỉ run `processed` có bằng chứng extraction/chunk/vector thành công. Nếu Gemini chưa được cấu hình, hệ thống trả lỗi cấu hình thay vì giả là đã xử lý.

## API và kiểm tra nhanh

```powershell
Invoke-RestMethod http://localhost:8000/api/health
Invoke-RestMethod http://localhost:8001/health
docker compose exec api php vendor/bin/phpunit
docker compose exec ai pytest -q
```

Laravel API ở `http://localhost:8000/api`; giao diện Vue ở `http://localhost:8080`. Giao diện proxy `/api` vào Laravel nên không cần cấu hình CORS cho demo local.

## Dừng và reset

```powershell
docker compose down
```

Lệnh trên giữ dữ liệu MySQL và tệp đã tải. Để xóa hoàn toàn dữ liệu demo (không thể khôi phục bằng Docker), dùng:

```powershell
docker compose down -v
```

Sau reset, chạy lại `docker compose up --build -d`; migration và seeder sẽ tạo lại tài khoản/khoá học demo.

## Giới hạn đã biết

- Upload giới hạn 10 MB mặc định (`DOCUMENT_MAX_KB=10240` trong `.env`), chỉ chấp nhận phần mở rộng PDF/DOC/DOCX.
- Trạng thái `uploaded_pending_processing` nghĩa là tệp đã lưu nhưng **chưa** được trích xuất, chunk, embedding hoặc RAG xử lý.
- Sprint 2 dùng Google Gemini (`gemini-embedding-2`, vector 768 chiều; `gemini-3.5-flash-lite`) và ChromaDB local. Một `GEMINI_API_KEY` hợp lệ cùng `AI_SERVICE_TOKEN` riêng chỉ được đặt trong `.env` bị Git ignore. Không commit hoặc chia sẻ lại secret; nếu key từng được gửi qua chat, hãy rotate nó trong Google AI Studio.
- API dùng bearer token có hiệu lực đến đăng xuất hoặc lần đăng nhập mới của cùng tài khoản. Đây là lựa chọn tối thiểu cho demo, không phải cơ chế production.
- Xóa khóa học là thao tác vĩnh viễn, yêu cầu Lecturer sở hữu khóa học nhập đúng mã khóa học. Backend chặn xóa khi còn tác vụ đang chạy và chỉ xóa database/file sau khi dọn vector thành công.

## Cấu trúc

- `frontend/` — Vue 3 + Vite, build thành Nginx static site.
- `backend/` — Laravel 12 API (PHP 8.4): xác thực bearer token/RBAC, course/enrollment, document và processing run, 4 loại học liệu (Quiz, Flashcard, Mindmap, Slides) với version/publish/regenerate/restore, Quiz attempt có hẹn giờ, FSRS cho Flashcard, learning events/analytics, Admin Control Center; queue `queue-worker` (xử lý tài liệu) và `generation-worker` (sinh học liệu); migration/seed/test PHPUnit.
- `ai-service/` — FastAPI internal service (package `app/`): trích xuất PDF/DOCX/DOC, outline, chunking, embedding Gemini và ChromaDB có checkpoint, retrieval RAG mở rộng ngữ cảnh, sinh 4 loại học liệu có grounding/citation, lập lịch FSRS; browser không gọi trực tiếp.
- `docs/DEMO_2026-09-28.md` — kịch bản và bằng chứng demo.
