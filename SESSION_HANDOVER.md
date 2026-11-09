# FLTS — Project State & AI Agent Handover Master Document

> **LƯU Ý DÀNH CHO CÁC AGENT AI (Antigravity, Codex, Claude, ChatGPT...):**
> 1. Đọc kỹ tài liệu này trước khi thực hiện bất kỳ yêu cầu nào từ User.
> 2. **Chế độ làm việc hiện tại:** Tập trung hoàn thiện hồ sơ tài liệu (Document Ver 1.0) cho buổi **Midterm Capstone 1**. Tuyệt đối **KHÔNG** tự ý chỉnh sửa, can thiệp mã nguồn, database hay cấu hình hệ thống đang hoạt động ổn định.
> 3. **Quy trình xuất bản tài liệu:** Mọi tài liệu soạn thảo mới bắt buộc lưu trữ bản thảo (draft) tại thư mục `sample_document/`. Chỉ sau khi User (anh Trương Công Triều Nguyên) kiểm tra và xác nhận đồng ý chính thức, tài liệu mới được đưa vào thư mục `docs/`.
> 4. **QUY TẮC NHÁNH VÀ PULL REQUEST (BẮT BUỘC):** Tuyệt đối **KHÔNG ĐƯỢC** tự ý push thẳng vào nhánh `main` và **KHÔNG ĐƯỢC** tự ý merge. Mọi công việc/thay đổi bắt buộc phải tạo một nhánh mới (ví dụ: `docs/<tên-nhiệm-vụ>`, `feat/<tên-tính-năng>`), commit rõ ràng theo Conventional Commits, và chỉ push nhánh đó lên GitHub (`git push -u origin <tên-nhánh>`). Sau đó thông báo để User (anh Triều Nguyên) tự tay tạo Pull Request, review và merge trên GitHub.
> 5. **Cập nhật sau mỗi phiên làm việc:** Bất kỳ Agent AI nào kết thúc một phiên làm việc đều phải cập nhật lại mục **"Nhật ký phiên làm việc"** và **"Trạng thái tài liệu"** trong file này trước khi bàn giao.

---

## 1. Định danh Dự án (Project Identity)
* **Đề tài:** **FLTS: A RAG-Based Learning Content Generation Platform for Flipped Learning** *(Hệ thống tạo học liệu hỗ trợ mô hình Lớp học đảo ngược dựa trên RAG)*.
* **Mã lớp / Đồ án:** **C1SE.32** — Capstone Project 1, học phần **CMU-SE 450**, Viện Đào tạo Quốc tế (International School), **Đại học Duy Tân (DTU)**.
* **Thời gian thực hiện:** 03/09/2026 – 05/12/2026.
* **Mốc kiểm tra hiện tại:** **Midterm Evaluation (Bảo vệ giữa kỳ)**.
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
  4. `queue-worker` (Laravel database worker xử lý tài liệu, timeout 600s)
  5. `generation-worker` (Laravel database worker xử lý sinh học liệu, timeout 1800s)
  6. `chroma` (ChromaDB v0.5.23, port 8002/8000)
  7. `mailpit` (Mailpit SMTP, port 8025/1025)
  8. `web` (Vue 3 + Vite, Nginx reverse proxy, port 8080)
* **Tính năng thực tế đã vận hành:**
  * Ingestion 2 tầng tin cậy: Checkpoint qua Chroma staging collection, exponential backoff chống 429 rate limit.
  * Sinh học liệu 2 chế độ: Topic RAG (Neighbouring expansion) và Whole-document (Map-Reduce mini-outlines, cache SQLite).
  * 4 loại học liệu hoàn chỉnh: Quiz (hẹn giờ cưỡng chế backend), Flashcard (thuật toán FSRS, Test Mode trắc nghiệm), Mindmap (Progressive Viewer), Slides (Interactive Slide Player kèm Speaker notes).
  * Quản trị & Đo lường: Admin Control Center, Audit Log, Student Learning Workspace & Lecturer Analytics Drill-down, KaTeX math normalization.
