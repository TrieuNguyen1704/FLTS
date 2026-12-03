# FLTS — Flipped Learning Teaching System

**FLTS: A RAG-Based Learning Content Generation Platform for Flipped Learning** — đồ án C1SE.32, Capstone Project 1 (CMU-SE 450), Đại học Duy Tân.

Giảng viên tải giáo trình (PDF/DOC/DOCX) lên khóa học. Hệ thống trích xuất, dựng cây chương/mục, cắt đoạn và embed vào ChromaDB, rồi dùng Gemini sinh **Quiz, Flashcard, Mindmap và Interactive Slides** có trích dẫn nguồn. Mọi học liệu là bản nháp cho tới khi giảng viên duyệt và xuất bản; sinh viên đã tham gia khóa học chỉ thấy bản đã xuất bản.

> Trạng thái cập nhật ngày **11/11/2026** (sau Midterm). Đây chưa phải toàn bộ MVP: các mục ở phần "Chưa có" bên dưới chưa được triển khai.

## Đọc gì trước

| Tài liệu | Nội dung |
|---|---|
| [docs/CODEBASE_GUIDE_VI.md](docs/CODEBASE_GUIDE_VI.md) | Hướng dẫn đọc codebase: cây thư mục, luồng dữ liệu, database, cấu trúc `ai-service` |
| [SESSION_HANDOVER.md](SESSION_HANDOVER.md) | Quy tắc làm việc (nhánh, PR, commit), hiện trạng kỹ thuật và nhật ký từng phiên |
| [PROJECT_CONTEXT.md](PROJECT_CONTEXT.md) | Bối cảnh dự án, User Story, quyết định kỹ thuật và nhật ký triển khai theo thời gian |
| [docs/ADMIN_CONTROL_CENTER_STATUS.md](docs/ADMIN_CONTROL_CENTER_STATUS.md) | Phạm vi và giới hạn của Admin Control Center |

Các file trạng thái/bằng chứng theo Sprint cũ trong `docs/` (Sprint 1–4, Priority 3/4, RAG reliability, kiến trúc chất lượng RAG...) đã được gỡ khỏi repo ngày 11/11/2026; nội dung vẫn còn trong lịch sử Git và đã được tóm tắt trong `PROJECT_CONTEXT.md` và `SESSION_HANDOVER.md`.

## Tính năng đã có

- **Tài khoản và phân quyền:** đăng ký Lecturer/Student có kích hoạt tài khoản qua email, đăng nhập bằng bearer token tự quản lý (DB chỉ lưu SHA-256), khôi phục mật khẩu qua email, trang "Tài khoản" để tự đổi họ tên, ảnh đại diện, giới thiệu, liên kết mạng xã hội và mật khẩu (đổi mật khẩu thì đăng xuất mọi nơi), trang "Xếp hạng" (chuỗi ngày học, lịch hoạt động, bảng xếp hạng theo lớp học phần), trang cá nhân, "Lịch dạy" / "Lịch học" (buổi học theo lớp học phần, học liệu cần chuẩn bị trước buổi, xuất `.ics`), RBAC Lecturer/Student/Admin.
- **Khóa học và tài liệu:** tạo/sửa/xóa khóa học, sinh viên tham gia bằng mã tham gia, upload PDF/DOC/DOCX (tối đa 50 MB, cấu hình bằng `DOCUMENT_MAX_MB`), xử lý tài liệu chạy nền qua `queue-worker`.
- **Pipeline RAG — hierarchical chunking (đoạn con – mục cha – tóm tắt mục):**
  - Dựng cây chương/mục từ bookmark PDF (có kiểm tra chất lượng, bookmark kém thì chuyển sang suy luận heading), Heading style của DOCX hoặc heading suy luận.
  - Đoạn con khoảng 180 từ không vượt ranh giới mục; mỗi mục có tóm tắt do Gemini viết từ dưới lên, kèm ý chính trích dẫn đoạn con.
  - Embedding `gemini-embedding-2` (768 chiều) lưu trong ChromaDB, có checkpoint staging để retry không embed lại.
  - Truy xuất theo chủ đề trả ngữ cảnh mục cha có giới hạn; chế độ toàn tài liệu dựng dàn ý từ cây tóm tắt mục (map-reduce là đường dự phòng).
  - Cờ `CHUNKING_MODE=hierarchical|flat` giữ pipeline phẳng cũ để so sánh.
