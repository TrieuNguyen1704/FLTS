<div align="center">
  <img src="flts-logo/svg/flts-logo-horizontal.svg" alt="FLTS Logo" width="320" />

  <h1>FLTS — Flipped Learning Teaching System</h1>

  <p>
    <strong>Nền tảng tạo học liệu dựa trên RAG phục vụ mô hình Lớp học đảo ngược (Flipped Learning)</strong><br />
    Đồ án <strong>C1SE.32</strong> · Capstone Project 1 (<strong>CMU-SE 450</strong>) · Đại học Duy Tân
  </p>

  <p>
    <img src="https://img.shields.io/badge/Vue-3.5-4FC08D?logo=vuedotjs&logoColor=white" alt="Vue 3.5" />
    <img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12" />
    <img src="https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white" alt="PHP 8.4" />
    <img src="https://img.shields.io/badge/FastAPI-0.115-009688?logo=fastapi&logoColor=white" alt="FastAPI 0.115" />
    <img src="https://img.shields.io/badge/Python-3.12-3776AB?logo=python&logoColor=white" alt="Python 3.12" />
    <img src="https://img.shields.io/badge/MySQL-8.4-4479A1?logo=mysql&logoColor=white" alt="MySQL 8.4" />
    <img src="https://img.shields.io/badge/ChromaDB-0.5.23-FF6F00" alt="ChromaDB 0.5.23" />
    <img src="https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white" alt="Docker Compose" />
  </p>
</div>

---

**FLTS** hỗ trợ giảng viên tải lên giáo trình (`PDF`, `DOC`, `DOCX`), tự động trích xuất cấu trúc chương/mục (kết hợp Hybrid OCR cho trang PDF scan), lập chỉ mục phân cấp vào ChromaDB và sử dụng Google Gemini để sinh **Quiz, Flashcard (FSRS), Mindmap và Interactive Slides** có trích dẫn nguồn (*grounded*). Mọi học liệu đều ở trạng thái bản nháp (*Human-in-the-Loop*) cho đến khi giảng viên rà soát và xuất bản cho từng lớp học phần.

> **Tài liệu cốt lõi:** [Hướng dẫn Codebase](docs/CODEBASE_GUIDE_VI.md) · [Bối cảnh dự án](PROJECT_CONTEXT.md) · [Quy trình & Bàn giao](SESSION_HANDOVER.md) · [Triển khai Production](deploy/README.md) · [Phạm vi Admin](docs/ADMIN_CONTROL_CENTER_STATUS.md)

---

## Mục lục