* **Độ bao phủ kiểm thử** (đếm từ source ngày 06/11/2026, chưa chạy lại; stack Docker không chạy lúc đếm nên chưa có số assertions mới):
  * Backend API: **67 test method PHPUnit** trong `backend/tests/Feature` (12 file).
  * AI Service: **61 hàm `test_` Pytest** trong `ai-service/tests` (lần chạy gần nhất có ghi nhận: 61/61 pass ngày 04/11/2026, xem Phiên làm việc 02).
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

### Phiên làm việc 01 — Ngày 03/11/2026
* **Người thực hiện:** Antigravity AI & Trương Công Triều Nguyên.
* **Nội dung hoàn thành:**
  * [x] Đọc và rà soát toàn bộ dự án FLTS (Codebase, CSDL, RAG Pipeline, Docs tham chiếu).
  * [x] Thống nhất và thiết lập ma trận phân vai Team 4 người (Triều Nguyên - Minh Khoa - Khánh Hưng - Trung Vương).
  * [x] Thiết kế hệ thống quản lý Jira chuẩn mực cho 4 người (7 Epics, quy tắc Story Points, Workflow, Sub-task).
  * [x] Khởi tạo thư mục `sample_document/` và đưa `TemplateDocument.docx` vào lưu trữ.
  * [x] Tạo file master handover `SESSION_HANDOVER.md` để đảm bảo ngữ cảnh cho mọi Agent AI tiếp theo.
  * [x] Cập nhật `.gitignore` loại bỏ file Word lock tạm thời và file gốc trùng lặp.
* **Trạng thái tài liệu:**
  * Đang chuẩn bị triển khai bộ tài liệu Midterm theo yêu cầu tiếp theo của User.
* **Kế hoạch phiên tiếp theo:**
  * Lắng nghe chỉ đạo của anh Triều Nguyên để bắt đầu soạn thảo tài liệu cụ thể đầu tiên (ví dụ: Product Backlog, User Story Document Ver 1.0, Project Plan Ver 1.0, hoặc Architecture Design Document) vào thư mục `sample_document/`.

### Phiên làm việc 02 — Ngày 04/11/2026
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên (theo yêu cầu trực tiếp của anh Triều Nguyên).
* **Nhánh:** `refactor/split-ai-service-modules` (chỉ push nhánh; anh Triều Nguyên tự tạo PR và merge).
* **Nội dung hoàn thành:**
  * [x] Tách `ai-service/main.py` (~2.300 dòng) thành package `ai-service/app/`: `config`, `security`, `schemas/`, `services/` (gemini, vector_store, retrieval, ingestion, grounding, citations, fsrs), `generators/` (evidence, quiz, flashcard, mindmap, slides, document_outline, mindmap_structure, quality), `routers/` (system, documents, retrieval, learning_objects, fsrs). `main.py` chỉ còn tạo app và gắn router; lệnh `uvicorn main:app` và Dockerfile giữ nguyên.
  * [x] Không đổi hành vi: OpenAPI (15 endpoint, path/method/schema) khớp 100% với bản cũ; cache key SQLite giữ nguyên công thức nên cache Mindmap trong volume `ai_cache` vẫn dùng được; tên collection Chroma, model embedding/generation và đường dẫn cache không đổi; không có migration MySQL.
  * [x] Cập nhật test để monkeypatch đúng module mới (không đổi assertion). Pytest: 61/61 pass (kể cả test tích hợp chạy với Chroma tạm, không dùng volume thật). Pyflakes sạch. Build image và smoke test `/health` + kiểm tra 401 khi thiếu token đều đạt.
* **Trạng thái tài liệu:**
  * Không thay đổi tài liệu trong `docs/`. `docs/CODEBASE_GUIDE_VI.md` còn hướng dẫn đọc `ai-service/main.py` như file chứa toàn bộ logic, nên cần cập nhật sang cấu trúc `app/` khi anh Triều Nguyên duyệt.