- **Chặn chủ đề lạc đề (TopicGuard):** ngưỡng độ tương đồng cosine và Gemini phán xét; chủ đề không có trong tài liệu bị từ chối kèm lý do tiếng Việt.
- **4 loại học liệu:** sinh bằng `gemini-3.5-flash-lite` qua `generation-worker`, xem trước, sửa (tạo version), regenerate, khôi phục version, xuất bản.
  - Quiz có hẹn giờ được backend cưỡng chế và báo cáo kết quả cho giảng viên.
  - Flashcard dùng lịch ôn FSRS, có chế độ học và kiểm tra.
  - Mindmap có trình xem mở dần theo nhánh; Slides có trình chiếu kèm ghi chú người nói.
- **Học tập và đo lường:** không gian học của sinh viên, trang tiến độ, learning events, analytics cho giảng viên.
- **Quản trị:** Admin Control Center, quản lý tài khoản có kiểm tra ảnh hưởng, audit log.

## Chưa có

- Re-ranking (PB22) và bộ đánh giá RAG/dataset có ground truth (PB40–42).
- OCR cho ảnh trong DOCX và chữ viết tay (trang PDF scan đã được đọc bằng OCR, xem mục cấu hình).
- Lớp học phần: C1–C4 và bản sửa lỗi xóa khóa học trên MySQL (PR #52) đã merge.
- Nút "Xử lý lại" cho tài liệu đã `processed` trên giao diện (hiện phải xóa rồi upload lại).
- Export học liệu, thông báo thời gian thực qua WebSocket, đăng nhập nhiều thiết bị cùng lúc.

## Yêu cầu

- Windows 10/11 với Docker Desktop đang chạy và Docker Compose v2.
- Các cổng `8080`, `8000`, `8001`, `8002`, `8025`, `3306` còn trống (có thể đổi trong `.env`).
- Một `GEMINI_API_KEY` hợp lệ. Dự án đang dùng key Tier 1 trả phí; free tier giới hạn 100 lượt embed/phút nên dễ lỗi 429 khi xử lý giáo trình lớn.

## Chạy hệ thống

```powershell
Copy-Item .env.example .env
# Sửa .env: đặt GEMINI_API_KEY và một AI_SERVICE_TOKEN ngẫu nhiên, đủ dài. Không commit .env.
docker compose up --build -d
docker compose ps
```

Chờ `api`, `ai`, `chroma`, `mysql`, `mailpit` ở trạng thái healthy và `queue-worker`, `generation-worker`, `web` ở trạng thái running, rồi mở `http://localhost:8080`. Thiếu `GEMINI_API_KEY` hoặc `AI_SERVICE_TOKEN` thì container vẫn chạy, nhưng mọi yêu cầu RAG sẽ báo lỗi cấu hình thay vì giả là đã xử lý.

Container `api` tự chạy `php artisan migrate --force` mỗi lần khởi động. Trước khi rebuild với migration mới, sao lưu MySQL (`mysqldump`) và chạy thử migration trên bản sao.

Tài khoản seed:

| Vai trò | Email | Mật khẩu |
|---|---|---|
| Lecturer | `lecturer@flts.test` | `DemoPass123!` |
| Student | `student@flts.test` | `DemoPass123!` |
| Administrator | `admin@flts.test` | `DemoPass123!` |

Seeder tạo khóa học demo `FLIP-101` và cấp quyền cho `student@flts.test`.

## Kiểm thử

```powershell
docker compose exec api php vendor/bin/phpunit
docker compose exec ai pytest -q
cd frontend; npm run build
```

Kết quả gần nhất (chạy thật ngày 18/11/2026): PHPUnit **199 tests / 1292 assertions**, Pytest **144 passed**, `npm run build` thành công. Pytest cần ChromaDB thật cho một test tích hợp, nên chạy trong mạng của stack. CI trên GitHub chạy `php -l`, PHPUnit (SQLite và MySQL 8.4), `npm run build` và pytest (job `ai-service` dựng ChromaDB làm service container, mọi lời gọi Gemini đều được mock).

## Cấu hình RAG đáng chú ý (container `ai`)

| Biến | Mặc định | Ý nghĩa |
|---|---|---|
| `GEMINI_EMBEDDING_MODEL` / `GEMINI_GENERATION_MODEL` | `gemini-embedding-2` / `gemini-3.5-flash-lite` | Không đổi model embedding khi chưa có kế hoạch embed lại toàn bộ Chroma |
| `CHUNKING_MODE` | `hierarchical` | `flat` = pipeline chunk phẳng khoảng 420 từ trước H1 |
| `SECTION_SUMMARY_CONCURRENCY` | `4` | Số luồng tóm tắt mục song song khi xử lý tài liệu |
| `OCR_ENABLED` / `OCR_MAX_PAGES` | `1` / `80` | Trang PDF không có lớp chữ được dựng thành ảnh và đưa cho model sinh đọc (OCR). `0` để tắt; số trang OCR tối đa mỗi tài liệu để không vượt thời gian chờ xử lý |
| `TOPIC_MIN_SIMILARITY` / `TOPIC_HIGH_SIMILARITY` | `0.48` / `0.60` | Ngưỡng TopicGuard; sẽ hiệu chỉnh lại trên dữ liệu phân cấp |
| `GEMINI_EMBEDDING_MAX_RETRIES`, `GEMINI_EMBEDDING_RETRY_BASE_SECONDS`, `GEMINI_EMBEDDING_RETRY_MAX_SECONDS` | `4`, `5`, `60` | Retry có backoff khi Gemini trả 429 |

Đổi biến môi trường thì phải tạo lại container `ai` (`docker compose up -d ai`).

## Dừng và reset

```powershell
docker compose down      # dừng, giữ dữ liệu
docker compose down -v   # XÓA toàn bộ MySQL, file tài liệu, vector Chroma và ai_cache
```

`down -v` không khôi phục được. Embed lại giáo trình tốn quota Gemini, nên chỉ dùng khi thật sự cần reset.

## Giới hạn đã biết

- Upload giới hạn 50 MB mặc định (`DOCUMENT_MAX_MB=50`, một biến cho cả PHP, Laravel và Nginx), chỉ nhận PDF/DOC/DOCX. Trang PDF scan hoặc ảnh được đọc bằng OCR (Gemini đọc ảnh trang), không hiện cảnh báo; trang OCR không đọc được vẫn báo là "trang không có chữ".
- `uploaded_pending_processing` nghĩa là file đã lưu nhưng **chưa** được trích xuất/embed; giảng viên phải bấm xử lý.
- Cây mục suy luận từ heading là best-effort. Ví dụ, giáo trình Kinh Tế Vi Mô vẫn có tiểu mục không được nhận diện, và "BÀI 7" bị xếp dưới chương 6.
- Mỗi tài khoản chỉ có một token đăng nhập; đăng nhập mới thay token cũ.
- Xóa khóa học là vĩnh viễn và phải nhập đúng mã khóa học; backend chặn xóa khi còn tác vụ đang chạy.

## Cấu trúc

- `frontend/` — Vue 3 + Vite, build thành site tĩnh phục vụ bằng Nginx; proxy `/api` sang Laravel.
- `backend/` — Laravel 12 (PHP 8.4): xác thực, RBAC, khóa học, tài liệu, học liệu và version, Quiz attempt, FSRS, analytics, Admin; hai worker `queue-worker` (xử lý tài liệu) và `generation-worker` (sinh học liệu).
- `ai-service/` — FastAPI nội bộ (`rag_pipeline.py` + package `app/`): trích xuất, cây mục, hierarchical chunking, tóm tắt mục, embedding, truy xuất, TopicGuard, sinh học liệu có grounding; trình duyệt không gọi trực tiếp.
- `docs/` — hướng dẫn codebase, trạng thái Admin, tài liệu tham chiếu (`docs/reference/`).
- `sample_document/` — bản nháp tài liệu và prompt session chờ duyệt.
