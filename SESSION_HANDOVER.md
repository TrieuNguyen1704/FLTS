# FLTS — Project State & AI Agent Handover Master Document

> **LƯU Ý DÀNH CHO CÁC AGENT AI (Antigravity, Codex, Claude, ChatGPT...):**
> 1. Đọc kỹ tài liệu này trước khi thực hiện bất kỳ yêu cầu nào từ User.
> 2. **Chế độ làm việc hiện tại (từ 11/2026, sau Midterm):** thực hiện lần lượt các session cải thiện theo `sample_document/SESSION_PROMPTS_S1-S8.md`. Chỉ sửa mã nguồn, database hay cấu hình trong đúng phạm vi prompt của session đang làm; mọi thao tác xóa/reset dữ liệu thật phải sao lưu trước và được anh Triều Nguyên xác nhận.
> 3. **Quy trình xuất bản tài liệu:** Mọi tài liệu soạn thảo mới bắt buộc lưu trữ bản thảo (draft) tại thư mục `sample_document/`. Chỉ sau khi User (anh Trương Công Triều Nguyên) kiểm tra và xác nhận đồng ý chính thức, tài liệu mới được đưa vào thư mục `docs/`.
> 4. **QUY TẮC NHÁNH VÀ PULL REQUEST (BẮT BUỘC):** Tuyệt đối **KHÔNG ĐƯỢC** tự ý push thẳng vào nhánh `main` và **KHÔNG ĐƯỢC** tự ý merge. Mọi công việc/thay đổi bắt buộc phải tạo một nhánh mới (ví dụ: `docs/<tên-nhiệm-vụ>`, `feat/<tên-tính-năng>`), commit rõ ràng theo Conventional Commits, và chỉ push nhánh đó lên GitHub (`git push -u origin <tên-nhánh>`). Sau đó thông báo để User (anh Triều Nguyên) tự tay tạo Pull Request, review và merge trên GitHub.
> 5. **Cập nhật sau mỗi phiên làm việc:** Bất kỳ Agent AI nào kết thúc một phiên làm việc đều phải cập nhật lại mục **"Nhật ký phiên làm việc"** và **"Trạng thái tài liệu"** trong file này trước khi bàn giao.

---