* **Lưu ý triển khai:** Sau khi merge và pull, chỉ cần `docker compose up -d --build ai`. Không dùng `docker compose down -v` để tránh xóa volume dữ liệu.
* **Bổ sung cùng ngày (sau khi PR #30 được merge):**
  * [x] Đã pull `main` và chạy `docker compose up -d --build ai`; container `ai` healthy. Đối chiếu trước/sau: Chroma 1736 vector, cache 103 dòng, MySQL không đổi; Laravel gọi ai-service bằng token trả 200.
  * [x] Theo cho phép của anh Triều Nguyên, cập nhật `docs/CODEBASE_GUIDE_VI.md` cho khớp source hiện tại (8 container, cây thư mục, bảng DB, danh sách "chưa có", FAQ, đường đọc code theo cấu trúc `ai-service/app/`, thêm mục 20). Nhánh `docs/update-codebase-guide`.
  * Quy ước mới: commit/PR trên repo không gắn nhãn hay dòng `Co-Authored-By` của AI; chỉ hiển thị tác giả là user.

### Phiên làm việc 03 — Ngày 05/11/2026
* **Người thực hiện:** Claude Code & User.
* **Nhánh:** `docs/jira-product-backlog` (chưa push; chờ anh Triều Nguyên duyệt các quyết định).
* **Nội dung hoàn thành:**
  * [x] Rà soát Proposal v1.1, Project Plan v1.0, User Story v1.1, Sprint 1/2 xlsx và đối chiếu với git và các file evidence để xác định trạng thái thật của PB01–PB42. PB22 (Re-ranking) và PB40–PB42 (Research) chưa làm; các PB còn lại đã có code.
  * [x] Đề xuất cách xử lý 6 điểm lệch: sprint theo kế hoạch kèm ngày thực tế; 9 Epic (thêm EP08 Research, EP09 QA/Docs/Release); SP cho Story và giờ cho Sub-task; assignee lấy theo xlsx và ma trận vai trò (nhóm cần rà lại); phạm vi bổ sung PB43–PB61; sub-task S3/S4 dựng từ Project Plan 8.1.
  * [x] Tạo bản nháp import Jira tại `sample_document/jira/`: `FLTS_Jira_Import.csv` (309 issue), `FLTS_Jira_Import_TEST.csv`, `FLTS_Jira_Backlog_Review.xlsx`, `JIRA_IMPORT_GUIDE.md`, và script sinh lại `build_jira_import.py`.
* **Trạng thái tài liệu:**
  * Bản nháp Jira chờ duyệt; chưa đưa vào `docs/`. Product Backlog / User Story cần bản v1.2 để bổ sung PB43–PB61 và cập nhật PB22.
  * [x] Jira site `shellingofficial.atlassian.net`, space key `FLTS`; đã import thử, sau đó import bản 309 issue (bản cũ, sẽ được thay bằng bản mới).
  * [x] Tạo bản nháp `sample_document/C1SE32_FLTS_Sprint3_Capstone.xlsx` và `..._Sprint4_Capstone.xlsx` theo mẫu Sprint 2, bám Project Plan 8.1 (mỗi sprint 128h), sheet Actual để trống.
  * [x] Sinh lại CSV (288 issue): sub-task Sprint 1–4 lấy từ 4 Sprint xlsx; thêm Start/Due date theo lịch kế hoạch; việc ngoài Plan 8.1 (PB22, Midterm docs…) chuyển về Backlog với label `out-of-plan`.
  * [x] Phân rã chi tiết Sprint 3 (48 task) và Sprint 4 (44 task), giữ tổng giờ từng nhóm của Plan 8.1; sửa vị trí ô vàng On Time (ngày đầu tiên giờ còn lại = 0). Phát hiện bản gốc Sprint 2 trong `docs/reference/` lệch màu 28/35 dòng → bản sửa màu ở `sample_document/C1SE32_FLTS_Sprint2_Capstone.xlsx`, chờ duyệt. CSV hiện 329 issue.
  * [x] Cân tải thành viên cho cả 4 sprint (Nguyên khoảng 35h, các bạn khoảng 31h): đổi người phụ trách 16 task đúng vai trò; Sprint 2 thay cột Estimate ghi cứng 32h bằng công thức. Bản Sprint 1/2 điều chỉnh nằm ở `sample_document/` (chưa sửa `docs/reference/`); CSV Jira đọc từ các bản này. Sửa công thức Actual theo thành viên của Sprint 3/4.
  * [x] Đối chiếu 4 Sprint xlsx (do anh Triều Nguyên đưa vào `docs/reference/C1SE32_FLTS_Sprint{1..4}.xlsx`) với Project Plan v1.0 và xử lý các điểm lệch: PB22 → Sprint 4, PB29 và PB42 có task, demo Midterm trước 27/10, phân bổ 35/31/31/31h; tạo bản nháp `sample_document/C1SE32-Project Plan_FLTS_ver1.1.docx`. Bản Sprint 3/4 mới (Actual để trống) nằm trong `sample_document/`, cần anh chép vào `docs/reference/`. Lưu ý: sheet Actual hiện có trong `docs/reference` trùng với dữ liệu giả lập minh họa, cần thay bằng số liệu thật.
  * [x] Anh Triều Nguyên cập nhật thủ công 4 file `docs/reference/C1SE32_FLTS_Sprint{1..4}.xlsx` (có carry-over: PB14 từ S1 sang S2, PB42 từ S4 sang QA). Theo cho phép trong phiên, đã phát hành **`docs/reference/C1SE32-Project Plan_FLTS_ver1.1.docx`** (thay v1.0): bìa và Revision History v1.1; bảng 4.1 theo mapping US v1.1, PB22 → Sprint 4; bảng 4.2 liệt kê PB theo sprint; bảng 8.1 dựng lại task S1–S4 từ Sprint xlsx (PB, người phụ trách, giờ, ngày kế hoạch) kèm 2 dòng carry-over; tổng vẫn 860h (Nguyên 228h, Khoa 211h, Hưng 209h, Vương 212h); mục lục đã cập nhật. Script: `sample_document/jira/build_project_plan_v11.py`.
  * Chưa làm Jira: chờ anh Triều Nguyên duyệt toàn bộ và trao đổi thêm thông tin trước khi import.
* **Kế hoạch phiên tiếp theo:**
  * Xóa 309 issue cũ trên Jira, import bản 329 issue (map thêm Start date / Due date), rồi Start/Complete các sprint theo `sample_document/jira/JIRA_IMPORT_GUIDE.md`.
  * Push nhánh sau khi anh Triều Nguyên duyệt. Tiếp theo: Product Backlog / User Story v1.2 (bổ sung PB43–PB61, cập nhật PB22).

### Phiên làm việc 04 — Ngày 06/11/2026
* **Người thực hiện:** Claude Code & User (anh Triều Nguyên cho phép sửa trực tiếp các file bên dưới).
* **Nhánh:** `docs/fix-outdated-stack-facts` (chỉ push nhánh; anh Triều Nguyên tự tạo PR và merge).
* **Nội dung hoàn thành:** sửa các tài liệu mô tả sai so với source, đối chiếu với `docs/CODEBASE_GUIDE_VI.md` và kiểm tra lại trên code (`backend/composer.json`, `backend/Dockerfile`, `AuthController`, `AuthenticateToken`, `frontend/package.json`, `ai-service/requirements.txt`, `rag_pipeline.py`, `app/config.py`, `routes/api.php`). Không sửa code.
  * [x] `SESSION_HANDOVER.md`: mục 2 bỏ "Pinia Store" (store `reactive()` tự viết) và "PyMuPDF" (pypdf/python-docx/antiword); mục 4 sửa Laravel 12, PHP 8.4, ghi rõ cơ chế token; số test đếm từ source ngày 06/11/2026 (67 PHPUnit, 61 Pytest), chưa chạy lại vì stack Docker không chạy. Không đổi phân công người.
  * [x] `docs/PROJECT_PROGRESS.md`: thêm ghi chú đầu file (snapshot 10/10/2026, trạng thái hiện tại xem README và CODEBASE_GUIDE_VI); sửa bảng công nghệ và các dòng Laravel 11, Sanctum, JWT, PyMuPDF, Gemini 2.5. Các số liệu test/vector của ngày 10/10 giữ nguyên.
  * [x] `README.md`: PB32 Regenerate/restore version đã có code; mục Cấu trúc mô tả phạm vi hiện tại của `backend/` và `ai-service/`; đoạn Sprint 2 nói rõ phần còn thiếu thật là PB22 Re-ranking, không tuyên bố Sprint/MVP hoàn thành.
  * [x] `PROJECT_CONTEXT.md`: mục 7 cập nhật model runtime (`gemini-embedding-2`, `gemini-3.5-flash-lite`) và giữ câu về lựa chọn ngày 02/10; mục 21 giữ nguyên hai dòng cũ, chỉ thêm ghi chú "đã thay thế tại runtime".
* **Cố ý không sửa:** các mục nhật ký có ngày trong `PROJECT_CONTEXT.md` (mục 19, 24 trở đi), các Phiên làm việc 01–03 ở trên, `AntigravityTask.md`, `docs/SPRINT_2_EXECUTION_PLAN.md`, `docs/SPRINT_2_E2E_EVIDENCE.md`, `docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md`, `docs/LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md`, `docs/reference/`, `sample_document/` (file `TemplateDocument.docx` đang sửa dở không được stage).
* **Bổ sung lần 2 (anh Triều Nguyên cho phép sửa các điểm phát hiện thêm):**
  * [x] `docs/CODEBASE_GUIDE_VI.md` dòng 11: `Laravel 12/PHP 8.2` → `PHP 8.4` theo image `php:8.4-cli` (`composer.json` chỉ yêu cầu `^8.2`).
  * [x] `PROJECT_CONTEXT.md` mục 21: giữ "Exact parsing libraries" trong danh sách TBD, thêm ghi chú đã chốt trong code (pypdf/python-docx/antiword).
  * [x] `docs/PROJECT_PROGRESS.md` mục 6: ghi chú `main.py` đã tách sang package `app/` từ 04/11/2026. Các con số 22/36 test, 14 views và dòng về prompt trong `main.py` ở mục 3 giữ nguyên vì là snapshot 10/10.

### Phiên làm việc 05 — Ngày 06/11/2026
* **Người thực hiện:** Claude Code & User (theo yêu cầu sửa lỗi cụ thể của anh Triều Nguyên).
* **Nhánh:** `fix/background-tasks-and-regenerate-depth` (chỉ push nhánh; anh Triều Nguyên tự tạo PR và merge).
* **Lỗi đã sửa:**
  * [x] `BackgroundTaskController`: run tài liệu `queued` giờ được tính là đang chạy (`queued`/`processing`, giữ `pending` để tương thích) nên `active_count`, tốc độ poll 3.5s và toast chuyển trạng thái hoạt động đúng.
  * [x] `BackgroundTaskController`: nhãn giai đoạn theo đúng stage pipeline ghi (`queued`, `extracting`, `persisting`, `completed`, `failed`), bỏ các key không tồn tại (`extraction`, `cleaning`, `chunking`, `embedding`, `indexing`).
  * [x] `frontend/src/stores/backgroundTasks.js` `retryTask`: mọi type `*_generation` (kể cả Mindmap/Slide) gọi `retryGenerationTask`; type không xác định báo lỗi thay vì báo thành công.
  * [x] `LearningObjectController::regenerate`: depth Mindmap `max:4` → `max:5`, khớp tạo mới và FastAPI.
* **Kiểm thử:** thêm 2 test PHPUnit (run `queued` tính vào `active_count` với nhãn tiếng Việt; regenerate Mindmap depth 5 trả 202, depth 6 trả 422). Đã xác nhận 2 test này fail trên code cũ. Toàn bộ: **69 tests, 517 assertions, OK**. `npm run build` thành công (chỉ có cảnh báo chunk > 500 kB đã có từ trước).
  * Cách chạy: container `api` đang chạy dùng code đóng gói trong image (không mount source) và env MySQL, nên PHPUnit được chạy ở container tạm từ image `flts-api` với `--network none`, mount `backend/` hiện tại, override entrypoint để không chạy migrate. Không đụng MySQL/Chroma/volume thật.
* **Lưu ý triển khai:** sau khi merge cần `docker compose up -d --build api queue-worker generation-worker web` để image nhận code mới. Không dùng `docker compose down -v`.

### Phiên làm việc 06 — Ngày 06–07/11/2026
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên. Commit đứng tên Lê Thế Khánh Hưng (task UX/UI của Hưng do anh Triều Nguyên hoàn thành thay).
* **Nhánh:** `refactor/frontend-ui-ux` (chỉ push nhánh; anh Triều Nguyên tự tạo PR và merge bằng "Create a merge commit").
* **Nội dung hoàn thành:**
  * [x] Áp dụng các quy tắc phù hợp với web app từ taste-skill (bản 2.5 thiên về landing page nên chỉ lấy phần hệ thống: một màu nhấn, một bộ nút, một kiểu card, thang bo góc, trạng thái loading/trống/lỗi, chuyển động nhẹ, tôn trọng reduced-motion).
  * [x] `fix(frontend)`: `createRequestId()` thay `crypto.randomUUID()` (hàm này không có khi mở FLTS qua IP LAN không HTTPS, làm hỏng Flashcard/Mindmap/Slide của sinh viên và các request tạo học liệu).
  * [x] Design tokens sáng/tối thay biến `--cds-*` và 129 mã màu viết cứng; viết lại `main.css` giữ nguyên toàn bộ tên class; font Be Vietnam Pro đóng gói qua `@fontsource` (chạy offline); icon `@phosphor-icons/vue`; dark mode lưu ở key `flts_theme` (tách khỏi `flts_token`/`flts_user`).
  * [x] App shell: sidebar dạng ngăn kéo trên mobile, nút đổi giao diện sáng/tối, bỏ logo trùng; chỉnh màn hình Lecturer, Student, Admin, Auth; câu hỏi trong trang sửa Quiz thu gọn được bằng `<details>`; bảng tài khoản Admin thành thẻ trên mobile.
  * [x] Sửa lỗi bảng Tác vụ nền bị cắt (do `backdrop-filter` của topbar, phát sinh trong chính đợt này, anh Triều Nguyên phát hiện).
* **Kiểm thử:**
  * Chốt chặn: `git diff` trên `frontend/src/router`, `stores`, `services` rỗng sau mọi giai đoạn (ngoại trừ commit `fix` đổi `crypto.randomUUID`). `npm run build` thành công.
  * Chụp màn hình tự động (Playwright, chặn mọi request ghi): 23 trang × 1440/768/375 sáng + 1440 tối; không tràn ngang, không chuyển hướng sai, không lỗi console ngoài các request ghi bị chặn có chủ đích.
  * Kịch bản thao tác thật 15/15 pass: đăng nhập 3 vai trò, tạo/xóa khóa học, đọc mã ghi danh, sinh viên tham gia bằng mã, làm và nộp Quiz, đăng ký tài khoản, Admin tạm khóa/kích hoạt lại, audit log, đổi theme giữ phiên, menu mobile, đăng xuất.
  * Dữ liệu test (3 lượt Quiz, 6 learning events, 3 audit log, 2 tài khoản `ui.test.*`) đã xóa; số bản ghi các bảng liên quan khớp mốc trước khi test.
* **Lưu ý:** mỗi tài khoản chỉ giữ một token, nên khi chạy test bằng tài khoản seed, phiên đăng nhập của người khác với cùng tài khoản sẽ bị đăng xuất. Sau khi merge chỉ cần `docker compose up -d --build web`.
* **Việc còn lại:** chưa có test tự động cho frontend trong repo (kịch bản Playwright mới nằm ngoài repo); có thể đưa vào CI ở đợt sau nếu nhóm muốn.

### Phiên làm việc 07 — Ngày 09/11/2026 (Session S1/8: chặn chủ đề lạc đề)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên. Commit đứng tên Trương Công Triều Nguyên <Shellingofficial@gmail.com>.
* **Nhánh:** `fix/off-topic-topic-guard` (chỉ push nhánh; anh Triều Nguyên tự tạo PR và merge).
* **Xác minh nguyên nhân trên source (đúng cả 4 điểm):**
  * Chroma dùng không gian cosine nên điểm `1/(1+d)` < 0.45 chỉ xảy ra khi cosine < −0.22; đo thật: 0/21 chủ đề lạc đề bị chặn (điểm cũ của chúng 0.64–0.68).
  * Giao diện chỉ khóa nút khi `insufficient`; `limited` vẫn cho tạo.
  * Schema draft bắt Gemini trả đủ N item, không có đường từ chối.
  * Laravel không kiểm tra nguồn khi tạo/Regenerate/Retry; `document_collection_matches` gán cứng điểm 1.0 nên chế độ toàn tài liệu luôn "phù hợp".
* **Nội dung hoàn thành:**
  * [x] Lớp 1 (`ai-service/app/services/topic_guard.py`): ngưỡng cosine hiệu chỉnh + Gemini phán xét `topic_supported: none|partial|full` kèm lý do tiếng Việt. Source preview thêm `topic_supported`, `topic_reason`, `topic_check`, `similarity` (giữ nguyên field cũ). `none` → `insufficient`, `partial` → `limited`. Khi Gemini không trả lời được (429/503) thì báo lỗi, không cho qua.
  * [x] Lớp 2: draft Quiz/Flashcard/Slide/Mindmap có `topic_supported` (bắt buộc trong schema gửi Gemini); Gemini từ chối → `NO_GROUNDED_CONTEXT` trước bước sửa citation. Generation chạy ngưỡng vector trước mọi lời gọi Gemini; chế độ toàn tài liệu kiểm tra chủ đề trước bước map. `MindmapPathDraft` giữ nguyên để cache map-stage trong `ai_cache` vẫn dùng được.
  * [x] Lớp 3: bộ chủ đề `ai-service/evaluation/topic_guard_set.json` (21 đúng, 21 lạc đề trên 5 tài liệu thật, kèm nhóm ngoài phạm vi đã xử lý, nhãn chung), script `calibrate_topic_guard.py`, kết quả `evaluation/results/topic_guard_calibration_2026-11-09.json`.
  * [x] Backend `App\Services\TopicGuard`: tạo mới, Regenerate, Retry đều phải qua kiểm tra; dùng lại kết quả "Kiểm tra nguồn" (cache 30 phút) hoặc tự gọi FastAPI; trả 422 `TOPIC_NOT_IN_SOURCE` kèm lý do tiếng Việt; không kiểm tra được thì 503/429.
  * [x] Bỏ điểm 1.0 gán cứng: mẫu đại diện toàn tài liệu được tính cosine thật với chủ đề.
  * [x] Giao diện: hiển thị "Chủ đề trong tài liệu: Có / Một phần / Không có", độ tương đồng cosine, sửa câu "không gọi Gemini".
* **Hiệu chỉnh (gemini-embedding-2, top_k 8, 09/11/2026):**
  * Cosine cao nhất: chủ đề đúng 0.5296–0.7722, lạc đề 0.4382–0.5341 → hai khoảng chồng nhau, vector không tự tách được; Gemini là bên quyết định.
  * Chọn `TOPIC_MIN_SIMILARITY = 0.48` (giữ biên ≈0.05 dưới chủ đề đúng thấp nhất; riêng ngưỡng này chặn 9/21 lạc đề mà không tốn lời gọi Gemini); nhãn "phù hợp cao" từ 0.60.
  * Kết quả cả hệ thống (ngưỡng + Gemini), cả chế độ chủ đề và toàn tài liệu: chặn 21/21 lạc đề, chặn nhầm 0/21 chủ đề đúng (4/21 bị đánh "một phần" ở chế độ chủ đề, vẫn cho tạo). Ngoài phạm vi đã xử lý: chặn 2/3. Nhãn chung ở chế độ toàn tài liệu: cho qua 15/20 (bị chặn: "Homework 1" ở 4/5 môn, "Chương 1" ở Toán rời rạc).
  * Lưu ý: bộ hiệu chỉnh cũng là bộ đánh giá (chưa có tập giữ riêng); S3 nên đo trên bộ mới.
* **Kiểm thử (chạy thật):**
  * Pytest: **83 passed** (61 cũ + 22 mới), kể cả test Chroma tích hợp chạy với container Chroma tạm (đã xóa sau khi chạy).
  * PHPUnit: **OK (82 tests, 605 assertions)** (69 cũ + 13 mới). 12/13 test mới fail khi chạy với controller cũ (test "partial vẫn cho tạo" pass ở cả hai, đúng kỳ vọng).
  * `npm run build` thành công (chỉ có cảnh báo chunk > 500 kB đã có từ trước).
  * Đã rebuild `ai api queue-worker generation-worker web`. Kiểm tra thủ công qua `localhost:8080/api` (đúng đường giao diện gọi): gọi API trực tiếp Quiz/Slides với "Bố mày là siêu nhân", "Công thức nấu ăn ngon" → 422 kèm lý do tiếng Việt; Kiểm tra nguồn (chủ đề và toàn tài liệu) → `insufficient`; Regenerate #34 → 422; chủ đề đúng "Mối quan hệ giữa vật chất và ý thức" tạo Quiz hoàn tất (3 câu), sau đó đã xóa. Số bản ghi learning object/run/version, cache (103) và vector (1777) khớp trước khi kiểm tra. Chưa bấm thử trên trình duyệt (máy không có Playwright).
* **Lỗi/điểm khác phát hiện, chưa sửa:**
  * Tài liệu Lịch sử Đảng (HIS 361) mới được xử lý trang 1–25 (41 đoạn) nên các chủ đề sau Chương 1 nay bị từ chối đúng; cần xử lý lại toàn bộ tài liệu.
  * Flashcard #9 "Ôn tập Quan hệ và Hàm" (Toán rời rạc, đã xuất bản): giáo trình không có chương này, nên rà lại. Học liệu lạc đề tạo trước bản sửa không được đánh dấu lại.
  * `LearningObjectSourcePreviewController` bắt `\RuntimeException` nhưng không bắt `ConnectionException` (AI service tắt → 500 thay vì 503); thông báo lỗi ở đó còn tiếng Anh.
  * Free tier Gemini flash-lite giới hạn 15 request/phút; mỗi lần Kiểm tra nguồn nay tốn thêm 1 lời gọi (trừ khi bị chặn bởi ngưỡng vector).
  * Gemini đôi khi khuyên "chọn tài liệu chuyên ngành ẩm thực"; khi chủ đề bị đánh "một phần" thì thông báo `limited` vẫn gợi ý số mục theo số đoạn (ví dụ 12 dù chỉ yêu cầu 3).
  * `docs/CODEBASE_GUIDE_VI.md` mục 20 chưa có `topic_guard.py`.
* **Lưu ý triển khai:** sau khi merge cần `docker compose up -d --build ai api queue-worker generation-worker web`. Có thể chỉnh `TOPIC_MIN_SIMILARITY`, `TOPIC_HIGH_SIMILARITY`, `TOPIC_JUDGE_ENABLED` bằng biến môi trường của `ai` (chưa thêm vào docker-compose). Không dùng `docker compose down -v`.