- [Kiến trúc hệ thống](#kiến-trúc-hệ-thống)
- [Tính năng chính](#tính-năng-chính)
- [Công nghệ sử dụng](#công-nghệ-sử-dụng)
- [Khởi chạy nhanh (Quick Start)](#khởi-chạy-nhanh-quick-start)
- [Cấu hình môi trường & RAG](#cấu-hình-môi-trường--rag)
- [Kiểm thử, Đánh giá RAG & CI/CD](#kiểm-thử-đánh-giá-rag--cicd)
- [Cấu trúc thư mục](#cấu-trúc-thư-mục)
- [Quy trình Git & Đóng góp](#quy-trình-git--đóng-góp)
- [Giới hạn hiện tại](#giới-hạn-hiện-tại)
- [Đội ngũ phát triển & Thông tin học phần](#đội-ngũ-phát-triển--thông-tin-học-phần)

---

## Kiến trúc hệ thống

Hệ thống vận hành theo kiến trúc microservices đóng gói bằng Docker Compose gồm **8 container** (môi trường dev dùng `mailpit`, môi trường production thay thế bằng `caddy` làm reverse proxy HTTPS):

```mermaid
flowchart LR
    Client["Trình duyệt (Lecturer / Student / Admin)"] -->|"HTTP :8080 (Dev) / HTTPS :443 (Prod Caddy)"| Web["web (Nginx + Vue 3 SPA)"]
    Web -->|"/api/* proxy"| Api["api (Laravel 12 / PHP 8.4 :8000)"]

    Api -->|"SQL"| MySQL[("mysql (MySQL 8.4 :3306)")]
    Api -->|"SMTP :1025"| Mail["mailpit (Dev :8025)"]
    Api -->|"Dispatch jobs"| QWorker["queue-worker (documents, default)"]
    Api -->|"Dispatch jobs"| GWorker["generation-worker (generation)"]

    QWorker -->|"POST /ingest (Bearer Token)"| AI["ai (FastAPI / Python 3.12 :8001)"]
    GWorker -->|"POST /generate (Bearer Token)"| AI

    AI -->|"Vectors & Staging"| Chroma[("chroma (ChromaDB 0.5.23 :8002)")]
    AI -->|"Cache & OCR"| Cache[("ai_cache (SQLite)")]
    AI -->|"Embed / Vision OCR / Generate"| Gemini["Google Gemini API"]
```

---

## Tính năng chính

### Dành cho Giảng viên (Lecturer)
- **Quản lý khóa học & Lớp học phần (*Class Sections*):** Tạo khóa học, chia nhiều lớp học phần (mặc định `Lớp 1`), cấp mã tham gia (*join code*) riêng cho từng lớp, xem danh sách thành viên và thông tin liên hệ.
- **Quản lý tài liệu & Xử lý hàng loạt:** Upload nhiều file `PDF`, `DOC`, `DOCX` cùng lúc (tối đa `DOCUMENT_MAX_MB=50` MB); hỗ trợ chọn hàng loạt để tải xuống, **xử lý lại (Reprocess)** hoặc xóa kèm tự động cập nhật trạng thái.
- **Sinh học liệu AI có kiểm soát (*Human-in-the-Loop*):** Sinh 4 loại học liệu theo **chủ đề** hoặc **toàn tài liệu / theo chương**:
  - **Quiz:** Câu hỏi trắc nghiệm có giải thích, trích dẫn nguồn và hẹn giờ làm bài.
  - **Flashcard:** Thẻ ghi nhớ gắn lịch ôn tập FSRS.
  - **Mindmap:** Sơ đồ tư duy dựng khung từ mục lục (TOC-driven) với trình xem mở dần theo nhánh.
  - **Interactive Slides:** Bộ slide trình chiếu kèm ghi chú người nói (*speaker notes*), chuẩn hóa chính tả tiếng Việt và chia bố cục thông minh.
- **Biên tập & Xuất bản:** Xem trước, chỉnh sửa (tạo phiên bản mới), sinh lại (*regenerate*), khôi phục phiên bản cũ và xuất bản riêng cho từng lớp học phần.
- **Lịch dạy & Theo dõi tiến độ:** Quản lý buổi học định kỳ trên FullCalendar, đồng bộ/xuất file `.ics`, gắn học liệu cần chuẩn bị trước buổi học; xem bảng phân tích (*Analytics*) kết quả và sự kiện học tập của sinh viên.

### Dành cho Sinh viên (Student)
- **Không gian học tập theo lớp học phần:** Tham gia lớp bằng mã tham gia, chỉ truy cập các học liệu đã được giảng viên xuất bản.
- **Trải nghiệm học liệu tương tác:**
  - Làm **Quiz** có bộ đếm thời gian do backend cưỡng chế và xem kết quả chi tiết.
  - Ôn tập **Flashcard** theo thuật toán lặp lại ngắt quãng **FSRS** và chế độ kiểm tra (*Test Mode*).
  - Khám phá **Mindmap** mở dần theo nhánh và xem **Slides** hỗ trợ công thức toán học **KaTeX**.
- **Hồ sơ, Lịch học & Xếp hạng:** Trang cá nhân (avatar WebP `256×256`, ảnh bìa `1200×300`, liên kết mạng xã hội), lịch học kèm nhắc nhở học liệu cần chuẩn bị trong 7 ngày tới, bản đồ nhiệt hoạt động (*26-week heatmap*), chuỗi ngày học (*streak*) và bảng xếp hạng theo lớp học phần (có tùy chọn ẩn danh).

### Dành cho Quản trị viên (Admin)
- **Admin Control Center:** Quản lý người dùng, phân quyền RBAC (`Lecturer`, `Student`, `Admin`), kiểm tra mức độ ảnh hưởng trước khi khóa/xóa tài khoản.
- **Phê duyệt giảng viên & Xác thực email:** Người dùng tự đăng ký phải xác thực email qua liên kết ký số (hiệu lực 24h); tài khoản Giảng viên tự đăng ký khởi tạo ở trạng thái `pending` và cần Admin duyệt (kèm email thông báo).
- **Audit Log & Bảo mật:** Ghi nhật ký thao tác quản trị, rate limiting API, và xác thực Bearer Token lưu dưới dạng băm SHA-256 (`users.api_token_hash`).

### RAG Engine (`ai-service`)
- **Hybrid OCR cho PDF scan:** Tự động dựng ảnh trang PDF có ít hơn 20 ký tự bằng `pypdfium2` + Gemini Vision (`OCR_ENABLED=1`, `OCR_MAX_PAGES=80`), phát hiện trang trống `[BLANK]` và lưu cache vào `ai_cache`.
- **Hierarchical Chunking:** Dựng cây chương/mục (kiểm tra chất lượng bookmark PDF, Heading DOCX hoặc suy luận heading), cắt đoạn con ~180 từ không vượt ranh giới mục, tóm tắt mục từ dưới lên và lưu checkpoint trên Chroma staging collection (`flts_document_chunks_staging`) trước khi chuyển sang active (`flts_document_chunks`).
- **TopicGuard:** Chặn chủ đề lạc đề dựa trên ngưỡng tương đồng cosine (`TOPIC_MIN_SIMILARITY=0.48`, `TOPIC_HIGH_SIMILARITY=0.60`) kết hợp phán xét của Gemini, trả về lý do từ chối bằng tiếng Việt dễ hiểu.

---

## Công nghệ sử dụng

| Thành phần | Công nghệ & Phiên bản | Vai trò chính |
|---|---|---|
| **Frontend** | Vue `^3.5.0`, Vue Router `^4.5.0`, Vite `^5.4.0`, KaTeX `^0.19.0`, FullCalendar `6.1.20`, `@phosphor-icons/vue 2.2.1` | SPA giao diện người dùng, store `reactive()` tự quản lý, build tĩnh phục vụ bởi `nginx:1.27-alpine` |
| **Backend API & Workers** | Laravel `^12.0`, PHP `8.4-cli`, PHPUnit `^11.0`, Mockery `^1.6` | REST API, Bearer Token SHA-256, RBAC, 2 queue worker (`queue-worker`, `generation-worker`) |
| **AI Service** | FastAPI `0.115.0`, Uvicorn `0.30.6`, Python `3.12-slim`, `google-genai 2.28.0`, `pypdf 5.0.1`, `pypdfium2 4.30.0`, `python-docx 1.1.2`, `antiword`, `fsrs 6.3.2` | Bóc tách tài liệu, Hybrid OCR, Hierarchical Chunking, TopicGuard, sinh học liệu & cache SQLite |
| **LLM & Embedding** | Gemini `gemini-embedding-2` (768 chiều), `gemini-3.5-flash-lite` | Tạo vector embedding, OCR trang scan, tóm tắt mục và sinh học liệu |
| **Database** | MySQL `8.4` | Lưu trữ người dùng, khóa học, lớp học phần, tài liệu, học liệu, tiến độ và audit log |
| **Vector Store** | ChromaDB `0.5.23` (`chromadb/chroma:0.5.23`) | Lưu trữ vector chunk (`flts_document_chunks` và `flts_document_chunks_staging`) |
| **Mail / Reverse Proxy** | Mailpit `v1.22` (Dev) · Caddy `2.8-alpine` (Prod) | Bắt email kiểm thử ở dev; cấp phát HTTPS tự động & reverse proxy ở production |

---

## Khởi chạy nhanh (Quick Start)

### 1. Môi trường phát triển (Local Dev với Docker Compose)

**Yêu cầu:**
- Docker Desktop / Docker Engine hỗ trợ Docker Compose v2.
- Các cổng mặc định `8080`, `8000`, `8001`, `8002`, `8025`, `3306` còn trống (có thể đổi trong `.env`).
- Một `GEMINI_API_KEY` hợp lệ (khuyên dùng Tier 1 trả phí; free tier giới hạn 100 lượt embed/phút dễ gặp lỗi `429` với giáo trình lớn).

**Các bước chạy:**

```powershell
# 1. Tạo file cấu hình từ mẫu
Copy-Item .env.example .env

# 2. Mở .env để điền GEMINI_API_KEY và một AI_SERVICE_TOKEN ngẫu nhiên, đủ dài (không commit .env)

# 3. Build và khởi động toàn bộ 8 service
docker compose up --build -d
docker compose ps
```

Sau khi `mysql`, `api`, `ai`, `chroma`, `mailpit` đạt trạng thái `healthy` và `queue-worker`, `generation-worker`, `web` đang chạy:
- **Ứng dụng Web:** `http://localhost:8080`
- **Backend API:** `http://localhost:8000`
- **AI Service:** `http://localhost:8001`
- **Mailpit UI (xem email xác thực/khôi phục mật khẩu):** `http://localhost:8025`

Container `api` tự động chạy `php artisan migrate --force` và `DatabaseSeeder` khi khởi động ở môi trường dev, tạo sẵn khóa học mẫu `MTH 254` (Toán Rời Rạc) của cô Lan cùng các tài khoản seed:

| Vai trò | Email | Mật khẩu |
|---|---|---|
| **Lecturer** (ThS. Nguyễn Thị Lan) | `lan.nguyen@flts.test` | `DemoPass123!` |
| **Student** (Nguyễn Khánh Linh) | `khanhlinh.mth@flts.test` | `DemoPass123!` |
| **Administrator** | `admin@flts.test` | `DemoPass123!` |

**Dừng hoặc reset dữ liệu:**

```powershell
docker compose down      # Dừng container, giữ nguyên dữ liệu
docker compose down -v   # XÓA toàn bộ volume (MySQL, tài liệu, avatar, ChromaDB, ai_cache)
```

> [!WARNING]
> `docker compose down -v` xóa vĩnh viễn toàn bộ dữ liệu và vector embedding đã xử lý.

### 2. Triển khai Production (VPS với Caddy HTTPS)

Cấu hình production nằm trong [`docker-compose.prod.yml`](docker-compose.prod.yml) (project `flts-prod`) và thư mục [`deploy/`](deploy/README.md):
- Thay `mailpit` bằng `caddy:2.8-alpine` (mở cổng `80`/`443` với `deploy/Caddyfile`), không mở cổng `mysql`, `chroma`, `ai`, `api` ra ngoài.
- Tắt debug (`APP_DEBUG=false`), bỏ qua demo seeder, tinh chỉnh `mem_limit` cho VPS 4 GB RAM và quản lý qua `deploy/prod.sh` (chặn thao tác xóa volume `down -v`).
- Xem hướng dẫn cài đặt server, cấu hình `.env.production`, sao lưu và khôi phục chi tiết tại [deploy/README.md](deploy/README.md).

---

## Cấu hình môi trường & RAG

Các biến quan trọng trong [`.env.example`](.env.example) và [`docker-compose.yml`](docker-compose.yml):

| Nhóm | Biến môi trường | Giá trị mặc định | Mô tả |
|---|---|---|---|
| **Cổng dịch vụ** | `APP_PORT`, `API_PORT`, `AI_PORT`, `CHROMA_PORT`, `MYSQL_PORT`, `MAILPIT_PORT` | `8080`, `8000`, `8001`, `8002`, `3306`, `8025` | Cổng ánh xạ ra máy host |
| **Database** | `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` | `flts`, `flts`, `flts_secret`, `root_secret` | Thông tin kết nối MySQL 8.4 |
| **Upload** | `DOCUMENT_MAX_MB` | `50` | Giới hạn dung lượng upload áp dụng đồng bộ cho Nginx, PHP và Laravel |
| **Mail (Dev)** | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_FROM_ADDRESS` | `smtp`, `mailpit`, `1025`, `noreply@flts.test` | Cấu hình SMTP (thay bằng SMTP thật ở production) |
| **AI & Bảo mật** | `GEMINI_API_KEY`, `AI_SERVICE_TOKEN` | *(trống)* | API key Gemini và token giao tiếp nội bộ giữa Laravel và FastAPI |
| **Model AI** | `GEMINI_EMBEDDING_MODEL`, `GEMINI_GENERATION_MODEL` | `gemini-embedding-2`, `gemini-3.5-flash-lite` | Không đổi model embedding nếu chưa có kế hoạch re-embed toàn bộ Chroma |
| **RAG Pipeline** | `CHUNKING_MODE`, `SECTION_SUMMARY_CONCURRENCY` | `hierarchical`, `4` | Chế độ cắt đoạn (`hierarchical` hoặc `flat`) và số luồng tóm tắt mục song song |
| **Hybrid OCR** | `OCR_ENABLED`, `OCR_MAX_PAGES` | `1`, `80` | Bật/tắt OCR cho trang PDF scan (`0` để tắt) và giới hạn số trang OCR mỗi tài liệu |
| **TopicGuard** | `TOPIC_MIN_SIMILARITY`, `TOPIC_HIGH_SIMILARITY` | `0.48`, `0.60` | Ngưỡng cosine similarity lọc chủ đề lạc đề |
| **Retry & Batch** | `GEMINI_EMBEDDING_BATCH_SIZE`, `GEMINI_EMBEDDING_MAX_RETRIES`, `GEMINI_EMBEDDING_RETRY_BASE_SECONDS`, `GEMINI_EMBEDDING_RETRY_MAX_SECONDS`, `GEMINI_QUERY_MAX_RETRIES` | `40`, `4`, `5`, `60`, `1` | Kích thước batch và chiến lược exponential backoff khi gặp lỗi 429 |
| **ChromaDB** | `CHROMA_COLLECTION`, `CHROMA_STAGING_COLLECTION` | `flts_document_chunks`, `flts_document_chunks_staging` | Collection chính và collection staging phục vụ checkpoint/retry |

> Sau khi thay đổi biến môi trường của `ai`, cần tạo lại container để áp dụng: `docker compose up -d ai`.

---

## Kiểm thử, Đánh giá RAG & CI/CD

### Lệnh kiểm thử cục bộ

```powershell
# Backend (PHPUnit - SQLite)
docker compose exec api php vendor/bin/phpunit

# Backend (PHPUnit - MySQL 8.4)
docker compose exec api php vendor/bin/phpunit -c phpunit.mysql.xml

# AI Service (Pytest - cần ChromaDB 0.5.23 đang chạy)
docker compose exec ai pytest -q

# Frontend (Kiểm tra build sản phẩm với Vite)
cd frontend; npm run build
```

Kết quả kiểm thử được ghi nhận gần nhất trong codebase:
- **Backend PHPUnit:** `204 tests / 1334 assertions` (SQLite, 03/12/2026).
- **AI Service Pytest:** `149 passed` (25/11/2026; pass trên CI ngày 03/12/2026).

### Bộ đánh giá RAG (`ai-service/evaluation/`)
Dự án tích hợp bộ công cụ đánh giá truy xuất, TopicGuard, OCR và chấm điểm học liệu (`retrieval_eval.py`, `grading_eval.py`, `ocr_accuracy.py`, `php artisan evaluation:export-learning-objects`):
- Kết quả chạy đánh giá truy xuất chính thức (04/12/2026, trên **104 câu hỏi đã kiểm chứng**):
  - **Hit@1:** `78.8%` · **Hit@5:** `97.1%` · **Hit@10:** `99.0%` · **MRR@10:** `0.862`
  - **TopicGuard:** Chặn `17/20` câu hỏi lạc đề, `0/104` cảnh báo sai (*false positives*).

### GitHub Actions CI (`.github/workflows/ci.yml`)
Pipeline CI tự động chạy 5 job trên mỗi Pull Request / Push:
1. `backend-quality` — kiểm tra cú pháp `php -l` trên PHP 8.4.
2. `backend` — chạy PHPUnit trên SQLite.
3. `backend-mysql` — chạy PHPUnit trên MySQL 8.4.
4. `frontend` — chạy `npm ci && npm run build` trên Node 22.
5. `ai-service` — chạy `pytest -q` trên Python 3.12 kèm service container `chromadb/chroma:0.5.23` (Gemini API được mock).

---

## Cấu trúc thư mục

```text
FLTS/
├── frontend/              # Vue 3 + Vite SPA, Nginx reverse proxy (/api -> backend)
├── backend/               # Laravel 12 (PHP 8.4), Eloquent, Queue Workers, PHPUnit
├── ai-service/            # FastAPI (Python 3.12), RAG pipeline, Hybrid OCR, Pytest & evaluation/
├── deploy/                # Cấu hình production: Caddyfile, prod.sh, setup-server.sh, backup/restore
├── docs/                  # Tài liệu kỹ thuật: CODEBASE_GUIDE_VI.md, ADMIN_CONTROL_CENTER_STATUS.md, reference/
├── flts-logo/             # Bộ nhận diện thương hiệu & icon FLTS (SVG, PNG, ICO)
├── sample_document/       # Tài liệu nháp và prompt điều phối các phiên làm việc
├── .github/workflows/     # GitHub Actions CI pipeline (ci.yml)
├── docker-compose.yml     # Stack phát triển cục bộ (8 services)
├── docker-compose.prod.yml# Stack triển khai production (Caddy HTTPS)
├── .env.example           # Mẫu biến môi trường cho local dev
├── PROJECT_CONTEXT.md     # Bối cảnh dự án, User Story và nhật ký quyết định kỹ thuật
└── SESSION_HANDOVER.md    # Quy tắc làm việc, ma trận phân vai và nhật ký từng phiên
```

---

## Quy trình Git & Đóng góp

Quy tắc làm việc bắt buộc theo [`SESSION_HANDOVER.md`](SESSION_HANDOVER.md):
1. **Không push hoặc merge trực tiếp vào `main`.**
2. Tạo nhánh mới từ `main` theo quy ước đặt tên:
   - `feat/<tên-tính-năng>` — thêm tính năng mới
   - `fix/<tên-lỗi>` — sửa lỗi
   - `docs/<tên-tài-liệu>` — cập nhật tài liệu
   - `test/<phạm-vi-test>` — bổ sung hoặc sửa kiểm thử
   - `chore/<công-việc>` — cấu hình, dọn dẹp, bảo trì
3. Viết commit theo chuẩn **Conventional Commits** (`feat:`, `fix:`, `docs:`, `test:`, `chore:`, `refactor:`).
4. Push nhánh lên remote và tạo **Pull Request** vào `main` để kiểm tra CI và review trước khi merge.

---

## Giới hạn hiện tại

- **Re-ranking (PB22 / S4):** Hoãn sang giai đoạn Capstone 2.
- **Khoảng trống bộ đánh giá (S3a):** Bộ câu hỏi `vat-ly-thien-van.csv` chưa được đưa vào `evaluation/questions/`; phần `KT-15` cùng 10 câu lạc đề môn Kinh tế chưa kiểm chứng xong; phần chấm điểm thủ công học liệu đầu ra (Part 2) chưa hoàn tất và `topic_guard_set.json` cần cập nhật lại.
- **Hiệu chỉnh TopicGuard:** Ngưỡng `0.48` / `0.60` chưa được hiệu chỉnh lại trên toàn bộ tập dữ liệu phân cấp.
- **Triển khai Production:** Hạ tầng cấu hình đã sẵn sàng nhưng chưa gắn domain/VPS thực tế; cần cấu hình SMTP thật trong `.env.production` để gửi email xác thực.
- **Giới hạn OCR & Trích xuất:** Chưa hỗ trợ OCR ảnh nhúng trong `DOCX` hoặc chữ viết tay; giới hạn tối đa `OCR_MAX_PAGES=80` trang/tài liệu; chưa đo chính thức chỉ số CER/WER trên trang scan thực tế (script `ocr_accuracy.py` đã sẵn sàng). PDF scan không có bookmark có thể rơi vào outline `unstructured`. Một số edge case trích xuất tiêu đề (đánh số danh mục, bảng chân trị bị `pypdf` làm phẳng) hoặc dính chữ hỗn hợp Việt–Anh trên slide vẫn có thể xảy ra.
- **Giới hạn nền tảng:** Chưa hỗ trợ export học liệu ra file ngoài (PDF/Word/Anki), cập nhật trạng thái dùng polling 3.5 giây thay vì WebSocket, mỗi tài khoản chỉ duy trì 1 token đăng nhập tại một thời điểm (đăng nhập mới sẽ thu hồi token cũ) và chưa có bộ unit/E2E test tự động cho Frontend trong CI.

---

## Đội ngũ phát triển & Thông tin học phần

- **Học phần:** Capstone Project 1 (`CMU-SE 450`) · Mã đồ án: **C1SE.32**
- **Đơn vị:** Viện Đào tạo Quốc tế (International School) — **Đại học Duy Tân (DTU)**
- **Giảng viên hướng dẫn:** ThS. Trương Đình Huy (*MSc Huy, Truong Dinh*)

| Thành viên | Vai trò chính |
|---|---|
| **Trương Công Triều Nguyên** | Scrum Master & Lead Fullstack / AI Architect |
| **Trà Văn Minh Khoa** | Backend & Database Engineer |
| **Lê Thế Khánh Hưng** | Frontend Specialist (UI/UX) |
| **Đặng Trung Vương** | AI & Data Engineer / QA Lead |