## 1. Định danh Dự án (Project Identity)
* **Đề tài:** **FLTS: A RAG-Based Learning Content Generation Platform for Flipped Learning** *(Hệ thống tạo học liệu hỗ trợ mô hình Lớp học đảo ngược dựa trên RAG)*.
* **Mã lớp / Đồ án:** **C1SE.32** — Capstone Project 1, học phần **CMU-SE 450**, Viện Đào tạo Quốc tế (International School), **Đại học Duy Tân (DTU)**.
* **Thời gian thực hiện:** 03/09/2026 – 05/12/2026.
* **Giai đoạn hiện tại:** Sau Midterm Evaluation; đang làm các session cải thiện. Đã merge: S1, H1, S2, S5, Epic Lớp học phần C1–C4, nhận diện thương hiệu, UX1, S7+8a, UX2, S8b (OCR, PR #59, #61), bộ slide và thao tác hàng loạt trên tài liệu (PR #62, #63; Phiên 24). Chọn chương cho chế độ toàn tài liệu đã merge (PR #65; Phiên 25, sáng 17/11). Tiếp theo: UX3 (viết lại 16 thông báo nặng kỹ thuật), rồi S3a, S3b, S4, S6. Bảng công việc: `sample_document/SESSION_PROMPTS_S1-S8.md`.
* **Giảng viên hướng dẫn (Mentor):** ThS. Trương Đình Huy (*MSc Huy, Truong Dinh*).

---

## 2. Ma trận Phân vai Đội ngũ 4 thành viên (Team Role Matrix)

Kịch bản phân vai chuẩn hóa thể hiện sự phối hợp nhịp nhàng, có tính chuyên môn hóa và kiểm thử chéo giữa 4 kỹ sư:

```
                      ┌───────────────────────────────────────────────┐
                      │          Trương Công Triều Nguyên             │
                      │   Scrum Master & Lead Fullstack/AI Architect  │
                      └───────┬───────────────────────────────┬───────┘
                              │ Phối hợp Core BE              │ Phối hợp RAG/AI
                              ▼                               ▼
       ┌──────────────────────────────┐       ┌──────────────────────────────┐
       │      Trà Văn Minh Khoa       │       │       Đặng Trung Vương       │
       │    Backend & DB Engineer     │       │   AI & Data Engineer / QA    │
       └──────────────────────────────┘       └──────────────────────────────┘
                              │                               │
                              │ API Contracts                 │ Test Specs & Outline
                              └───────────────┬───────────────┘
                                              ▼
                              ┌──────────────────────────────┐
                              │      Lê Thế Khánh Hưng       │
                              │ Frontend Specialist (UI/UX)  │
                              └──────────────────────────────┘
```

| Thành viên | Vai trò Scrum | Phân công chuyên môn chính | Trách nhiệm trên Jira / Codebase |
| :--- | :--- | :--- | :--- |
| **Trương Công Triều Nguyên** | **Scrum Master & Lead Architect** | - Điều phối Scrum, quản lý Jira, kiến trúc hệ thống Docker.<br>- **Core Backend (cùng Minh Khoa):** API Contracts, Middleware Auth (`AuthenticateToken`), RBAC (`EnsureRole`), Queue Worker orchestration.<br>- **Core AI (cùng Trung Vương):** Kiến trúc RAG, tích hợp Gemini API, Map-Reduce Hierarchical Synthesis, SQLite cache, Quality Gate. | Commit chính tại Docker Compose, FastAPI RAG Service, Core Laravel Middleware, Generation Workers. Gán sub-task `[BE]`, `[AI]`. |
| **Trà Văn Minh Khoa** | **Backend & Database Engineer** | - **Cơ sở dữ liệu:** Thiết kế Schema MySQL, Migrations, Eloquent Models, Relationships, Indexing.<br>- **Backend Services:** Course/Document CRUD, mã Join Code 6 ký tự, background task processing.<br>- **Admin & Analytics:** Admin Control Center, User Suspension, Impact Analysis, Audit Logs, Learning Analytics Controllers. | Commit chính tại `backend/app/Http/Controllers/`, `backend/app/Models/`, `backend/database/migrations/`. Gán sub-task `[BE]`. |
| **Lê Thế Khánh Hưng** | **Frontend Specialist (UI/UX)** | - **SPA Vue 3 + Vite:** Định tuyến Vue Router, Navigation Guards, store `reactive()` tự viết, không dùng Pinia (`auth`, `backgroundTasks`, `taskTransitions`, `toast`).<br>- **UI/UX Design:** CSS đồng nhất (`assets/main.css`), Components tái sử dụng, tích hợp KaTeX (`MathText.vue`).<br>- **Màn hình học liệu:** Quiz Editor & Player (Timer), Flashcard Player (FSRS), Mindmap Progressive Viewer, Slide Player. | Commit chính tại `frontend/src/views/`, `frontend/src/components/`, `frontend/src/stores/`. Gán sub-task `[FE]`. |
| **Đặng Trung Vương** | **AI & Data Engineer, QA/QC Lead** | - **Tiền xử lý dữ liệu:** Bóc tách PDF (pypdf), DOCX (python-docx) và DOC (antiword), trích xuất Canonical Outline, PII Redaction.<br>- **Vector Store:** ChromaDB Staging/Active Collections, Semantic Chunking, Neighbouring expansion.<br>- **Thuật toán sư phạm:** Triển khai thuật toán FSRS Spaced Repetition.<br>- **QA/QC:** Viết và bảo trì bộ test PHPUnit (backend) và Pytest (ai-service), số lượng xem mục 4; lập báo cáo E2E evidence. | Commit chính tại `ai-service/rag_pipeline.py`, Chroma helpers, `FsrsService.php`, test suites (`tests/`). Gán sub-task `[AI]`, `[QA]`. |

---

## 3. Hệ thống Quản trị Dự án Jira Thực tế

* **Project Name:** Flipped Learning Teaching System
* **Project Key:** `FLTS`
* **Scrum Board:** `FLTS Board`
* **Quy chuẩn Định mức (Estimation & Capacity):**
  * Dãy Fibonacci Story Points: `1, 2, 3, 5, 8, 13`.
  * Tỷ lệ quy đổi: `1 SP ≈ 3 - 4 giờ công kỹ thuật`.
  * Định mức Sprint: 4 thành viên $\times$ 16 giờ/tuần = 64 giờ/tuần $\Rightarrow$ **128 giờ / Sprint 2 tuần** $\approx$ **32 – 36 Story Points / Sprint**.
* **Workflow chuẩn trên Jira:**
  ```
  [ Backlog ] ──► [ Selected for Development ] ──► [ In Progress ] ──► [ Code Review / PR ] ──► [ Testing / QA ] ──► [ Done ]
  ```
* **Danh mục 7 Epics chuẩn của dự án:**
  1. `FLTS-EP01`: Core Infrastructure, Authentication & Course Management *(Triều Nguyên + Minh Khoa + Khánh Hưng)*
  2. `FLTS-EP02`: Teaching Document Ingestion, Resumable Chunking & Vectorization *(Trung Vương + Triều Nguyên + Minh Khoa)*
  3. `FLTS-EP03`: Grounded Quiz Generation & Timed Attempt System *(Triều Nguyên + Minh Khoa + Khánh Hưng + Trung Vương)*
  4. `FLTS-EP04`: FSRS Flashcard Generation & Spaced Repetition Learning *(Trung Vương + Minh Khoa + Khánh Hưng)*
  5. `FLTS-EP05`: Hierarchical Mindmap & Interactive Slide Generation *(Triều Nguyên + Trung Vương + Khánh Hưng)*
  6. `FLTS-EP06`: Student Learning Workspace & Lecturer Analytics Drill-down *(Minh Khoa + Khánh Hưng + Trung Vương)*
  7. `FLTS-EP07`: Admin Control Center, Audit Trail & System Reliability *(Minh Khoa + Triều Nguyên + Khánh Hưng)*
* **Quy ước Sub-task Jira:** Gán đúng tiền tố `[BE]`, `[AI]`, `[FE]`, `[QA]` và đúng thành viên phụ trách.

---

## 4. Hiện trạng Kỹ thuật Codebase (Technical Snapshot)

* **Kiến trúc:** 8 Docker Containers chạy đồng thời:
  1. `mysql` (MySQL 8.4, port 3306)
  2. `api` (Laravel 12, PHP 8.4, port 8000; xác thực bằng bearer token tự quản lý, DB chỉ lưu SHA-256 trong `users.api_token_hash`, không dùng Sanctum/JWT)
  3. `ai` (FastAPI, Python 3.12, port 8001)
  4. `queue-worker` (Laravel database worker xử lý tài liệu, timeout 1260s)
  5. `generation-worker` (Laravel database worker xử lý sinh học liệu, timeout 1800s)
  6. `chroma` (ChromaDB v0.5.23, port 8002/8000)
  7. `mailpit` (Mailpit SMTP, port 8025/1025)
  8. `web` (Vue 3 + Vite, Nginx reverse proxy, port 8080)
* **Production (PR #73):** `docker-compose.prod.yml` (project `flts-prod`) bỏ `mailpit`, thêm `caddy` làm cổng vào HTTPS, không mở cổng database ra ngoài; hướng dẫn trong `deploy/README.md`.
* **Tính năng thực tế đã vận hành:**
  * Ingestion tin cậy: checkpoint qua Chroma staging collection, exponential backoff chống 429 rate limit.
  * **Hierarchical chunking (đoạn con – mục cha – tóm tắt mục)** từ H1 (`CHUNKING_MODE=hierarchical`, mặc định):
    * kiểm tra chất lượng bookmark PDF;
    * đoạn con khoảng 180 từ không vượt ranh giới mục;
    * tóm tắt mục bằng Gemini (cache trong `ai_cache`).
  * Sinh học liệu 2 chế độ:
    * Theo chủ đề: tìm trên đoạn con và tóm tắt, trả ngữ cảnh mục cha có giới hạn.
    * Toàn tài liệu: dàn ý dựng từ cây tóm tắt mục; map-reduce là đường dự phòng.
  * TopicGuard (S1): ngưỡng cosine + Gemini phán xét, chặn chủ đề không có trong tài liệu.
  * 4 loại học liệu hoàn chỉnh: Quiz (hẹn giờ cưỡng chế backend), Flashcard (thuật toán FSRS, Test Mode trắc nghiệm), Mindmap (Progressive Viewer), Slides (Interactive Slide Player kèm Speaker notes).
  * Quản trị & Đo lường: Admin Control Center, Audit Log, Student Learning Workspace & Lecturer Analytics Drill-down, KaTeX math normalization.
* **Bảo mật đầu vào (S2, PR #45):** rate limit cho đăng nhập, đăng ký, đặt lại mật khẩu, tạo học liệu và source-preview; giới hạn metadata learning event; kiểm tra `q`; mật khẩu mới cần chữ và số; topic gửi Gemini nằm trong khối dữ liệu có phân cách.
* **Độ bao phủ kiểm thử** (chạy thật ngày 13–15/11/2026, xem Phiên 22–24):
  * Backend API: **200 tests, 1297 assertions PHPUnit** (25/11/2026, Phiên 32), OK (22 file feature test; Phiên 20 đã chạy cả MySQL 8.4).
  * AI Service: **149 test Pytest** pass (25/11/2026, Phiên 32).
  * CI GitHub (sau S5): `php -l`, PHPUnit, `npm run build` và pytest với ChromaDB service container.
  * Frontend: `npm run build` thành công.
* **Dữ liệu hiện tại:** ngày 11/11/2026 đã xóa toàn bộ học liệu và 3 giáo trình cũ để build lại theo kiến trúc phân cấp (Phiên 10). Tài khoản, khóa học, enrollment giữ nguyên. Anh Triều Nguyên upload lại giáo trình và xử lý trên giao diện.
* **Gemini API:** Tier 1 trả phí từ 10/11/2026 (project FLTS-Project, credit trả trước trong AI Studio), không còn giới hạn free tier 100 lượt embed/phút.
  * Chạy lại: `docker compose exec api php vendor/bin/phpunit` và `docker compose exec ai pytest -q`.

---

## 5. Quy trình Biên soạn Tài liệu Midterm (Documentation Protocol)

1. **Thư mục mẫu chuẩn:** `sample_document/TemplateDocument.docx` chứa 13 mẫu tài liệu chuẩn của DTU Capstone CMU (KaizenStream reference).
2. **Nguyên tắc tạo tài liệu mới:**
   * Mọi tài liệu phục vụ buổi Midterm (Project Plan, Requirements, User Story, Product Backlog, Architecture Design, Database Design, Test Plan/Test Cases, Meeting Minutes...) phải được soạn thảo và lưu bản thảo tại:
     `sample_document/<Tên_Tai_Lieu>.docx` (hoặc `.md`).
   * Tuân thủ cấu trúc chuẩn: Cover Page, Project Information, Document Approvals, Revision History, Table of Contents, Bảng biểu và Đánh số thứ tự.
3. **Phê duyệt & Xuất bản:**
   * Chỉ khi anh Triều Nguyên kiểm tra, xác nhận đồng ý ("Approved"), tài liệu mới được sao chép/di chuyển vào thư mục `docs/`.
4. **Quy chuẩn Git, Branching & Pull Request (Bắt buộc):**
   * **Chiến lược nhánh:** Tuyệt đối không làm việc hay push trực tiếp trên `main`.
     * Tạo nhánh mới cho từng công việc: `git checkout -b <loại-nhánh>/<mô-tả-ngắn>`
     * Ví dụ: `docs/product-backlog-v1`, `docs/architecture-design`, `feat/quiz-timer`...
   * **Commit Convention:**
     * `docs: <mô tả>`: Khi tạo hoặc cập nhật tài liệu.
     * `feat: <mô tả>`: Khi thêm tính năng mới.
     * `fix: <mô tả>`: Khi sửa lỗi.
     * `refactor: <mô tả>`: Khi tái cấu trúc code/tài liệu.
     * `chore: <mô tả>`: Khi cấu hình hoặc việc phụ trợ.
   * **Quy tắc Push & Merge:**
     * Chỉ push nhánh làm việc lên remote: `git push -u origin <tên-nhánh>`
     * Tuyệt đối không tự ý merge vào `main`.
     * Báo cho anh Trương Công Triều Nguyên để anh tự tạo Pull Request và merge trên GitHub sau khi nghiệm thu.

---

## 6. Nhật ký Phiên làm việc (Session Logs)

### Phiên 01–21 (03/11–13/11/2026): bản tóm tắt
Nhật ký đầy đủ của 21 phiên này đã được rút gọn ngày 15/11/2026. Cần chi tiết: `git show 19764e9:SESSION_HANDOVER.md`. Kiến thức của từng PR nằm ở `TUTOR_SYNC.md` §4.

| Phiên | Ngày | Việc | PR |
|---|---|---|---|
| 01 | 03/11 | Rà soát dự án, ma trận phân vai 4 người, thiết kế Jira, tạo file này | – |
| 02 | 04/11 | Tách `ai-service/main.py` thành package `app/`, không đổi hành vi | #30 |
| 03 | 05/11 | Bản nháp import Jira (PB01–PB61), Sprint 3–4 xlsx, cân tải thành viên | – |
| 04 | 06/11 | Sửa tài liệu lệch với source (Laravel 12, PHP 8.4, pypdf) | – |
| 05 | 06/11 | Sửa tác vụ nền (`queued` tính là đang chạy), depth Mindmap tối đa 5 | – |
| 06 | 06–07/11 | Làm lại UI/UX frontend; `createRequestId()` thay `crypto.randomUUID()` | – |
| 07 | 09/11 | S1: chặn chủ đề lạc đề (TopicGuard) | #38 |
| 08 | 10/11 | Gemini chuyển gói trả phí Tier 1; sửa tràn tiêu đề mục và nhận nhầm heading | #36, #37 |
| 09 | 10–11/11 | H1: hierarchical chunking (gộp K1 kiểm tra bookmark) | #40 |
| 10 | 11/11 | Sửa lỗi outline còn lại của H1; xóa học liệu và 3 giáo trình cũ | #41 |
| 11 | 11/11 | Rebuild sau PR #41, đồng bộ tài liệu Markdown | #42–#44 |
| 12 | 11/11 | S2: rate limit và bảo mật nhập liệu | #45 |
| 13 | 11/11 | S5: dọn nợ kỹ thuật, CI thêm pytest | #46 |
| 14 | 11/11 | C1: lớp học phần, dữ liệu và API | #47 |
| 15 | 11/11 | C2: học liệu, phân quyền và analytics theo lớp | #48 |
| 16 | 11/11 | C3: giao diện lớp học phần | #49 |
| 17 | 11/11 | Sửa `AppModal`; C4: kiểm thử cách ly và E2E | #50, #51 |
| 18 | 11/11 | Sửa xóa khóa học trên MySQL; PHPUnit chạy được trên MySQL 8.4 | #52 |
| 19 | 13/11 | Nhận diện thương hiệu FLTS | #53 |
| 20 | 13/11 | UX1: hết phiên đăng nhập, chặn rời trang, hộp thoại, thông báo tiếng Việt | #54 |
| 21 | 13/11 | S7+8a: giới hạn upload 50 MB, cảnh báo trang không có chữ | #54 |

Cách chạy PHPUnit không đụng dữ liệu thật (từ Phiên 09): container tạm từ image `flts-api` với `--network none`, chép `backend/` hiện tại vào, chạy `php vendor/bin/phpunit`.

### Phiên làm việc 22 — Ngày 13/11/2026 (UX2: trang tài khoản, nút "Xử lý lại", breadcrumb, timeout xử lý tài liệu)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/ux2-account-reprocess-breadcrumbs` (tạo từ `main` sau PR #55).
* **Commit đứng tên:** Khánh Hưng (giao diện), Trung Vương (backend, test, tài liệu).
* **Trước đó trong ngày:**
  * PR #55 sửa `MathText.vue`: chữ hoa tiếng Việt È, Ì, Í bị đổi thành ký hiệu toán ("HÌNH" hiện "H ⊂ NH").
  * Giáo trình Triết học (243 trang, 62 mục, 977 chunk) bị ngắt ở lần xử lý đầu vì vượt 600 giây; bấm thử lại thì xong trong 19 giây nhờ cache tóm tắt mục.
* **Trang tài khoản (`/account`):**
  * `PATCH /api/auth/me` đổi họ tên (chỉ nhận `name`).
  * `PUT /api/auth/password` cần mật khẩu hiện tại; mật khẩu mới theo quy tắc đăng ký và phải khác mật khẩu cũ. Giới hạn 5 lần/phút mỗi tài khoản (`auth-password-change`).
  * Đổi xong thì xóa `api_token_hash`, tức **đăng xuất mọi nơi**, kể cả thiết bị đang dùng (anh Triều Nguyên chốt). Giao diện đưa về trang đăng nhập.
  * Vào trang từ tên người dùng ở thanh trên cùng. Không đổi email ở đây (cần xác minh email mới).
* **Nút "Xử lý lại":**
  * Tài liệu đã xử lý hiện nút "Xử lý lại" (trước ghi "Xử lý tài liệu"); hộp thoại mặc định chọn xử lý toàn bộ và giải thích hậu quả.
  * Backend đã cho phép từ trước, không đổi API.
  * Đã xác minh **học liệu cũ không hỏng** sau khi xử lý lại: trích dẫn lưu sẵn tên tài liệu và số trang; `vector_id` chỉ dùng làm khóa hiển thị.
* **Breadcrumb:** component `AppBreadcrumb.vue` ("Khóa học › <tên khóa> › Học liệu › <tiêu đề>") thay nút "Quay lại …" ở 13 trang của giảng viên và sinh viên. Tên khóa lấy qua `GET /courses/{id}`, mỗi khóa một lần cho mỗi lần tải trang.
* **Timeout xử lý tài liệu:** HTTP client 600 → 1200 giây; job và queue-worker 600 → 1260 giây.
* **Kết quả test thật:**
  * PHPUnit **190 tests / 1161 assertions OK** (thêm `AccountSettingsApiTest.php`, 3 test).
  * `npm run build` thành công.
* **Kiểm tra trên stack** (sau `docker compose up -d --build api queue-worker generation-worker web`):
  * queue-worker chạy `--timeout=1260`.
  * Tài khoản tạm qua `http://localhost:8080/api`: đổi tên "Nguyễn Văn Bình" → 200, lưu đúng UTF-8; sai mật khẩu hiện tại → 422 "Mật khẩu hiện tại không đúng."; đổi mật khẩu → 200, token cũ → 401, đăng nhập mật khẩu mới → 200. Đã xóa các tài khoản tạm.
* **Chưa kiểm bằng trình duyệt:** giao diện trang tài khoản, breadcrumb và hộp thoại "Xử lý lại" cần anh xem tay.
* **Sửa thêm trong cùng nhánh:**
  * `DB_QUEUE_RETRY_AFTER` mặc định 240 → 1860 giây, cao hơn timeout dài nhất của worker (generation 1800 giây), để job chậm không bị giao cho worker thứ hai.
  * Breadcrumb nhận tên khóa từ trang chi tiết khóa học nên đổi tên là hiện ngay.
  * Trang tài khoản bỏ dòng ghi chú về email; trang đăng nhập đổi lời giới thiệu sang giọng thân thiện, bớt thuật ngữ.
* **Ngoài phạm vi (ghi chú, chưa làm):** bookmark rác trong giáo trình Triết học.

### Phiên làm việc 23 — Ngày 14/11/2026 (S8b: OCR cho trang PDF không có lớp chữ)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/hybrid-ocr` (tạo từ `main` sau PR #58). Commit đứng tên Triều Nguyên.
* **Thứ tự:** anh Triều Nguyên yêu cầu làm 8b trước S3. Phần CER/WER vì vậy là script độc lập, sẽ gộp vào bộ đánh giá khi làm S3a.
* **Phạm vi đã duyệt:** phương án A (Gemini đọc ảnh trang). Mã PB Jira: chưa có, anh Triều Nguyên bổ sung sau.
* **Thử trước khi làm** (5 trang thật của 3 giáo trình, dựng thành ảnh rồi cho `gemini-3.5-flash-lite` đọc): 2,8–7,0 giây mỗi trang; mỗi trang 1.164 token vào, 359–991 token ra. So với lớp chữ gốc, CER 4,7–9,3% ở trang văn xuôi và 28% ở một trang toán có bảng; phần lệch chủ yếu do lớp chữ pypdf tách sai từ ("th ức") và vỡ công thức, còn Gemini viết công thức bằng LaTeX. Có sót vài từ lẻ (ví dụ mất chữ "này", "rằng" thành "ràng").
* **Cách làm:**
  * `rag_pipeline._extract_pdf` nhận một hàm OCR tùy chọn. Trang có ít hơn `OCR_MIN_CHARS` (20) ký tự mới được gửi đi; trang có chữ vẫn đọc bằng pypdf. Chữ OCR chỉ thay khi dài hơn chữ pypdf đọc được. Marker `[Page n]` giữ nguyên nên chunking, trích dẫn và mục lục không đổi.
  * `ai-service/app/services/ocr.py`: dựng trang bằng pypdfium2 (không dùng PyMuPDF), ảnh JPEG tỉ lệ 2; gọi Gemini song song 4 luồng; cache trong `ai_cache` (bảng `generation_cache`) theo hash ảnh, model và phiên bản prompt. Ảnh giống hệt nhau chỉ đọc một lần.
  * Trang trống: model trả `[BLANK]`. Trang đó được đếm vào `blank_pages` và **không** báo "không có chữ" nữa (sửa sau khi anh Triều Nguyên thử bài giảng Software Process & Quality: trang 16 là slide trống nhưng vẫn bị báo 1/23 trang không có chữ). Cảnh báo chỉ còn cho trang OCR chưa đọc được. Câu trả lời rỗng (Gemini đôi khi dừng với `finish_reason` RECITATION) thì hỏi lại tối đa 3 lần và **không cache**, để lần xử lý sau thử lại.
  * Lỗi 429 và 503 của Gemini thành `GEMINI_RATE_LIMITED` / `GEMINI_UNAVAILABLE` như các bước khác; trang đã đọc nằm trong cache nên bấm thử lại là chạy tiếp.
  * Metadata thêm `ocr_pages`, `ocr_page_numbers`, `ocr_engine`. `text_pages` giờ chỉ đếm trang có lớp chữ.
  * Biến môi trường: `OCR_ENABLED` (mặc định 1), `OCR_MAX_PAGES` (80; trang vượt mức vẫn là trang bị bỏ qua), `OCR_MIN_CHARS`, `OCR_CONCURRENCY`, `OCR_RENDER_SCALE`.
  * API `extraction_summary` thêm `ocr_pages`. Giao diện ban đầu hiện "N trang được đọc bằng OCR, cần duyệt kỹ trước khi publish"; sau khi xem thực tế (chữ bị cắt, người dùng không hiểu "OCR"), anh Triều Nguyên yêu cầu bỏ, nay chỉ còn cảnh báo trang không có chữ của 8a.
  * Không migration, không đổi model Gemini.
* **Thử thật** (PDF 12 trang chỉ có ảnh, dựng từ trang 20–31 giáo trình Triết học; gọi thẳng bước trích xuất trong container `ai`):
  * Lần đầu đọc được 11/12 trang trong 22,0 giây, 12 lời gọi, 14.232 token vào, 9.524 token ra. Trang còn lại bị Gemini trả rỗng; từ đó thêm bước hỏi lại.
  * Sau khi sửa: 12/12 trang, trang bị rỗng cần 3 lời gọi. Chạy lại lần nữa: 0 lời gọi, 2,0 giây (cache).
  * `python -m evaluation.ocr_accuracy <pdf> --text-layer` trên 12 trang đó: CER 4,45%, WER 8,20% **so với lớp chữ gốc**. Đây là phép kiểm tra nhanh, chưa phải số đo chính thức.
* **CER/WER chính thức:** chưa đo. Cần khoảng 10 trang scan thật kèm bản gõ tay (`page-<n>.txt`), chạy `python -m evaluation.ocr_accuracy scan.pdf --reference-dir <thư mục>`.
* **Kết quả test thật:** pytest **122 passed** (thêm `test_page_ocr.py`, 9 test; engine OCR được mock). PHPUnit **190 tests / 1161 assertions OK**. `npm run build` thành công.
* **Chưa làm / giới hạn:**
  * Chưa xử lý một tài liệu scan thật qua giao diện (upload → xử lý → tạo học liệu); anh Triều Nguyên sẽ đưa file.
  * PDF scan không có bookmark và chữ OCR không có định dạng heading rõ, nên 12 trang thử cho `structure_source = unstructured`. Tài liệu scan dài có thể không dựng được mục lục.
  * Mỗi trang OCR là một lời gọi Gemini (khoảng 1.200 token vào, dưới 1.000 token ra). Tài liệu scan trên 80 trang chỉ được đọc 80 trang đầu thiếu chữ.
  * Ảnh trong DOCX và chữ viết tay ngoài phạm vi.

### Phiên làm việc 24 — Ngày 15/11/2026 (Bộ slide thành một mục; sửa mục lục và chữ hoa tiếng Việt ở bước xử lý)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `fix/slide-deck-outline` (tạo từ `main` sau PR #61). Đã merge: PR #62 và PR #63. Commit đứng tên Triều Nguyên.
* **Vì sao làm:** môn Software Process & Quality chỉ có 13 file slide rời (Lecture 01–14, không có 05). Mindmap toàn tài liệu "Tổng Quan Môn Học" tạo từ 12 file có 21 nhánh lộn xộn ("MONITOR AND", "3. Hiring personnel willing to make a career within") và thiếu hẳn 7 bài.
* **Nguyên nhân:**
  * Chế độ toàn tài liệu dựng dàn ý từ tóm tắt mục. Slide không có mục lục; 7 bài không đoán được tiêu đề nào nên không có mục, không có tóm tắt, và không góp gì vào dàn ý.
  * 5 bài còn lại bị lấy dòng chữ in hoa hoặc dòng đánh số trên slide làm tiêu đề mục.
* **Đã sửa:**
  * **Tài liệu không có mục, hoặc là bộ slide có tiêu đề đoán ra, thành một mục duy nhất** đặt theo tên file ("Lecture 07 - ISO 9000"), `structure_source = document`. Mục đó có tóm tắt riêng nên mỗi bài là một nhánh của học liệu toàn tài liệu. Bộ slide được nhận ra khi quá nửa số trang nằm ngang (`slide_deck` trong metadata). PDF có bookmark dùng được thì giữ nguyên.
  * **Thứ tự tài liệu theo tên file**, số so theo giá trị (Lecture 2 trước Lecture 10), thay cho thứ tự upload.
  * **Chữ hoa tiếng Việt bị đổi thành ký hiệu tập hợp ở `clean_text`**: "CHI PHÍ" thành "CHI PH ⊆", "HÌNH" thành "H ⊂ NH" ngay trong nội dung chunk (PR #55 mới sửa phần hiển thị). Nay chỉ đổi khi ký tự đứng riêng giữa hai khoảng trắng. Đo trên văn bản thô của 3 giáo trình: không có ký hiệu thật nào bị mất, mọi chỗ khớp quy tắc cũ đều là chữ tiếng Việt.
  * **"BÀI 7" của Kinh tế vi mô** thành chương ngang hàng "CHƯƠNG 1–6" (trước nằm dưới chương 6): "BÀI n" có n nối tiếp số chương thì là chương, và được giữ làm nhánh gốc của mindmap.
  * **Cảnh báo trang không đọc được** rút còn "N/M trang không đọc được chữ" (dòng cũ bị cắt "…" trong danh sách tài liệu); lời giải thích đầy đủ nằm trong tooltip.
* **Thêm trong cùng nhánh (anh Triều Nguyên yêu cầu):**
  * **Tải nhiều tệp một lần:** ô tải lên nhận nhiều tệp (Ctrl/Shift khi chọn, hoặc kéo thả nhiều tệp). Giao diện gửi từng tệp một, báo "Đang tải lên tệp i/n"; tệp lỗi được nêu tên, các tệp còn lại vẫn tải. API không đổi.
  * **Bỏ cảnh báo tài liệu trên 300 trang** ở chế độ toàn tài liệu, gỡ luôn `DOCUMENT_LARGE_PAGES` và `large_document_pages` (config, API `/settings/documents`, compose, `.env.example`).
  * Ghi chú ở ô tải lên bỏ câu "hệ thống chỉ đọc lớp chữ… nên chạy OCR trước" vì đã sai sau S8b.
  * PHPUnit chạy lại: **190 tests / 1161 assertions OK**.
  * **Sau PR #62, cùng nhánh:**
    * **Chọn nhiều tài liệu để làm việc cùng lúc:** cột ô chọn và ô "chọn tất cả" trong bảng tài liệu. Khi có tài liệu được chọn, thanh thao tác hiện "Đã chọn N tài liệu" với **Tải về**, **Xử lý / Xử lý lại** (bỏ qua tài liệu đang xử lý; tài liệu lỗi dùng API thử lại), **Xóa** (hộp xác nhận liệt kê tên tệp) và **Bỏ chọn**. Hộp thoại xử lý dùng chung cho một hay nhiều tài liệu. Giao diện gọi API cũ cho từng tệp, tệp lỗi được nêu tên; API không đổi.
    * **Trạng thái xử lý tự cập nhật:** trang khóa học theo dõi các tác vụ xử lý tài liệu mà bộ đếm tác vụ nền vốn đã hỏi server (3,5 giây một lần khi có tác vụ chạy); khi tác vụ của khóa đổi trạng thái thì tải lại danh sách tài liệu, không cần F5.
* **Kiểm tra trên file thật** (chạy bước trích xuất và chia đoạn trong container `ai`, không lưu gì):
  * Lecture 01: 0 mục → 1 mục "Lecture 01 - Introduction", 5 chunk, 810 từ. Lecture 04: 7 mục đoán sai → 1 mục, 10 chunk, 1.484 từ.
  * Kinh tế vi mô: 7 nhánh cấp 1 gồm "BÀI 7: THỊ TRƯỜNG ĐỘC QUYỀN HOÀN TOÀN"; tiêu đề chương 5 đúng "CHI PHÍ"; 0 chunk còn ký hiệu ⊂ hay ⊆.
  * Toán rời rạc: 4 chương cấp 1; 0 chunk còn ký hiệu ⊂ hay ⊆.
* **Kết quả test thật:** pytest **127 passed** (thêm `test_slide_deck_outline.py`, 5 test). `npm run build` thành công.
* **Rà soát thông báo nặng kỹ thuật:** tìm được 17 câu trên giao diện giảng viên và phía server (RAG, vector, Top K, ChromaDB, Free Tier API…). Chưa sửa; danh sách và các điểm chờ chốt nằm ở `sample_document/SESSION_PROMPTS_S1-S8.md`, mục "Việc kế tiếp". Làm ngày 16/11.
* **Dọn tài liệu (anh Triều Nguyên cho phép 15/11):** rút gọn nhật ký Phiên 01–21 của file này thành bảng tóm tắt; gỡ prompt của các session đã xong khỏi `SESSION_PROMPTS_S1-S8.md`. Bản đầy đủ ở commit `19764e9`.
* **Phải làm sau khi merge:** bấm "Xử lý lại" 13 bài giảng Software Process & Quality và 3 giáo trình. Dữ liệu cũ vẫn mang mục lục và chữ lỗi cho tới lúc đó. Mỗi bài giảng thêm 1 lời gọi Gemini để tóm tắt.
* **Chưa kiểm:** chưa tạo lại mindmap tổng quan sau khi xử lý lại (cần anh Triều Nguyên xử lý lại trên giao diện).
* **Không sửa:**
  * Toán rời rạc: mục "7. Mệnh đề phức hợp" ở trang 5 là dòng liệt kê bị nhận làm tiêu đề cấp 2 dưới Chương 1. Quy tắc tổng quát để loại nó sẽ ảnh hưởng các tiêu đề "1. …" thật của Triết học.
  * Bảng chân trị bị dàn thành chuỗi số: do pypdf đọc bảng thành văn bản thường.
  * Triết học: không còn bookmark rác trong dữ liệu hiện tại (42 mục); mục rỗng "B. NỘI DUNG" không ảnh hưởng.
  * Tài liệu không có mục mà rất dài (ví dụ bản scan 200 trang) cũng thành một mục: tóm tắt một lần cho cả tài liệu, tối đa 12 ý chính.

### Phiên làm việc 25 — Sáng 17/11/2026 (Hỏi đáp; chọn chương cho chế độ toàn tài liệu; công thức toán bị hỏng)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/chapter-scope` (tạo từ `main` sau PR #64). Đã merge: PR #65 (anh Triều Nguyên test xong).
* **Commit đứng tên** (anh chọn chia theo phần): Trung Vương (AI service), Minh Khoa (Laravel), Khánh Hưng (giao diện), Triều Nguyên (tài liệu).
* **Hỏi đáp đầu phiên** (không đổi code):
  * Giới hạn số câu, thẻ, slide, tầng là do lập trình viên đặt, khớp ở Laravel và schema AI: Quiz 3–20, Flashcard 5–15, Slide 5–10, Mindmap 2–5 tầng (toàn tài liệu: 10–120 nút).
  * "Phạm vi tài liệu AI sử dụng" và "Cài đặt nguồn nâng cao" chỉ áp dụng cho chế độ theo chủ đề: số đoạn văn AI đọc (Top K) và số trang nguồn tối đa.
  * "Nguồn còn hạn chế, nên tạo tối đa n mục": n là ước lượng từ số đoạn đủ liên quan. Không làm theo thì vẫn tạo được; nếu kết quả trùng lặp hoặc thiếu độ phủ, AI sửa một lần, vẫn không đạt thì học liệu thất bại và không lưu.
  * Câu "AI output failed grounded quality validation" không tới người dùng, nên bỏ khỏi danh sách UX3 (còn 16 mục).
* **Vì sao làm chọn chương:** slide "Lý Thuyết Tổ Hợp" của Toán rời rạc chỉ trích trang 20–24 và 42–44 (mục 2.3 và bài tập) trong khi chương 2 dài trang 17–48. Chế độ theo chủ đề lấy 15 đoạn giống câu chủ đề nhất, không hiểu "chương"; chế độ toàn tài liệu thì đọc cả cuốn.
* **Chọn chương (anh Triều Nguyên chốt hướng này):**
  * Danh sách tài liệu (`GET /courses/{id}/documents`) trả thêm `chapters`: các mục cấp 1 của lần xử lý mới nhất (id, tên, trang). Tài liệu chỉ có một mục (bộ slide) không có danh sách chương.
  * Ở chế độ toàn tài liệu, dưới mỗi tài liệu đã tick hiện danh sách chương. Không tick chương nào thì dùng cả tài liệu như cũ.
  * Laravel nhận `section_ids`, đổi thành `section_keys` dạng `<document_id>:<section_key>` gồm chương và mọi mục con (`DocumentSection::scopeKeys`), lưu vào tham số tạo học liệu. Chương không thuộc lần xử lý mới nhất của tài liệu đã chọn thì trả 422. Áp dụng cho Quiz, Flashcard, Mindmap, Slide, kiểm tra nguồn và bộ chặn lạc đề.
  * AI service lọc đoạn văn theo `section_keys` trong `retrieval.document_collection_matches`; dàn ý và tóm tắt mục chỉ còn phần chương đã chọn.
  * Không migration. Tạo lại học liệu dùng lại `section_keys` đã lưu.
* **Kiểm tra trên dữ liệu thật** (Toán rời rạc đã xử lý lại, run 75; chỉ đọc Chroma): chọn Chương 2 giữ 90/259 đoạn, trang 17–47, đủ các mục 2.1 đến 2.6.
* **Công thức toán bị hỏng trong học liệu** (bộ flashcard "chương 2 - tiêu chuẩn", id 69, cả phía giảng viên và sinh viên):
  * Nguyên nhân: Gemini viết LaTeX với một dấu `\` trong JSON. Trình đọc JSON hiểu `\f`, `\b`, `\t` là ký tự điều khiển, nên `\frac` thành "␌rac", `\bar` thành "␈ar", `\to` thành tab + "o". 9/10 thẻ bị ảnh hưởng.
  * Sửa ở nguồn: `grounding.restore_latex_escapes` trả lại dấu `\` trước khi kiểm tra và lưu cache, cho mọi loại học liệu (kể cả kết quả đã nằm trong cache). `\n` chỉ được sửa khi nằm trong `$...$`, để xuống dòng thật vẫn giữ nguyên.
  * Sửa ở hiển thị: `MathText.vue` làm cùng việc, nên học liệu đã lưu trước bản sửa (như bộ id 69) hiện đúng mà không cần tạo lại. Ô sửa chữ trong trình soạn vẫn chứa ký tự cũ cho tới khi giảng viên sửa hoặc tạo lại.
* **Số dẫn chứng lọt vào nội dung** (slide "Chương 2. Lý Thuyết Tổ Hợp (Trung Cấp)", id 72, tạo theo chương): mỗi ý kết thúc bằng "[28, 29]". Đó là số thứ tự đoạn nguồn trong dàn ý toàn tài liệu ("[Evidence n] …") mà AI chép vào chữ; trích dẫn thật đã lưu riêng cho từng slide. Sửa: `grounding.strip_evidence_markers` bỏ cụm số trong ngoặc ở cuối câu trước khi lưu (không đụng công thức `$...$` hay chuỗi chỉ có "[1, 2]"); `MathText.vue` làm cùng việc cho học liệu đã lưu.
* **Mindmap theo chương bị từ chối** (id 73, "Chương 2. Lý Thuyết Tổ Hợp (Tiêu chuẩn)", lỗi "chưa đạt độ phủ yêu cầu"):
  * Bộ kiểm tra chất lượng mindmap toàn tài liệu bắt nhánh chính phải giữ đúng các mục cấp 1 của dàn ý. Chọn một chương thì mục cấp 1 chỉ còn "CHƯƠNG 2", nên lần đầu AI làm nhánh 2.1–2.6 bị chê "giữ 0/1 mục cấp 1"; lần sửa AI gom thành một nhánh "Chương 2" thì bị chê "ít hơn hai nhánh chính". Hai điều kiện mâu thuẫn nên luôn thất bại.
  * Sửa: dàn ý chỉ có một mục cấp 1 thì các mục con đánh số kiểu "2.1." của nó là nhánh chính bắt buộc (bỏ qua "BÀI TẬP", "27. Cung điện"); lời nhắc cho AI ghi rõ danh sách nhánh đó.
  * Thử thật cùng tham số (gọi thẳng AI service, không lưu): mindmap gốc "Chương 2. Lý Thuyết Tổ Hợp" với 6 nhánh 2.1–2.6, mỗi nhánh 2–3 nhánh con.
* **Công thức trên slide, flashcard, quiz toàn tài liệu:** lời nhắc chế độ theo chủ đề có yêu cầu viết LaTeX `$...$`, lời nhắc toàn tài liệu thì không, nên AI viết "n!", "|A|" như chữ thường (slide id 75, flashcard id 74 không có công thức nào). Thêm `WHOLE_DOCUMENT_TEXT_RULES` (viết công thức bằng LaTeX, không chép số dẫn chứng vào chữ) cho cả ba loại. Thử thật: bộ 10 slide chương 2 mới có 25 công thức, KaTeX của giao diện hiển thị được cả 25.
* **Kết quả test thật:** pytest **131 passed** (thêm `test_chapter_scope.py`, 4 test); PHPUnit **191 tests / 1167 assertions OK** (thêm test chọn chương trong `SprintFourMindmapSlideApiTest.php`); `npm run build` thành công.
* **Chưa kiểm:** chưa tạo học liệu thật theo chương qua giao diện (tốn lượt gọi Gemini; anh Triều Nguyên thử). Chưa xem trên trình duyệt.
* **Giới hạn:** xử lý lại tài liệu đổi mã mục, nên học liệu tạo theo chương trước đó nếu bấm "Tạo lại" có thể lấy sai chương; tạo mới thì không bị.

### Phiên làm việc 26 — Chiều 17/11/2026 (Mindmap toàn tài liệu không bám mục lục; chọn chương lấy thiếu mục; bookmark Triết học)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/chapter-scope` (tiếp tục, fast-forward lên `main` sau PR #66). Commit chia theo phần như Phiên 25.
* **Anh Triều Nguyên phát hiện:** mindmap toàn tài liệu không còn bám mục lục và không chạm tới mục con thấp nhất. So sánh:
  * Triết học: "Tổng quan" (13/11) 67 nút, Chương I có đủ mục I, II và 6 mục con; "Tổng Quan… (Sửa lần 2)" (17/11, tick đủ 3 chương) 57 nút, Chương I chỉ còn một nhánh "Nội dung cơ bản và mục tiêu học phần".
  * Kinh tế vi mô: bản 11/11 55 nút, 5 tầng; bản 17/11 31 nút, gần như dừng ở tầng 3.
* **Nguyên nhân 1, lỗi chọn chương (Phiên 25):** chương được mở rộng theo liên kết cha–con. 3 mục cấp 2 của Chương I Triết học không có liên kết về chương, nên tick đủ 3 chương vẫn chỉ lấy 31/42 mục (thiếu gần hết trang 3–54).
* **Vì sao 3 mục mất liên kết:** trong file PDF, tác giả lồng bookmark "B. NỘI DUNG", "I. TRIẾT HỌC VÀ VẤN ĐỀ CƠ BẢN…", "II. TRIẾT HỌC MÁC - LÊNIN…" **dưới bookmark "Phương pháp: Thuyết trình, vấn đáp, làm việc nhóm"** (một dòng mục tiêu bài học), không dưới tiêu đề chương. `clean_pdf_bookmarks` loại dòng "Phương pháp…" vì là câu văn và chuyển con của nó lên cấp của nó (cấp cao nhất), nên 3 mục thành mồ côi.
* **Nguyên nhân 2, mindmap do AI tự chọn nhánh:** số nút mục tiêu (30) chỉ là gợi ý; bộ kiểm tra chỉ đòi khoảng 18 nút và 3 tầng. Dàn ý của sách có 42–44 mục và 175–276 ý chính, nên AI bỏ các mục con, và mỗi lần tạo cho kết quả khác nhau.
* **Đã sửa:**
  * **Bookmark:** mục có cha bị loại và cha đó ở cấp cao nhất thì gắn vào mục gần nhất phía trước có cấp cao hơn (`clean_pdf_bookmarks`). Thử trên file Triết học thật: 42 mục, 0 mục mồ côi; "1. Khái lược về triết học" có đường dẫn Chương I > I. … > 1. ….
  * **Chọn chương (A):** một chương là mọi mục từ tiêu đề chương tới trước tiêu đề cùng cấp kế tiếp, theo thứ tự trong sách, không dựa vào liên kết cha–con (`DocumentSection::scopeKeys`). Tài liệu đã chọn mà không tick chương nào, hoặc tick đủ mọi chương, thì dùng cả tài liệu.
  * **Mindmap toàn tài liệu dựng từ mục lục (B):** `ai-service/app/generators/mindmap_skeleton.py`. Nhánh (chương > mục > mục con) lấy từ tóm tắt mục đã lưu, xuống tới số tầng đã chọn; mục sâu hơn gộp vào mục cha. Dưới mỗi mục thấp nhất còn chỗ là 2–4 ý chính (theo "mức độ chi tiết"). AI chỉ đặt tên mindmap và rút gọn các ý thành nhãn ngắn (một lời gọi, có cache); lỗi gọi AI thì dùng câu rút gọn. Bỏ các mục "BÀI TẬP", "CÂU HỎI ÔN TẬP". Một chương duy nhất thì chương là gốc. Dữ liệu chưa có tóm tắt mục (chia đoạn phẳng) vẫn dùng cách cũ.
* **Thử thật** (gọi thẳng AI service, không lưu; độ sâu 5, mức chi tiết 30):
  * Triết học (dữ liệu cũ, chưa xử lý lại): 97 nút, các tầng 1/5/16/33/42. Mục "I." và "II." của Chương I còn nằm ngoài chương cho tới khi xử lý lại.
  * Kinh tế vi mô: 69 nút, các tầng 1/7/15/30/16, không còn nhánh bài tập.
* **Kết quả test thật:** pytest **133 passed** (thêm 2 test: bookmark lồng sai, mindmap theo mục lục); PHPUnit **191 tests / 1168 assertions OK** (test chọn chương thêm mục lồng sai và trường hợp tick đủ chương).
* **Phải làm sau khi merge:** bấm "Xử lý lại" giáo trình Triết học để có mục lục đúng.
* **Giới hạn:**
  * Mindmap phản ánh đúng mục lục hệ thống đọc được. Kinh tế vi mô dùng tiêu đề đoán từ chữ (không có bookmark), nên chương 2–5 chỉ có 1–2 mục mỗi chương (ví dụ chương 2 chỉ có 2.1.3 và 2.3); muốn dày hơn phải cải thiện bước nhận tiêu đề.
  * Tên mục giữ nguyên văn, kể cả lỗi tách chữ của PDF ("Khái niệm k inh tế học").
  * "Mức độ chi tiết" giờ chỉ quyết định số ý dưới mỗi mục thấp nhất; khung mục lục luôn đầy đủ, nên số nút có thể vượt con số đã đặt.

### Phiên làm việc 27 — Tối 17/11/2026 (R1 hồ sơ và ảnh đại diện; R2 hoạt động học tập; R3 xếp hạng lớp)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/profile-activity-ranking` (tạo từ `main` sau PR #67).
* **Ý tưởng:** anh Triều Nguyên tham khảo trang xếp hạng của openquiz.ai; chỉ lấy ý tưởng (chuỗi ngày học, lịch hoạt động, bảng xếp hạng có ẩn danh), giao diện và luật điểm là của FLTS. Không làm "đóng băng chuỗi" và "cửa hàng".
* **Các lựa chọn anh giao em tự chốt:** xếp hạng theo lớp học phần; mặc định hiện tên, sinh viên tự bật ẩn danh; giảng viên chủ khóa thấy tên thật và tắt được bảng xếp hạng của từng lớp; luật điểm như dưới.
* **Migration** `2026_11_17_000034_add_profiles_and_class_ranking`: `users.avatar_path`, `users.profile` (JSON: giới thiệu, liên kết, ẩn danh), `class_sections.ranking_enabled` (mặc định bật).
  * Đã sao lưu MySQL trước khi chạy: `backups/flts-before-profiles-2026-11-17.sql` (không đưa vào git).
  * Chạy thử trên MySQL 8.4 tạm từ bản sao lưu: lên, lùi, lên lại đều đạt; dữ liệu giữ nguyên (10 tài khoản, 7 lớp). Sau đó container `api` chạy migration trên DB thật khi rebuild.
* **R1, hồ sơ và ảnh đại diện:**
  * Image `api` trước đây không có GD hay Imagick; Dockerfile cài thêm GD (JPEG, PNG, WebP).
  * `POST /api/auth/avatar`: JPG, PNG hoặc WebP tối đa 2 MB; GD đọc lại ảnh, cắt vuông, thu về 256×256 và lưu WebP (xóa thông tin ẩn như vị trí GPS, chặn tệp không phải ảnh). Tên tệp ngẫu nhiên, lưu ở volume `avatar_storage`. Giới hạn 10 lần/phút.
  * `GET /api/avatars/{tên}` phục vụ ảnh không cần token (thẻ `<img>` không gửi được token); chỉ nhận tên dạng 32 ký tự hex `.webp`. `DELETE /api/auth/avatar` gỡ ảnh.
  * `PATCH /api/auth/me` nhận thêm giới thiệu (300 ký tự), tối đa 5 liên kết (chỉ `https://`), ẩn danh trên bảng xếp hạng. Trường không gửi thì giữ nguyên.
  * Mọi đối tượng người dùng trả về có `avatar_url`. Ảnh hiện ở thanh trên cùng, trang Tài khoản và bảng xếp hạng.
* **R2, hoạt động học tập** (`GET /api/me/activity`, chỉ sinh viên; tính từ `learning_events` và `flashcard_review_logs`, không thêm bảng):
  * Chuỗi ngày học: số ngày liên tiếp có hoạt động học; hôm nay chưa học thì chưa mất chuỗi.
  * Lịch hoạt động 26 tuần; điểm hôm nay, hệ số, điểm tháng; thẻ đã ôn hôm nay trên 40.
* **R3, xếp hạng lớp** (`GET /api/ranking/courses`, `GET /api/courses/{id}/ranking?period=week|month`):
  * Luật điểm (`App\Services\LearningPoints`): quiz và bài kiểm tra flashcard = điểm ÷ 10, chỉ 2 lần đầu mỗi bài mỗi ngày; xem hết mindmap hoặc slide = 2, một lần mỗi học liệu mỗi ngày; mỗi thẻ ôn = 1, tối đa 40/ngày; hệ số 1 + 0,1 × (chuỗi − 1), tối đa 2. Chỉ tính hoạt động trong lớp học phần đó.
  * Sinh viên thấy top 10 và dòng của mình ("top X% của lớp", nút "Ẩn danh tôi"); bạn cùng lớp đã ẩn danh hiện "Ẩn danh", không ảnh. Giảng viên thấy cả lớp với tên thật, và có công tắc "Hiển thị bảng xếp hạng cho sinh viên lớp này".
  * Bằng điểm thì cùng hạng.
* **Giao diện:** mục "Xếp hạng" (sinh viên) và "Xếp hạng lớp" (giảng viên) trên thanh điều hướng, trang `/ranking`; trang Tài khoản thêm ảnh đại diện, giới thiệu, liên kết và tùy chọn ẩn danh.
* **Kết quả test thật:**
  * PHPUnit **194 tests / 1221 assertions OK** (thêm `ProfileActivityRankingApiTest.php`, 3 test: hồ sơ và ảnh, luật điểm và hệ số, ẩn danh và tắt bảng xếp hạng). `npm run build` thành công.
  * Thử thật qua `http://localhost:8080/api` với tài khoản sinh viên tạm vào lớp Triết học: link `http://` bị từ chối 422; ảnh JPG thành WebP và tải về được; trang hoạt động 200; bảng 7 ngày và tháng trả đúng 3 sinh viên của lớp; bật ẩn danh giữ nguyên giới thiệu và liên kết. Đã xóa tài khoản tạm.
* **Trang cá nhân (cùng nhánh, anh Triều Nguyên giao em tự chốt):**
  * `GET /api/users/{id}/profile`. Ai xem được: bạn cùng lớp học phần; giảng viên xem sinh viên của khóa mình (luôn luôn); sinh viên xem giảng viên của khóa mình học. Người khác nhận 403. Không bao giờ trả email.
  * Sinh viên tắt "Cho bạn cùng lớp xem trang cá nhân của tôi" (mặc định bật) hoặc đang ẩn danh trên bảng xếp hạng thì bạn cùng lớp nhận 403; giảng viên vẫn xem được.
  * Nội dung: ảnh bìa, ảnh đại diện, tên, vai trò, lớp, giới thiệu, liên kết (mở tab mới, `rel="noopener noreferrer nofollow"`). Sinh viên có chuỗi ngày học, lịch hoạt động, hạng và điểm tháng trong lớp (vốn đã công khai trên bảng xếp hạng). Giảng viên có danh sách khóa đang dạy.
  * Ảnh bìa: `POST/DELETE /api/auth/cover`, tối đa 4 MB, cắt khung 4:1 và lưu 1200×300 WebP; tên tệp lưu trong `users.profile.cover_path`, nên không cần migration thêm.
  * Bấm tên trên bảng xếp hạng mở trang `/profile/:id`; trang Tài khoản có nút "Xem trang cá nhân", ô ảnh bìa và tùy chọn hiển thị. Lịch hoạt động tách thành component dùng chung `ActivityHeatmap.vue`.
  * PHPUnit thêm 1 test (ai xem được hồ sơ, ẩn hồ sơ, ảnh bìa 1200×300): **195 tests / 1237 assertions OK**.
* **10 tài khoản sinh viên thử nghiệm** (chỉ có trên MySQL của máy này, tạo qua API đăng ký thật, không nằm trong seeder; đã vào lớp **MTH-254 CIS** của khóa Toán Rời Rạc, lớp này giờ có 11 sinh viên). Mật khẩu chung `Sinhvien@2026`. Email: `trieunguyen.sv`, `khanhlinh.sv`, `yennhi.sv`, `minhquan.sv`, `thaovy.sv`, `giahuy.sv`, `baongoc.sv`, `quockhanh.sv`, `thanhtam.sv`, `ducanh.sv` (đuôi `@flts.test`). Một số tài khoản có sẵn giới thiệu và liên kết; chưa có hoạt động học nên điểm đều 0.
* **Chưa kiểm:** chưa xem trên trình duyệt (trang Xếp hạng, trang cá nhân, ảnh đại diện và ảnh bìa, giao diện điện thoại).
* **Giới hạn:**
  * Điểm tính lại mỗi lần mở trang từ dữ liệu gốc; lớp vài trăm sinh viên vẫn nhanh, lớn hơn nhiều thì nên lưu sẵn điểm theo ngày.
  * Hoạt động trước ngày có sự kiện "xem hết slide/mindmap" không có điểm phần đó; điểm tháng 11 chỉ phản ánh dữ liệu đang có.

### Phiên làm việc 28 — Tối 17/11/2026 (L1–L3: lịch dạy của giảng viên, lịch học của sinh viên, nhắc nhở)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/profile-activity-ranking` (tiếp tục, chưa merge). Commit chia theo phần: Minh Khoa (API), Khánh Hưng (giao diện), Triều Nguyên (tài liệu).
* **Các lựa chọn anh giao em tự chốt:** buổi học thuộc lớp học phần; hạn chuẩn bị = giờ bắt đầu buổi; làm sau buổi vẫn ghi nhận nhưng gắn nhãn "làm sau buổi học" và không tính là đã chuẩn bị; dùng FullCalendar 6.1.20; nhắc nhở trong ứng dụng và xuất `.ics`, không làm email (cần máy chủ gửi thư thật).
* **Migration** `2026_11_17_000035_create_class_sessions`: bảng `class_sessions` (lớp, chuỗi lặp, tiêu đề, giờ bắt đầu/kết thúc, phòng, link học online, ghi chú, chương, trạng thái) và `class_session_learning_objects`. Đã sao lưu `backups/flts-before-calendar-2026-11-17.sql`; chạy thử lên, lùi, lên lại trên MySQL tạm đều đạt (20 tài khoản, 22 lượt ghi danh giữ nguyên) rồi mới chạy trên DB thật.
* **L1, Lịch dạy (giảng viên):**
  * Tạo buổi học một lần hoặc lặp hằng tuần đến một ngày (tối đa 52 buổi); sửa, dời (kéo thả trên lịch), hủy/khôi phục, xóa; buổi trong chuỗi sửa hoặc xóa được "chỉ buổi này" hoặc "buổi này và các buổi sau".
  * Mỗi buổi gắn chương của giáo trình và học liệu cần chuẩn bị (chỉ học liệu cùng lớp học phần).
  * Màu theo trạng thái: xanh = đã có học liệu xuất bản, cam = còn bản nháp, đỏ = chưa có học liệu. Xem buổi: số sinh viên đã làm đủ học liệu **trước giờ học**.
  * Nút "Tạo học liệu cho buổi này" mở thư viện học liệu đúng lớp, điền sẵn chủ đề và chương (chế độ toàn tài liệu); học liệu tạo xong tự gắn vào buổi.
* **L2, Lịch học (sinh viên):** các buổi của mọi lớp mình học (buổi hủy gạch ngang); học liệu đã xuất bản của từng buổi với trạng thái chưa làm / đã làm / làm sau buổi học, bấm vào là mở; số thẻ flashcard đến hạn ôn mỗi ngày (thẻ quá hạn tính vào hôm nay).
* **L3, nhắc nhở:** khối "Buổi học sắp tới" (giảng viên) và "Cần chuẩn bị trước buổi học" (sinh viên) trên trang Tổng quan và trang lịch, cho 7 ngày tới; tải lịch `.ics` (30 ngày trước đến 180 ngày sau) để thêm vào Google Calendar hoặc điện thoại.
* **API:** `GET /api/calendar?from&to` (tối đa 4 tháng), `GET /api/calendar/upcoming`, `GET /api/calendar/export.ics`, `POST/PATCH/DELETE /api/courses/{id}/sessions[/{session}]`, `POST /api/courses/{id}/sessions/{session}/learning-objects/{object}`.
* **Kết quả test thật:** PHPUnit **197 tests / 1267 assertions OK** (thêm `ClassCalendarApiTest.php`, 2 test); `npm run build` thành công.
* **Thử thật** qua `http://localhost:8080/api` (giảng viên `lecturer@flts.test`, sinh viên `khanhlinh.sv`): tạo chuỗi 3 buổi hằng tuần cho lớp MTH-254 CIS; giảng viên thấy 3 buổi "chưa có học liệu", 11 sinh viên; khối nhắc nhở đếm 1 buổi trong 7 ngày; sinh viên thấy đủ 3 buổi; tệp `.ics` có 3 sự kiện; xóa "buổi này và các buổi sau" xóa cả 3. Đã xóa dữ liệu thử.
* **Chưa kiểm:** chưa xem trên trình duyệt (lịch tháng/tuần/danh sách, kéo thả, hộp thoại, bản điện thoại).
* **Bổ sung cùng phiên (anh Triều Nguyên yêu cầu):**
  * **Lịch tự cập nhật:** nút "Đồng bộ với Google Calendar" tạo link đăng ký riêng `GET /api/calendar/feed/{token}.ics` (không cần đăng nhập, token 48 ký tự hex, chỉ lưu SHA-256 trong `users.profile`). Ứng dụng lịch tự tải lại (gợi ý mỗi giờ); tạo link mới thì link cũ ngừng, có nút tắt link. Ứng dụng lịch trên Internet chỉ đọc được khi FLTS chạy trên máy chủ công khai.
  * **Thông tin liên hệ trên hồ sơ:** số điện thoại, "giờ tiếp sinh viên / cách liên hệ", tùy chọn hiện email (giảng viên mặc định hiện, sinh viên mặc định ẩn). Hiện trên trang cá nhân cho người được xem hồ sơ (`User::contactDetails`).
  * **Trước đây sinh viên chỉ thấy tên giảng viên.** Nay trang khóa học của sinh viên có thẻ giảng viên (ảnh, liên hệ, link trang cá nhân) và "Thành viên lớp" có ô tìm kiếm (`GET /api/courses/{id}/members`); bạn đã ẩn hồ sơ vẫn có tên trong danh sách nhưng không mở được. Giảng viên bấm tên sinh viên trong danh sách lớp để mở trang cá nhân.
  * PHPUnit thêm 2 test (link đăng ký lịch; liên hệ và danh sách thành viên): **199 tests / 1292 assertions OK**. Thử thật: link đăng ký có 1 buổi, giảng viên thêm buổi thì link có 2 buổi, tắt link thì trả 404; sinh viên `khanhlinh.sv` thấy giảng viên "Cô Thảo" kèm email và 11 thành viên lớp MTH-254 CIS. Đã xóa buổi thử, giữ buổi "Chương 2. Lý Thuyết Tổ Hợp" anh Triều Nguyên tạo.
* **Giới hạn:** không có email nhắc; học liệu chọn khi tạo chuỗi chỉ gắn vào buổi đầu tiên; chương lưu theo mã mục, xử lý lại giáo trình có thể làm chương đã chọn không còn khớp (khi đó chỉ mất phần điền sẵn).

### Phiên làm việc 29 — Ngày 18/11/2026 (UX3: bỏ chữ kỹ thuật khỏi giao diện giảng viên)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Đầu phiên:** kiểm tra hôm 17/11 — PR #65–#68 đã merge, `main` trên máy đã cập nhật; cập nhật `TUTOR_SYNC.md` (K-21, K-22) qua PR #69.
* **Nhánh:** `fix/ux3-plain-wording` (tạo từ `main` sau PR #69). Commit: Khánh Hưng (giao diện), Minh Khoa (thông báo phía server), Triều Nguyên (tài liệu).
* **Cách làm:** đóng vai giảng viên, rà mọi màn hình giảng viên dùng; danh sách 16 mục cũ thêm 7 mục mới = 23 mục, anh Triều Nguyên duyệt cả 23. Anh chốt **bỏ hẳn** lựa chọn "Xử lý nhanh cho Demo (25 trang đầu)" và khối "Cài đặt nguồn nâng cao"; em chốt phần còn lại.
* **Đã sửa:**
  * Trang Tổng quan: "Tài liệu giáo trình đã xử lý RAG" → "Tài liệu đã sẵn sàng tạo học liệu".
  * Danh sách tài liệu: bỏ "application/pdf" và số "đoạn", chỉ còn số trang; hộp xóa tài liệu không còn "dữ liệu vector"; tiến trình xử lý "Đang đọc và phân tích tài liệu".
  * Hộp xử lý tài liệu: bỏ hai lựa chọn, luôn xử lý toàn bộ tài liệu (giao diện không gửi `max_pages` nữa; API vẫn nhận tham số này); tiêu đề "Xử lý tài liệu"; ghi chú xử lý lại ngắn gọn.
  * Trang tạo học liệu: mô tả "Theo chủ đề" và "Toàn tài liệu" viết theo kết quả cho giảng viên; tóm tắt "Toàn tài liệu · N chương"; bỏ khối "Cài đặt nguồn nâng cao" (Top K, ChromaDB) — số đoạn và số trang lấy theo 3 mức Tập trung/Cân bằng/Mở rộng.
  * Kiểm tra tài liệu: tên "Kiểm tra tài liệu có đủ nội dung"; chỉ giữ kết luận, "Chủ đề trong tài liệu" và "Số trang tìm thấy nội dung" cùng các đoạn trích; bỏ các con số đếm đoạn và điểm giống nhau "0.734".
  * Trích dẫn không có số trang hiện "Không rõ trang" thay cho mã kỹ thuật (trình soạn Quiz/Flashcard, mindmap, trang làm quiz và ôn flashcard của sinh viên).
  * Bảng phiên bản: "Tạo lại từ tài liệu"; số mục ghi theo loại (câu hỏi, thẻ, nút, slide).
  * Thông báo lỗi: "Hệ thống đang bận, vui lòng thử lại sau ít phút."; "AI chưa tìm đúng nguồn cho nội dung … nên chưa lưu"; "Tài liệu chưa đủ nội dung cho số lượng … bạn chọn. Hãy giảm số lượng hoặc chọn thêm tài liệu."
* **Kết quả test thật:** PHPUnit **199 tests / 1292 assertions OK** (3 test sửa theo câu chữ mới); `npm run build` thành công. Container `api`, `queue-worker`, `generation-worker`, `web` đã rebuild.
* **Chưa kiểm:** chưa xem trên trình duyệt.

### Phiên làm việc 30 — Ngày 18–19/11/2026 (Mindmap lỗi với tài liệu một mục; S9: bộ slide có chương và mục, sửa chữ hỏng trong slide)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `fix/mindmap-single-section` (commit `784cc7a`, đã gộp vào nhánh S9), `feat/s9-slide-decks` → **PR #70**. Commit đứng tên Triều Nguyên; mục TUTOR_SYNC K-23 đứng tên Trung Vương.
* **Mindmap PHP lỗi 3 lần:** tài liệu chỉ có một mục (tên file) bị bắt dùng đúng 1 nhánh chính, trong khi bộ kiểm tra đòi ít nhất 2 nhánh. `reliable_root_branches` không còn ép một mục đơn lẻ làm nhánh chính.
* **S9, chỉ chạy cho bộ slide** (quá nửa số trang nằm ngang). 3 giáo trình (doc 17, 21, 22) đã được so lại và giống hệt `main`:
  * `ai-service/slide_deck.py`: gỡ chữ in đôi, tên ký hiệu font, chữ cái mã cũ (ñ→đ); đổi font VNI sang Unicode theo từng trang; nối âm tiết bị tách và tách chữ dính bằng luật vần tiếng Việt. Mỗi bước chỉ bật khi tài liệu thật sự có lỗi đó.
  * `app/services/slide_outline.py`: một lần gọi Gemini (có cache) chia slide thành chương và mục theo trang bắt đầu (`structure_source = slide_outline`). Kết quả "lười" bị từ chối và hỏi lại một lần; vẫn không đạt thì quay về một mục.
  * Gỡ "[Source n]" sót cuối lời giải thích (áp dụng cho mọi tài liệu).
* **Kết quả thật:**
  * PHP (doc 49): 16 chương, 91 mục, 168 đoạn. Vật lý thiên văn (doc 50–53) có mục lục; doc 52 (VNI) ra Unicode sạch.
  * Tạo 4 loại học liệu × 2 chế độ cho PHP: 8/8 thành công (một lần quiz lỗi trích nguồn, tạo lại thì được).
  * Tìm kiếm 12 câu: 12/12 đúng tài liệu, 10/12 kết quả đầu đúng mục.
  * pytest **144 passed**.
* **Chưa kiểm hoặc còn giới hạn:** chưa xem trên trình duyệt; 13 file Lecture (doc 36–48) chưa xử lý lại; chữ hoa trộn hai font ("BOÁN"), chữ dính lẫn tiếng Anh hoặc số chưa sửa được.

### Phiên làm việc 31 — Ngày 19–21/11/2026 (Bộ câu hỏi ground truth cho S3a; chuẩn bị deploy)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Đầu phiên:** UX3 (PR #71) merge sau S9 nên vướng xung đột ở TUTOR_SYNC. Đã gộp `main` vào nhánh UX3 (commit `5c14d82`, Trung Vương), giữ cả hai phía.
* **Quyết định:**
  * S4 (rerank) dời sang Capstone 2; S3a vẫn làm ở Capstone 1.
  * Anh Triều Nguyên tự duyệt bộ câu hỏi thay cho Vương và Khoa.
  * Deploy lên **VPS Ubuntu 24.04, 2 vCPU / 4 GB** (dự kiến InterData Plan 4, khoảng 319.000đ/tháng đã gồm VAT) tới hết tháng 12. Không dùng Vercel + Supabase hay Firebase.
* **Bộ câu hỏi (PR #72, nhánh `feat/rag-evaluation-suite`, commit `b067dff`, Trung Vương):**
  * 150 câu trong `ai-service/evaluation/questions/`: 3 giáo trình × (30 + 10 câu lạc đề), slide PHP 15, Vật lý thiên văn 15.
  * Câu hỏi đặt từ chữ PDF gốc; câu trích nằm đúng trang đã ghi (kiểm tra tự động, 120/120).
  * Phiếu chấm trong `ai-service/evaluation/grading/`.
* **Deploy (PR #73, nhánh `feat/production-deploy`, commit `a548bf5`, Triều Nguyên):**
  * `docker-compose.prod.yml` (project `flts-prod`, Caddy HTTPS, không mở cổng database, tắt debug, không chạy seeder demo).
  * `deploy/` gồm script cài server, `prod.sh` chặn xóa volume, tạo admin, sao lưu và khôi phục.
  * Laravel tin proxy Docker khi có `TRUSTED_PROXIES`, để giới hạn đăng nhập tính riêng cho từng người.
* **Kết quả chạy thử thật trên laptop** (bản `flts-prod` song song với bản đang code, không đụng dữ liệu `flts_*`):
  * Xử lý PHP 541 trang (khoảng 1,5 phút) và Triết học 243 trang (khoảng 2,5 phút), tạo 2 quiz. **Tổng RAM cao nhất khoảng 990 MB**, không dịch vụ nào bị dừng vì hết RAM.
  * Sao lưu (23–33 MB) và khôi phục chạy đúng.
  * Bộ chạy thử đã dừng, volume `flts-prod_*` còn trên máy anh.
* **Ghi chép hỏi đáp** (không nằm trong git): `sample_document/Hỏi đáp 1911 - Groundtruth and Script.md`, `Hỏi đáp 2111 - Dataset Groundtruth.md`, `Hỏi đáp - Deploy.md`.
* **Chưa làm:** chưa có VPS, tên miền, HTTPS thật; chưa có script đo Hit@5 / MRR; Kinh tế vi mô còn dòng "Downloaded by…" của studocu trong 116/265 đoạn.

### Phiên làm việc 32 — Ngày 24–25/11/2026 (S3a: script đo tìm kiếm, script chấm học liệu, đo chính thức trên bộ câu hỏi đã duyệt)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên. Người duyệt câu hỏi: Trung Vương, Minh Khoa, Triều Nguyên.
* **Đầu phiên:**
  * PR #70–#73 đã merge.
  * Cập nhật tài liệu tiến độ trên nhánh `docs/sync-pr70-73` (commit `2eca7b7`): TUTOR_SYNC K-24/25/26, Phiên 30–31.
  * Nhánh này đã được gộp vào `feat/rag-evaluation-script` (commit `2fa8204`), nên chỉ cần merge một nhánh.
* **Nhánh:** `feat/rag-evaluation-script`. Commit: Triều Nguyên (script, sửa lỗi Windows, tài liệu); Trung Vương (file câu hỏi đã duyệt và kết quả đo đầu tiên).
* **Đã làm:**
  * Cột `document_file` trong 5 file câu hỏi: script tìm tài liệu **theo tên file PDF**, không theo ID database. Nhờ vậy dùng được trên máy từng thành viên và trên server sau khi deploy.
  * `ai-service/evaluation/retrieval_eval.py` (bài 1): đưa từng câu vào chức năng tìm kiếm thật của khóa học (top 10), tính Hit@1/3/5/10 và MRR@10 theo file, `type`, `difficulty`; cho câu qua TopicGuard. Tùy chọn `--verified-only`, `--no-guard`.
  * Bài 2 (chấm học liệu):
    * Lệnh `php artisan evaluation:export-learning-objects <mã…>` (chỉ đọc) xuất JSON phiên bản mới nhất của học liệu.
    * `ai-service/evaluation/grading_eval.py` chỉ dùng thư viện có sẵn của Python. `sheets` tạo phiếu cho từng người chấm (mỗi câu, mỗi thẻ một dòng; mỗi tiêu chí một cột có tên tiếng Việt; nội dung và trang nguồn điền sẵn). `summary` tính điểm trung bình, độ khớp giữa 2 người, liệt kê điểm dưới 3 và lỗi trong phiếu.
    * `rubric.csv` thêm cột `label`; gỡ `grading_sheet.csv` cũ.
    * Hướng dẫn trong `ai-service/evaluation/grading/README.md`.
  * Sửa 2 lỗi chỉ gặp trên Windows: in tiếng Việt ra cửa sổ dòng lệnh; JSON xuất bằng PowerShell bị hỏng chữ (nay xuất dạng ASCII).
  * **Gộp file đã duyệt** (Vương, Khoa gửi qua Zalo, anh Triều Nguyên chép vào). Excel vùng Việt Nam lưu 2 file bằng dấu `;`, làm mất tên cột của `triet-hoc.csv`, và ở 7 câu có đáp án nhiều trang (`7;8`) đã cắt số trang và xóa trắng `quote`, `type`, `difficulty`, `expect_blocked`. Các ô này được khôi phục từ bản trước khi duyệt, giữ nguyên dấu duyệt và ghi chú của người duyệt. Kiểm tra lại: 150/150 câu trích vẫn nằm đúng trang.
* **Kết quả đo chính thức** (`--verified-only`, 104 câu đã duyệt, ngày 25/11/2026, file `ai-service/evaluation/results/retrieval_2026-11-25.json`):

  | | Vị trí 1 | Top 5 | Top 10 | MRR@10 |
  |---|---|---|---|---|
  | **Tổng (104 câu)** | **77,9%** | **97,1%** | 99,0% | **0,856** |
  | Toán rời rạc (30) | 96,7% | 100% | 100% | 0,975 |
  | Kinh tế vi mô (29) | 72,4% | 93,1% | 100% | 0,813 |
  | Triết học (30) | 70,0% | 96,7% | 96,7% | 0,812 |
  | Slide PHP (15) | 66,7% | 100% | 100% | 0,786 |
  | Câu `paraphrase` (26) | 69,2% | 96,2% | 100% | 0,804 |

  * TopicGuard chặn **17/20** câu lạc đề, chặn nhầm **0/104** câu hợp lệ. 3 câu lọt đều của Triết học (Platon, Lão Tử, Einstein); sách có nhắc qua các chủ đề này.
  * Câu trượt top 10 duy nhất: TH-02 "Theo triết học Mác–Lênin, triết học là gì?" (đáp án trang 8, hệ thống trả trang 44–45).
  * **Nhận định:** hệ thống gần như luôn tìm thấy nguồn đúng (97% trong top 5), nhưng khoảng 1/5 câu có nguồn đúng không đứng đầu. Đây là căn cứ cho rerank ở Capstone 2.
* **Kết quả test thật:** pytest **149 passed** (thêm `test_retrieval_eval.py`, `test_grading_eval.py`); PHPUnit **200 tests / 1297 assertions OK** (thêm `ExportLearningObjectsCommandTest`).
* **Ghi chép hỏi đáp** (không nằm trong git): `sample_document/Hỏi đáp 2411 - Dataset Groundtruth.md` (12 câu, kèm cách chạy script).
* **Chưa làm:**
  * Duyệt `vat-ly-thien-van.csv`, và câu KT-15 cùng 10 câu lạc đề của Kinh tế vi mô.
  * Bài 2: tạo bộ học liệu cần chấm (3 giáo trình × 4 loại), xuất phiếu, Vương và Khoa chấm, tổng hợp.
  * Deploy lên VPS vẫn chờ nhóm mua máy.

### Phiên làm việc 33 — Ngày 03/12/2026 (Kích hoạt tài khoản qua email)
* **Lý do:** trước đây đăng ký xong là đăng nhập được ngay, thư gửi đi chỉ là thư chào mừng. Ai cũng tạo được tài khoản bằng email không phải của mình.
* **Đã làm** (nhánh `feat/email-verification`):
  * Migration `2026_12_03_000036_add_email_verified_at_to_users`: thêm cột `users.email_verified_at`, **đánh dấu mọi tài khoản đang có là đã xác minh** để không ai bị khóa.
  * `User::booted()`: tài khoản tạo bằng seeder, admin hoặc test tự được coi là đã xác minh. Chỉ `register` truyền `null`, nên chỉ tài khoản tự đăng ký phải kích hoạt.
  * `WelcomeMail` nay là thư kích hoạt. Link ký số tương đối (`URL::temporarySignedRoute(..., false)`), hạn 24 giờ, đi qua frontend (`FRONTEND_URL/api/auth/verify-email/{id}?...`), nên dùng được cả trên máy dev và sau khi deploy.
  * `GET /api/auth/verify-email/{user}`: kiểm tra chữ ký, đánh dấu đã xác minh, chuyển về `/login?verified=1` (link sai hoặc hết hạn thì về `?verified=invalid`).
  * `POST /api/auth/verify-email/resend`: gửi lại thư, trả lời giống nhau dù email có tồn tại hay không. Giới hạn 2 lần/phút mỗi email, 30 lần/giờ mỗi IP (`auth-verify-resend`).
  * Đăng nhập khi chưa kích hoạt: HTTP 403, `code: email_unverified`. Trang đăng nhập hiện nút "Gửi lại thư kích hoạt" và thông báo sau khi bấm link. Trang đăng ký không tự chuyển trang nữa mà nhắc mở email.
* **Kiểm tra:**
  * PHPUnit **202 tests / 1314 assertions OK** (thêm `EmailVerificationApiTest`). `npm run build` đạt.
  * Trên stack dev, đi qua nginx `:8080`: đăng ký → đăng nhập bị chặn (403) → link bị sửa thì bị từ chối → link đúng thì kích hoạt → đăng nhập được. Tài khoản demo cũ vẫn đăng nhập bình thường.
  * Đã backup DB trước khi migrate: `backups/flts-before-email-verification-2026-12-03.sql`.
* **Lưu ý:**
  * Máy dev gửi thư **thật** qua Gmail SMTP (`MAIL_*` trong `.env`), không qua Mailpit. Đừng test đăng ký bằng địa chỉ giả.
  * Trên server phải điền SMTP thật trong `.env.production`, nếu không người dùng mới sẽ không bao giờ nhận được link kích hoạt.
* **Chưa làm:** sinh viên vẫn tự chọn được vai trò giảng viên khi đăng ký (có thể thêm bước admin duyệt tài khoản giảng viên).
* **Bổ sung cùng ngày** (nhánh `feat/lecturer-approval`): **Giảng viên tự đăng ký phải được admin duyệt.**
  * Migration `2026_12_03_000037_add_pending_account_status`: `users.account_status` thêm giá trị `pending`. Tài khoản cũ giữ nguyên trạng thái. Rollback chuyển `pending` thành `suspended`, để không ai được mở khóa ngoài ý muốn.
  * Đăng ký với vai trò giảng viên tạo tài khoản `pending`; sinh viên vẫn `active` ngay.
  * Thứ tự kiểm tra khi đăng nhập: bị khóa → chưa kích hoạt email (`email_unverified`) → chờ duyệt (`account_pending`, HTTP 403).
  * Admin: dashboard có dòng "Giảng viên chờ duyệt", bấm vào sẽ mở danh sách tài khoản lọc `?status=pending`. Duyệt bằng cách đổi trạng thái sang "Hoạt động", thao tác này được ghi vào lịch sử quản trị.
  * Tài khoản đang chờ duyệt vẫn yêu cầu đặt lại mật khẩu và gửi lại thư kích hoạt được (chỉ tài khoản bị khóa mới bị chặn).
  * Kiểm tra: PHPUnit **204 tests / 1329 assertions OK trên MySQL 8.4**, trên SQLite các nhóm test liên quan đạt; `npm run build` đạt. Trên stack dev, qua `:8080`: giảng viên chờ duyệt bị chặn (403 `account_pending`) → dashboard đếm 1 → danh sách lọc thấy đúng tài khoản → admin duyệt → đăng nhập được. Tài khoản thử đã được xóa. Backup trước khi migrate: `backups/flts-before-lecturer-approval-2026-12-03.sql`.
* **Bổ sung tiếp** (nhánh `feat/lecturer-approved-mail`): admin chuyển giảng viên từ Chờ duyệt sang Hoạt động thì hệ thống gửi `LecturerApprovedMail` ("Tài khoản giảng viên FLTS đã được duyệt", kèm link đăng nhập).
  * Mở khóa tài khoản bị tạm khóa không gửi thư.
  * Thư gửi sau transaction, lỗi gửi thư chỉ ghi log.
  * PHPUnit 204 tests / 1334 assertions OK (SQLite). Thư được render thử trong container dev, không gửi thật.
  * Không có migration.
