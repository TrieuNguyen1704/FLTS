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
* **Giai đoạn hiện tại:** Sau Midterm Evaluation; đang làm các session cải thiện. Đã xong S1 (chặn chủ đề lạc đề, PR #38) và H1 (hierarchical chunking, PR #40, sửa outline PR #41). Đã merge S2 (rate limit và bảo mật nhập liệu, PR #45) và S5 (dọn nợ kỹ thuật, PR #46). C1 (Lớp học phần: dữ liệu và API) đã merge (PR #47) và đã rebuild. C2 (học liệu, phân quyền, analytics theo lớp) đã merge (PR #48). C3 (giao diện lớp học phần) đã merge (PR #49). C4 (PR #51) và sửa `AppModal` (PR #50) đã merge. Bản sửa lỗi xóa khóa học trên MySQL đã merge (PR #52); Epic Lớp học phần hoàn tất. Nhận diện thương hiệu đã merge (PR #53). UX1 (Phiên 20) và S7+8a (Phiên 21) đã merge (PR #54); sửa chữ "HÌNH" trên mindmap đã merge (PR #55). UX2 (trang tài khoản, nút "Xử lý lại", breadcrumb, timeout 1200 giây; Phiên 22) đã merge (PR #56, #57). S8b (OCR cho trang PDF không có lớp chữ; Phiên 23) đã merge (PR #59). Tiếp theo: S3a (bộ đánh giá), rồi S3b (token và chi phí). Song song: upload Triết học, Kinh tế vi mô và hiệu chỉnh TopicGuard.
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
* **Độ bao phủ kiểm thử** (chạy thật ngày 13/11/2026, xem Phiên 20–22):
  * Backend API: **190 tests, 1161 assertions PHPUnit**, OK (22 file feature test; Phiên 20 đã chạy cả MySQL 8.4).
  * AI Service: **127 test Pytest** pass (15/11/2026, Phiên 24).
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

### Phiên làm việc 08 — Ngày 10/11/2026 (Gemini trả phí, lỗi ingest và cấu trúc tài liệu)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên. Hai commit sửa lỗi đứng tên Đặng Trung Vương <dangtrungvuong2020@gmail.com> (giao việc cho Vương).
* **Nhánh và PR (đã merge vào `main`):** `fix/document-section-title-overflow` (PR #36), `fix/heading-detection-false-positives` (PR #37). PR #38 (`fix/off-topic-topic-guard`, Phiên 07) cũng merge cùng ngày; dòng import trong `document_outline.py` bị conflict và đã được ghép đúng (`topic_guard` + `CHAPTER_HEADING`).
* **Gemini API chuyển sang trả phí (Tier 1):**
  * Key mới thuộc FLTS-Project (`...afBQ`, billing account `01C5FE-14E904-5566D1`). Nạp trước 800.000 ₫ credit trong AI Studio nhưng project vẫn ở Free tier vì tài khoản Google Cloud còn ở free trial và thẻ Visa ••7743 bị ngân hàng từ chối. Lỗi đo được: `embed_content_free_tier_requests`, giới hạn 100 lượt embed/phút (mỗi chunk tính 1 lượt).
  * Cách gỡ: khoản "free trial prepayment" tối thiểu chỉ **150.000 ₫** (con số 2.000.000 ₫ trên trang Postpay là ngưỡng thanh toán, không phải khoản bắt nạp). Trả 150.000 ₫ bằng Visa ••7369 → AI Studio báo cả hai project **Tier 1**. Đã kiểm tra: 4 batch × 40 chunk liên tiếp đều thành công (trước đó batch thứ 3 đã bị 429).
  * Hai ví riêng: 800.000 ₫ (Prepay, trả cho Gemini API) và 150.000 ₫ (Postpay, cho dịch vụ Cloud khác; FLTS không dùng). Không bấm "Request a refund" khoản 150.000 ₫ khi còn dùng tài khoản; được hoàn khi đóng billing account.
  * Việc còn lại: đặt Visa ••7369 làm thẻ chính và xóa ••7743 (banner "issues with your payments account" vẫn còn); có thể đặt ngân sách cảnh báo trong Budgets & caps. Bài hỏi hoàn tiền đã đăng trên `discuss.ai.google.dev` (mục Gemini API) nay không cần nữa, nên đánh dấu đã giải quyết.
* **Lỗi 1 — Ingest giáo trình Triết học thất bại dù embedding xong** (`fix(api)`, PR #36):
  * Nguyên nhân: bộ nhận diện heading coi một đoạn văn dài là tiêu đề; MySQL từ chối khi lưu (`SQLSTATE[22001] Data too long for column 'title'`) nên cả run bị hủy, giao diện chỉ hiện "Processing could not be completed".
  * Sửa `ProcessTeachingDocument`: cắt `title`, `normalized_title`, `section_title` (255) và `source_locator`, `source_start`, `source_end` (160) bằng `mb_substr`, thêm `…` khi bị cắt.
  * Tra cứu `failed_jobs` (24 lần lỗi tới nay): 12 do quota Gemini, 8 do timeout 600 giây, 2 do vượt số lần thử, 1 do HTTP 422, 1 do lỗi tiêu đề này. Từ 21/10 ingest có checkpoint nên timeout/quota không còn làm mất phần đã embed.
* **Lỗi 2 — Mindmap toàn tài liệu Toán rời rạc bị từ chối** (`fix(ai)`, PR #37):
  * Báo lỗi: `LEARNING_OBJECT_QUALITY_INSUFFICIENT` — "the root preserves only 4/17 canonical top-level document sections; at least 14 are required". Gemini giữ đúng 4 chương thật; 13 nhánh còn lại là heading giả.
  * Nguyên nhân trong `rag_pipeline.py`: mọi dòng bắt đầu bằng "phần" (phần tử, phần trăm) hoặc "chương" (chương trình) bị coi là chương; chữ số La Mã khớp cả chữ thường (biến `m`, `c`, `i`); dòng bảng chân trị ("0 1"), công thức, số dài và đề bài bị coi là mục; chân trang "MAI THỊ THANH TRÚC n" thành heading; sau trang MỤC LỤC mọi mục thân sách bị gắn vào chương cuối của mục lục; cấp heading bị nhảy thì mục con thành nhánh gốc.
  * Sửa: từ khóa chương/phần/bài phải kèm số thứ tự (hoặc "Chương nhập môn/mở đầu/tổng quan/kết luận"); La Mã chỉ chữ in hoa; loại công thức, dòng số, đề bài dài hoặc kết thúc bằng `:`/`?`; loại dòng lặp trên ≥30% số trang khỏi cả heading lẫn nội dung chunk; heading thân sách trùng mục lục mở lại đúng nhánh; mục bị nhảy cấp gắn vào heading gần nhất. `document_outline.reliable_root_branches`: khi có chương rõ ràng chỉ bắt buộc giữ các chương, mỗi chương một lần (chọn nhãn đầy đủ hơn), xếp theo số chương.
  * Đo trên văn bản thật của 5 giáo trình (số mục cũ → mới): Toán rời rạc 525 → 127 (4 chương), Triết học 199 → 56, Kinh tế vi mô 405 → 45, Lịch sử Đảng 88 → 42 (giữ "Chương nhập môn"), KTCT Mác-Lênin 127 → 103. Các chương bị loại đều là dòng rác, không mất chương thật nào.
* **Kiểm thử (chạy thật trên `main` sau khi merge cả 3 PR):** Pytest **87 passed** (kể cả test Chroma tích hợp, chạy trong mạng của stack); PHPUnit **OK (83 tests, 621 assertions)**. Test mới gồm: tiêu đề tiếng Việt 580 ký tự (fail trên code cũ: lưu 580 ký tự), các dòng lỗi lấy từ giáo trình thật, chân trang + mục lục, nhảy cấp heading, và thứ tự/khử trùng chương.
* **Trạng thái hệ thống đang chạy:**
  * Hai bản sửa đã được chép thẳng vào container (`ai`, `api`, `queue-worker`, `generation-worker`) trước khi merge; `document_outline.py` trong container được ghép trên bản topic-guard. Code trong container nay khớp `main`, nhưng image vẫn là bản build cũ, nên lần tới chạy `docker compose up -d --build ai api queue-worker generation-worker` để image khớp source. Không dùng `docker compose down -v`.
  * Đã xử lý lại tài liệu Toán rời rạc (document 15, run 37: 112 chunk, 18 giây ở Tier 1, 127 mục, 4 chương). Run được tạo qua đúng `DocumentProcessingController::queueRun` (script PHP tạm, đã xóa) vì endpoint retry chỉ nhận tài liệu `failed`.
  * Dọn branch local: xóa 26 branch đã merge (chỉ ở local, không xóa trên GitHub).
* **Việc còn lại:**
  * Mindmap Toán rời rạc (learning object #42) cần bấm "Thử lại" để xác nhận trên giao diện; slide #41 "Chương 1" vẫn trích dẫn chunk của run cũ.
  * 4 giáo trình còn lại vẫn mang cấu trúc cũ có heading rác cho đến khi được xử lý lại; nên xử lý lại trước khi tạo mindmap toàn tài liệu. Giao diện chưa có nút "Xử lý lại" cho tài liệu đã `processed`.
  * Chunk đầu (trang mục lục) của Toán rời rạc được gắn vào "CHƯƠNG 3" theo heading cuối trong mục lục; vô hại cho mindmap (nhánh đã xếp theo số chương) nhưng có thể làm trích dẫn của chunk đó khó hiểu.
  * Giới hạn 15 request/phút của free tier ghi ở Phiên 07 không còn áp dụng sau khi lên Tier 1.

### Phiên làm việc 09 — Ngày 10–11/11/2026 (Session H1: hierarchical chunking, gộp K1)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên. Commit đứng tên Truong Cong Trieu Nguyen <Shellingofficial@gmail.com>.
* **Nhánh:** `feat/hierarchical-chunking` (chỉ push nhánh; anh Triều Nguyên tự tạo PR và merge).
* **Hiện trạng xác minh lại trên DB (10/11):**
  * Triết học là **document 16** (run 39, course 8), không phải 11.
  * Kinh Tế Vi Mô (12) đã được xử lý lại ở run 38 (45 mục), không còn 405 mục; nhưng vẫn còn heading rác như `QD2 QS1 Q0…`, `AVC AFCQVC FC`, `0 SAC 1 SAC 2 SAC 3`, `MC. Nhưng trong trường hợp này…`.
  * Toán rời rạc (15) ở run 37.
* **Thiết kế đã duyệt** (anh xác nhận ngày 10/11). Tên gọi chính thức: **hierarchical chunking (đoạn con – mục cha – tóm tắt mục)**.
  * **A. Chất lượng cấu trúc:**
    * Lọc từng bookmark rác: link/"Xem:", câu mục tiêu, câu văn dài, bookmark lệch thứ tự trang (giữ dãy trang không giảm dài nhất). Gộp "CHƯƠNG 2" + tên chương.
    * Loại cả cây bookmark khi quá thưa (> 12 trang/bookmark), > 50% tiêu đề là câu văn, phủ < 60% tài liệu hoặc > 20% trang đích lỗi; khi đó dùng `infer_document_outline`. Lưu `bookmark_quality` (quyết định, lý do, số mục bỏ theo lý do).
    * Bộ suy luận: loại nhãn biểu đồ, dòng bìa (chức danh tác giả, dòng mở ngoặc), câu văn bắt đầu bằng "số La Mã" chữ thường; so khớp mục lục với thân sách bỏ qua khoảng trắng.
  * **B. Đoạn con:** khoảng 180 từ (tối đa 240), chồng 30 từ, không vượt ranh giới mục. Mục dưới 80 từ riêng được cắt chung với mục cha. Với bookmark, tiêu đề được định vị trong trang đích.
  * **C. Tóm tắt mục:** từ dưới lên, có ý chính trích dẫn đoạn con. Cache trong `ai_cache` theo nội dung mục. Chạy song song 4 luồng (`SECTION_SUMMARY_CONCURRENCY`).
  * **D. Lưu trữ:**
    * Migration `2026_11_11_000032` chỉ thêm cột (có `down()`).
    * Chroma `node_type = child | section_summary`; vector tóm tắt có id `doc:run:s:<order>`.
  * **E. Truy xuất chủ đề:**
    * Gom kết quả theo mục và trả ngữ cảnh mục cha: ≤ 6.000 ký tự mỗi mục, ≤ 24.000 ký tự tổng.
    * Mỗi nguồn là một đoạn con có `vector_id` thật. Tóm tắt chỉ dùng để chọn mục.
    * Source preview hiển thị "Mục: …".
  * **F. Toàn tài liệu:** dựng dàn ý từ cây tóm tắt, 0 lời gọi map; thiếu tóm tắt thì dùng map-reduce cũ; quality gate giữ nguyên.
  * **G. Cờ:** `CHUNKING_MODE=hierarchical|flat` (đã thêm vào docker-compose; mặc định `hierarchical`).
  * **H. TopicGuard:** độ tương đồng tính trên đoạn con trúng; độ tương đồng với tóm tắt chỉ ghi kèm.
* **Đo trên file gốc** (đọc từ `document_storage`, chỉ đọc, chưa gọi Gemini):

  | Giáo trình | Mục trước → sau | Ghi chú | Chunk phẳng → đoạn con |
  |---|---|---|---|
  | Triết học (16) | 61 bookmark → 42 | Bookmark vẫn được dùng; bỏ 2 link, 15 câu văn, gộp 2 nhãn chương; định vị được 41/42 tiêu đề | 429 → 980 |
  | KTVM (12) | 45 → 40 | 6 chương thật; hết các heading rác kể trên | 115 → 270 |
  | Toán rời rạc (15) | 127 → 112 | Hết mục trùng do lỗi khoảng trắng | 112 → 264 |

  * Mục lớn nhất của Triết học có 18.249 từ ("2. Nội dung của phép biện chứng duy vật" không có bookmark con), nên ngữ cảnh cha phải là cửa sổ có giới hạn.
* **Gọi Gemini thật 1 lần** để kiểm tra prompt/schema tóm tắt (mục KTVM 1.3.3, 669 từ): 2,5 giây, 1.176 token vào, 301 token ra. Tóm tắt bám nội dung mục và ý chính trích dẫn đúng đoạn con.
* **Migration chạy thử trên bản dump:**
  * Dump DB thật lưu tại scratchpad của phiên: `C:/Users/ASUS/AppData/Local/Temp/claude/4e601ab09365567e/4bb68a7d-2d20-4405-8028-bbd5046a7283/scratchpad/backup/flts_mysql_before_h1_migration_test.sql`. Đã import vào MySQL 8.4 tạm (xóa sau khi kiểm tra).
  * `migrate`: 17 bảng đếm trước/sau giống hệt (chỉ `migrations` 31 → 32). `migrate:rollback --step=1` đưa số bản ghi về y hệt bản gốc; `migrate` lại vẫn thành công.
* **Kiểm thử (chạy thật):**
  * Pytest: **102 passed** (87 cũ + 15 mới trong `tests/test_hierarchical_chunking.py`), chạy trong mạng `flts_default`. Collection Chroma tạm `pytest_h1_chunks*` đã xóa sau khi chạy.
  * Test cũ `test_resumable_ingestion` được đặt rõ `CHUNKING_MODE=flat` vì nó kiểm tra đường phẳng.
  * PHPUnit: **OK (84 tests, 634 assertions)**, thêm 1 test lưu cấu trúc phân cấp.
  * `npm run build` thành công (chỉ có cảnh báo chunk > 500 kB đã có từ trước).
* **Chưa làm (chờ merge, rebuild image và anh xác nhận lần cuối):**
  * Bước 7: build lại dữ liệu RAG (sao lưu volume, xóa học liệu cũ, xử lý lại 3 giáo trình).
  * Bước 5: hiệu chỉnh lại TopicGuard trên dữ liệu mới. Ngưỡng hiện vẫn là 0.48/0.60, đo trên chunk phẳng.
  * Số liệu của hai bước này sẽ được ghi bổ sung vào phiên này sau khi chạy.
* **Lỗi/điểm khác phát hiện, chưa sửa:**
  * Outline suy luận gộp các tiêu đề trùng tên (ví dụ "BÀI TẬP", "CÂU HỎI ÔN TẬP" của nhiều chương) thành một mục, gắn vào chương xuất hiện đầu tiên. Vì vậy đoạn con của mục đó đến từ nhiều chương.
  * KTVM vẫn còn vài dòng bìa sách được nhận là tiêu đề ("CĂN BẢN KINH TẾ VI MÔ", "DUY TAN UNIVERSITY", "GIỜ THỨ NỘI DUNG") và cấu trúc thưa (nhiều tiểu mục không được nhận diện).
  * Bookmark Triết học không có chương "CHƯƠNG 1" (chỉ có "TRIẾT HỌC VÀ VAI TRÒ…"). `reliable_root_branches` chỉ bắt buộc 2 chương có nhãn "CHƯƠNG".
  * Đoạn đầu tài liệu (bìa/mục lục trước tiêu đề đầu tiên) không thuộc mục nào nên không có tóm tắt, và không xuất hiện trong dàn ý toàn tài liệu dựng từ tóm tắt.

### Phiên làm việc 10 — Ngày 11/11/2026 (Sửa lỗi outline còn lại của H1 và bước 7: dọn dữ liệu)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Trạng thái đầu phiên:** PR #40 (H1) đã merge. Đã `git pull` và chạy `docker compose up -d --build ai api queue-worker generation-worker web`; migration `000032` chạy trên DB thật (trạng thái `Ran`); `ai` ở `CHUNKING_MODE=hierarchical`.
* **Nhánh:** `fix/outline-heading-noise`. Commit `fix(ai)` đứng tên Truong Cong Trieu Nguyen; commit `test(ai)` và `docs` đứng tên Dang Trung Vuong.
* **Vì sao Phiên 09 chỉ ghi lỗi mà không sửa:** prompt H1 yêu cầu "chỉ làm phạm vi H1, lỗi khác ghi vào báo cáo" để PR gọn và dễ review. Tuy vậy, dòng bìa sách của KTVM thuộc tiêu chí "KTVM hết heading rác", lẽ ra phải báo là tiêu chí đó chưa đạt trọn vẹn. Các lỗi được sửa ở phiên này, trước khi xử lý lại dữ liệu, để chỉ tốn Gemini một lần.
* **Đã sửa (`ai-service/rag_pipeline.py`):**
  * **Tiêu đề chung lặp theo chương:** "BÀI TẬP", "CÂU HỎI ÔN TẬP" không đánh số, đã có nội dung và gặp lại ở chương khác thì thành mục mới của chương đó. Nhãn lặp trong cùng một chương (ví dụ tiêu đề bảng "INPUT OUT PUT") vẫn là một mục.
  * **Cắt đoạn phát lại thứ tự tiêu đề:** bước cắt đoạn con dùng lại đúng thứ tự gặp tiêu đề mà bộ suy luận đã ghi (`inferred_heading_events`), thay vì đoán theo số trang (nhiều dòng không có số trang).
  * **Dòng bìa sách:** khi sách có từ 2 chương trở lên, các mục không đánh số, không có mục con, đứng trước chương đầu tiên bị bỏ.
  * **Nhãn chương của bookmark:** bookmark gốc cấp 1 thiếu nhãn được bổ sung nhãn chương in ngay dòng trên trong trang ("CHƯƠNG I: TRIẾT HỌC VÀ VAI TRÒ…").
  * **Dòng mục lục:** dòng có dấu chấm dẫn ("…… 42") không còn được đưa vào đoạn con. Phần đầu tài liệu của Toán rời rạc trước đây là 5 đoạn toàn mục lục; nay không còn.
* **Đo trên file gốc** (chưa gọi Gemini):

  | Giáo trình | Số mục | Đoạn con | Thay đổi chính |
  |---|---|---|---|
  | Triết học | 42 | 977 | 3 chương đều có nhãn (CHƯƠNG I, CHƯƠNG 2, CHƯƠNG III) |
  | KTVM | 42 | 265 | Hết dòng bìa; "CÂU HỎI ÔN TẬP" và "BÀI TẬP" tách theo chương (434–855 từ mỗi mục) |
  | Toán rời rạc | 115 | 259 | "BÀI TẬP" tách theo 4 chương; không còn đoạn mục lục |

* **Kiểm thử:** Pytest **105 passed** (thêm 3 test). Collection Chroma tạm của test đã xóa.
* **Bước 7 (anh chọn: xóa học liệu và 3 tài liệu; anh tự upload và xử lý lại trên giao diện):**
  * Sao lưu trước khi xóa, trong scratchpad của phiên `C:/Users/ASUS/AppData/Local/Temp/claude/4e601ab09365567e/4bb68a7d-2d20-4405-8028-bbd5046a7283/scratchpad/backup/step7/`:
    * `flts_mysql_before_step7.sql` (mysqldump);
    * `flts_chroma_data.tar.gz`, `flts_ai_cache.tar.gz` (tar của volume);
    * `source_pdfs/` (3 file PDF gốc, đúng tên ban đầu).
  * Số bản ghi trước khi xóa:
    * learning object 13 (quiz 5, flashcard 4, slide 2, mindmap 2), version 16, generation run 14, quiz 5, quiz attempt 3;
    * flashcard progress 23, study session 16, review log 60, flashcard test 3;
    * vector Chroma 656 (staging 0), dòng `ai_cache` 143.
  * Cách xóa: script PHP tạm (đã xóa sau khi chạy) dùng Eloquent. Học liệu xóa qua cascade khóa ngoại. 3 tài liệu (12, 15, 16) xóa theo đúng đường của `DocumentController::destroy`: gỡ vector Chroma, xóa file, xóa bản ghi (run, mục, chunk cascade). Xóa 143 dòng cache map/generation (chưa có cache tóm tắt).
  * Sau khi xóa:
    * tài liệu, run, mục, chunk, học liệu đều 0; Chroma active 0, staging 0; `ai_cache` 0;
    * giữ nguyên user 5, course 4, enrollment 5;
    * `learning_events` 32 được giữ (khóa ngoại `nullOnDelete`, prompt không yêu cầu xóa).
* **Việc còn lại:**
  * Merge nhánh này, rebuild `ai`.
  * Anh upload lại 3 giáo trình vào đúng khóa học (Toán rời rạc: course 5, Triết học: course 8, Kinh Tế Vi Mô: course 9) và bấm xử lý.
  * Sau đó hiệu chỉnh lại TopicGuard (bước 5) và ghi số liệu xử lý thật: thời gian, số mục, số tóm tắt, số lời gọi/token Gemini trong `pipeline_config.hierarchical_chunking`.
* **Còn tồn tại, chưa sửa:**
  * KTVM: bộ suy luận xếp "BÀI 7: THỊ TRƯỜNG ĐỘC QUYỀN HOÀN TOÀN" dưới chương 6, nên phần ôn tập của bài 7 gộp với chương 6. Nhiều tiểu mục KTVM vẫn không được nhận diện.
  * Phần đầu tài liệu không phải mục lục (bìa, bảng phân bố giờ giảng; khoảng 4 đoạn ở KTVM, 1 đoạn ở Triết học) vẫn được embed nhưng không có tóm tắt.

### Phiên làm việc 11 — Ngày 11/11/2026 (Rebuild sau PR #41 và đồng bộ tài liệu Markdown)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Rebuild:**
  * PR #41 (`fix/outline-heading-noise`) đã merge. Đã `git pull` trên `main` và `docker compose up -d --build ai`; PR #41 chỉ đổi `ai-service`, các container khác đã build từ PR #40.
  * Xác nhận: 8 service chạy (các service có healthcheck đều healthy); `ai` ở `CHUNKING_MODE=hierarchical` và có các bản sửa outline; `http://localhost:8080` trả 200.
* **Nhánh:** `docs/sync-project-markdown`.
* **Tài liệu đã đồng bộ với hiện trạng ngày 11/11/2026:**
  * `README.md`: viết lại theo hiện trạng (tính năng, phần chưa có, cấu hình RAG, kiểm thử) và bỏ liên kết tới file đã xóa.
  * `SESSION_HANDOVER.md`: chế độ làm việc sau Midterm, giai đoạn hiện tại, snapshot kỹ thuật, nhật ký phiên.
  * `PROJECT_CONTEXT.md`: ngày cập nhật, hướng kiến trúc, quyết định đã chốt, mục 54 tóm tắt tháng 11; đánh dấu các tham chiếu tới file đã xóa.
  * `docs/CODEBASE_GUIDE_VI.md`: số test, cây `docs/`, mục 9 "Chưa có", câu hỏi demo; bỏ liên kết tới file đã xóa.
  * `docs/ADMIN_CONTROL_CENTER_STATUS.md`: ghi chú rằng số test trong file là số tại thời điểm đó.
  * `AntigravityTask.md`: ghi chú đây là nhật ký lịch sử đến 16/10/2026.
  * Ngoài repo: bảng trạng thái trong `sample_document/SESSION_PROMPTS_S1-S8.md` (file chưa track, không commit).
* **File đã xóa:** anh Triều Nguyên xóa thủ công 15 file trạng thái/bằng chứng cũ trong `docs/` (Sprint 1–4, Priority 3/4, RAG reliability, kiến trúc chất lượng RAG, DEMO, DEVELOPMENT, PROJECT_PROGRESS...); việc xóa được đưa vào commit của nhánh này. Nội dung vẫn còn trong lịch sử Git.
* **Việc tiếp theo:**
  * Anh upload lại 3 giáo trình (Toán rời rạc: course 5, Triết học: course 8, Kinh Tế Vi Mô: course 9) và xử lý trên giao diện.
  * Hiệu chỉnh lại TopicGuard trên dữ liệu mới (bước 5 của H1) và ghi số liệu xử lý thật.

### Phiên làm việc 12 — Ngày 11/11/2026 (Session S2: rate limit và bảo mật nhập liệu)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `fix/rate-limit-input-hardening`.
* **Commit đứng tên:** Tra Van Minh Khoa (phần S2); Le The Khanh Hung (commit đưa tài liệu Midterm vào repo).
* **Đã làm:**
  * **Rate limit** (`backend/bootstrap/app.php`, `backend/routes/api.php`). Limiter có tên, trả 429 với `code: RATE_LIMITED`, `retry_after` và thông báo tiếng Việt:
    * Đăng nhập: 5 lần/phút theo email + IP, 30 lần/phút theo IP.
    * Đăng ký: 20 lần/giờ theo IP.
    * Yêu cầu link đặt lại mật khẩu: 3 lần/phút theo email, 30 lần/giờ theo IP. Gửi mật khẩu mới: 10 lần/phút theo IP.
    * Tạo, regenerate, retry học liệu: dùng chung 6 lần/phút và 60 lần/giờ cho mỗi giảng viên.
    * Source-preview: 20 lần/phút cho mỗi giảng viên.
    * Ngưỡng theo IP được đặt rộng vì cả lớp có thể dùng chung một IP (NAT).
    * `AuthenticateToken` được đưa vào danh sách ưu tiên middleware, đứng trước `ThrottleRequests`. Nếu thiếu bước này, Laravel chạy throttle trước khi xác thực, và mọi giảng viên dùng chung một khóa IP. Hệ quả phụ: route cần đăng nhập giờ xác thực token trước khi bind model, nên request không có token tới khóa học không tồn tại nhận 401 thay vì 404.
    * Cache của limiter dùng store `file` mặc định trong container `api`. Đã kiểm tra trên stack thật: 5 lần đăng nhập sai nhận 422, lần thứ 6 nhận 429.
  * **Metadata learning event**: tối đa 20 key (tính cả các cấp lồng), sâu 3 cấp, 2048 byte JSON. Vượt ngưỡng nhận 422.
  * **Tham số `q`** ở `availableStudents`: phải là chuỗi, dài tối đa 100 ký tự.
  * **Mật khẩu mới** (đăng ký, đặt lại): `Password::min(8)->letters()->numbers()`, tối đa 72 ký tự (giới hạn của bcrypt). Mật khẩu cũ và tài khoản demo (`DemoPass123!`) không bị ảnh hưởng.
  * **Prompt injection**: `topic_data_block()` trong `ai-service/app/schemas/common.py` đặt topic vào khối `<requested_topic>` dưới dạng chuỗi JSON, có escape `<` và `>`, kèm câu dặn model coi topic là dữ liệu. Áp dụng cho 9 prompt trong `quiz`, `flashcard`, `mindmap`, `slides`, `document_outline`. TopicGuard đã có cơ chế tương tự từ trước. Model, schema và contract API không đổi. Vì prompt đổi, cache Gemini cũ của các học liệu này sẽ không còn khớp.
  * Frontend: `api.js` có thông báo tiếng Việt dự phòng khi nhận 429.
  * Tài liệu: đưa vào repo các file thiết kế CSDL và kiến trúc, `Review Midterm.xlsx`, prompt bàn giao gia sư, `SESSION_PROMPTS_S1-S8.md`, và cập nhật `TemplateDocument.docx`.
* **Kết quả test thật:**
  * PHPUnit **94 tests / 727 assertions OK**. Thêm 10 test mới trong `tests/Feature/RateLimitInputHardeningApiTest.php`.
  * Pytest **109 passed** (106 cũ + 3 mới trong `tests/test_topic_prompt_isolation.py`), chạy trong mạng `flts_default`.
  * `npm run build` thành công.
  * Đã rebuild: `docker compose up -d --build ai api queue-worker generation-worker web`.
* **Việc còn lại của H1 vẫn giữ nguyên:** upload Triết học và Kinh tế vi mô, hiệu chỉnh TopicGuard.

### Phiên làm việc 13 — Ngày 11/11/2026 (Session S5: dọn nợ kỹ thuật)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `chore/tech-debt-cleanup`, tạo từ `main` sau khi PR #45 (S2) được merge.
* **Commit đứng tên:** Le The Khanh Hung (code, test, CI); Tra Van Minh Khoa (tài liệu).
* **Đối chiếu 7 điểm trong prompt S5 với source:**
  1. **Nhãn chunking sai — đã sửa.** `DocumentProcessingController::queueRun` ghi cứng `paragraph-window-v1`. Giờ run bắt đầu với `chunking: pending`, và `ProcessTeachingDocument` ghi lại các giá trị `chunking_strategy` mà ai-service thật sự trả về (ví dụ `hierarchical-child-v1`). Dữ liệu cũ trong DB không bị sửa.
  2. **`backend/.phpunit.result.cache` bị track — đã sửa.** Gỡ khỏi index, thêm vào `.gitignore` cùng `backend/storage/framework/testing/`.
  3. **CI chưa chạy pytest — đã sửa.** Thêm job `ai-service` (Python 3.12, cài `requirements.txt`, `pytest -q`). Test tích hợp ChromaDB chạy với `chromadb/chroma:0.5.23` làm service container thay vì bị skip. Không cấu hình `GEMINI_API_KEY` vì mọi lời gọi Gemini trong test đều được mock. Đã kiểm tra: không có mạng thì 108 pass và chỉ test Chroma lỗi; có Chroma và không có khóa Gemini thì **109 passed**. YAML hợp lệ. CI thật sẽ chạy khi tạo PR.
  4. **Mô tả course seed lỗi thời — đã sửa.** Seeder vẫn dùng `firstOrCreate`, nên chạy lại không tạo bản trùng và không ghi đè khóa học đã có. Khóa học demo đang có trong DB vẫn giữ mô tả cũ.
  5. **Điểm 1.0 cứng ở chế độ toàn tài liệu — đã xử lý từ S1.** Kiểm tra lại trên `main`: `retrieval.py` không còn gán cứng, preview dùng độ tương đồng thật (`attach_topic_similarity`).
  6. **Source-preview trả 500 khi ai-service tắt — đã sửa.** `ConnectionException` không phải `RuntimeException` nên trước đây lọt thành 500. Giờ trả 503 kèm thông báo tiếng Việt, không lộ chi tiết cURL. Thông báo 429 cũng chuyển sang tiếng Việt. Có test mới.
  7. **`topic_guard.py` chưa có trong mục 20 của CODEBASE_GUIDE — không cần làm.** Dòng này đã có sẵn trên `main`.
* **Kết quả test thật:** PHPUnit **95 tests / 731 assertions OK**, Pytest **109 passed**, `npm run build` thành công.
* **Rebuild:** `docker compose up -d --build api queue-worker generation-worker` (ai-service không đổi). API `/api/health` trả 200.
* **Tài liệu cập nhật:** `README.md`, `docs/CODEBASE_GUIDE_VI.md`, `SESSION_HANDOVER.md`, `TUTOR_SYNC.md` (K-07 cho PR #45), bảng trạng thái trong `sample_document/SESSION_PROMPTS_S1-S8.md`.
* **Phát hiện nhưng chưa sửa (ngoài phạm vi):**
  * `RagService::generateEvidence` và các endpoint RAG khác của `DocumentProcessingController` có cùng kiểu bắt lỗi như source-preview: `ConnectionException` có thể lọt thành 500, và thông báo vẫn bằng tiếng Anh.
  * Từ S2: route cần đăng nhập giờ xác thực token trước khi bind model. Request không có token tới tài nguyên không tồn tại nhận 401 thay vì 404. Đây là hành vi đúng hơn nhưng cần biết khi viết test.
* **Việc tiếp theo:** merge PR S5, rồi mở **C1 · Lớp học phần: nền dữ liệu & API** (Minh Khoa). Phần còn lại của H1 không đổi: upload Triết học và Kinh tế vi mô, hiệu chỉnh TopicGuard.

### Phiên làm việc 14 — Ngày 11/11/2026 (Epic Lớp học phần C1: nền dữ liệu và API quản lý lớp)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/class-sections-foundation`, tạo từ `main` sau khi PR #46 (S5) được merge.
* **Commit đứng tên:** Tra Van Minh Khoa (migration, backfill, model, seeder và test của phần này); Truong Cong Trieu Nguyen (API quản lý lớp, tham gia bằng mã lớp, response, test API); Dang Trung Vuong (tài liệu).
* **Quyết định thêm trong phiên (anh Triều Nguyên đồng ý):** tên và mã lớp do giảng viên tự đặt, không trùng trong một khóa. Mã lớp chỉ gồm chữ không dấu, số, `.`, `-`, `_`. Lớp mặc định khi backfill và khi tạo khóa mới là "Lớp 1", mã `L01`; giảng viên đổi tên được.
* **Dữ liệu (migration `2026_11_11_000033_create_class_sections`):**
  * Bảng `class_sections`: `course_id`, `name`, `code`, `enrollment_code` (unique toàn hệ thống), `is_enrollment_open`. Unique (`course_id`, `code`) và (`course_id`, `name`).
  * `class_section_id` trên `course_enrollments` (bắt buộc, chặn xóa lớp còn sinh viên), `learning_objects` (bắt buộc, chặn xóa lớp còn học liệu), `learning_events` (nullable, set null khi xóa lớp). Unique (`course_id`, `student_id`) giữ nguyên, nên một sinh viên chỉ thuộc một lớp mỗi khóa.
  * Backfill: mỗi khóa có một lớp "Lớp 1" nhận mã tham gia và trạng thái đóng/mở của khóa; mọi enrollment, học liệu, event của khóa gán vào lớp đó. Cột `courses.enrollment_code` và `is_enrollment_open` **giữ lại** và được đồng bộ theo lớp chính. Việc xóa hai cột này để sau khi xong Epic.
* **Tương thích ngược (cho tới C2/C3):**
  * Khóa học mới tự tạo "Lớp 1" mang mã tham gia của khóa.
  * "Lớp chính" là lớp có id nhỏ nhất của khóa. Enrollment, học liệu, event được tạo mà không chỉ định lớp sẽ tự vào lớp chính (hook trên model, pivot `CourseEnrollment`).
  * Endpoint cũ ở mức khóa (`enrollments`, `enrollment-code/regenerate`, `enrollment-code/toggle`) thao tác trên lớp chính. Frontend hiện tại chạy bình thường.
  * Response chỉ thêm field. Riêng response cho sinh viên **không còn** `course.enrollment_code` / `is_enrollment_open`, để sinh viên lớp này không thấy mã của lớp khác. Frontend không dùng hai field này ở phía sinh viên.
* **Endpoint mới cho C2/C3** (đều cần token giảng viên chủ khóa; người khác nhận 403; lớp của khóa khác nhận 404):

  | Method | Đường dẫn | Ghi chú |
  |---|---|---|
  | GET | `/api/courses/{course}/class-sections` | `class_sections[]` kèm `students_count`, `learning_objects_count` |
  | POST | `/api/courses/{course}/class-sections` | Body `name`, `code`; trả 201 |
  | PATCH | `/api/courses/{course}/class-sections/{classSection}` | Đổi `name` và/hoặc `code` |
  | DELETE | `/api/courses/{course}/class-sections/{classSection}` | 422 nếu còn sinh viên, còn học liệu, hoặc là lớp cuối cùng |
  | POST | `…/{classSection}/enrollment-code/regenerate` | Mã mới cho lớp |
  | PATCH | `…/{classSection}/enrollment-code/toggle` | Đóng/mở tham gia |
  | GET | `…/{classSection}/students` | Danh sách sinh viên của lớp |
  | POST | `…/{classSection}/students` | Body `student_id`; 201 khi thêm mới, 200 nếu đã ở lớp này, 422 nếu đã ở lớp khác cùng khóa |
  | DELETE | `…/{classSection}/students/{student}` | Bớt sinh viên khỏi lớp; 404 nếu không ở lớp này |

  * Đổi ở endpoint cũ: `POST /api/courses/join` tìm lớp theo mã và trả thêm `class_section`. Sinh viên đã ở lớp khác cùng khóa nhận 422. `GET /api/courses`, `GET /api/courses/{course}` trả `class_sections` cho giảng viên/admin và `class_section` (lớp của mình) cho sinh viên. `GET /api/courses/{course}/students` có `class_section` cho từng sinh viên.
* **Chạy thử migration trên bản dump DB thật** (MySQL 8.4 tạm, mạng riêng, đã xóa sau khi chạy; bản dump giữ trong scratchpad của phiên):

  | | Trước | Sau |
  |---|---|---|
  | Khóa học | 4 | 4 |
  | Lớp học phần | – | 4 (mỗi khóa một "Lớp 1", mã tham gia và trạng thái giống khóa) |
  | Enrollment | 5 | 5 (0 dòng thiếu lớp) |
  | Học liệu | 8 | 8 (0 dòng thiếu lớp) |
  | Learning event | 32 | 32 (0 dòng thiếu lớp) |

  * Phân bổ: course 5 (MTH-254) 2 sinh viên, 4 học liệu; course 8 (PHI_101) 2 sinh viên; course 9 (KTE-101) 4 học liệu; course 16 (FLIP-101) 1 sinh viên.
  * Đã thử `migrate:rollback --step=1` rồi `migrate` lại: dữ liệu giữ nguyên, lớp được tạo lại đúng.
* **Kết quả test thật:** PHPUnit **106 tests / 839 assertions OK** (thêm 4 test trong `ClassSectionFoundationTest.php`, 7 test trong `ClassSectionApiTest.php`). `npm run build` thành công. ai-service không đổi.
* **Chưa rebuild** `api`, `queue-worker`, `generation-worker`: rebuild sẽ chạy migration thẳng vào MySQL thật, nên chờ anh Triều Nguyên đồng ý.
* **Lưu ý cho người chạy test local:** nếu `vendor/` được cài trước khi `composer.json` có namespace `Database\Seeders`, cần chạy `composer dump-autoload` một lần. CI và image Docker không bị ảnh hưởng.
* **Phát hiện nhưng chưa sửa:**
  * Trong test SQLite, `->change()` dựng lại bảng `learning_objects` bên trong transaction, nên `ON DELETE SET NULL` xóa `learning_events.learning_object_id`. MySQL không bị (đã xác nhận bằng chạy thử). Chỉ ảnh hưởng test có dùng lại migration.
  * Học liệu chưa được lọc theo lớp: sinh viên vẫn thấy học liệu của cả khóa. Đây là việc của C2.

### Phiên làm việc 15 — Ngày 11/11/2026 (Epic Lớp học phần C2: học liệu, phân quyền và analytics theo lớp)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/class-scoped-learning`, tạo từ `main` sau khi PR #47 (C1) được merge và rebuild.
* **Commit đứng tên:** Truong Cong Trieu Nguyen (code, test, tài liệu), theo prompt C2.
* **Không có migration mới.** C2 chỉ dùng các cột C1 đã thêm.
* **Cách làm:** service mới `app/Services/ClassSectionScope.php` là nơi duy nhất quyết định phạm vi lớp:
  * `ensureStudentCanReach`: sinh viên phải thuộc khóa (nếu không thì 403) và học liệu phải thuộc lớp của sinh viên (nếu không thì **404**, giống học liệu không tồn tại, để không lộ học liệu của lớp khác).
  * `sectionForCreation`: lớp của học liệu mới. Khóa có **một** lớp thì không cần gửi `class_section_id`, nên frontend hiện tại vẫn tạo học liệu được. Khóa có **từ hai lớp** thì bắt buộc gửi; lớp không thuộc khóa nhận 422.
  * `optionalFilter`: bộ lọc `?class_section_id=` cho giảng viên; lớp của khóa khác nhận 404.
* **Thay đổi API cho C3** (chỉ thêm field hoặc tham số, không bỏ field nào):

  | Endpoint | Thay đổi |
  |---|---|
  | `POST …/learning-objects/quizzes`, `/flashcards`, `/mindmaps`, `/slides` | Nhận `class_section_id`. Bắt buộc khi khóa có từ 2 lớp; lỗi `errors.class_section_id` bằng tiếng Việt |
  | `GET …/learning-objects` | Giảng viên lọc được bằng `?class_section_id=`. Sinh viên chỉ thấy học liệu đã publish của lớp mình |
  | Payload học liệu (danh sách, chi tiết) | Thêm `class_section_id` và `class_section {id, name, code}` |
  | `GET …/learning-objects/{id}`, quiz attempts, flashcard study/test, `…/events` | Sinh viên lớp khác nhận 404. Event lưu `class_section_id` theo học liệu |
  | `GET /api/student/progress`, `/api/student/courses/{course}/progress` | Chỉ tính học liệu của lớp sinh viên; mỗi khóa có `class_section` |
  | `GET …/learning-analytics`, `/students`, `/activity` | Nhận `?class_section_id=`; `show` trả thêm `class_section`. Danh sách sinh viên có `class_section_id`, tỷ lệ hoàn thành của mỗi sinh viên tính theo học liệu của lớp mình |
  | `GET …/learning-analytics/class-sections` (**mới**) | So sánh các lớp: `enrolled_students`, `active_students`, `published_learning_objects`, `completions`, `completion_rate`, `quiz_attempts`, `average_quiz_score` |
  | `GET …/learning-analytics/students/{student}` | Chỉ liệt kê học liệu thuộc lớp của sinh viên; thêm `class_section` |
  | `GET …/learning-analytics/learning-objects/{id}`, `…/quiz-results` | Mẫu số là sinh viên **của lớp sở hữu học liệu**; quiz-results thêm `quiz.class_section` |
  | `GET /api/background-tasks` | Task tạo học liệu có `class_section_id`, `class_section_name`; `target_url` của task chưa xong mở danh sách đã lọc `class_section_id` |

* **Rà soát 11 controller:**

  | Controller | Kết luận |
  |---|---|
  | `LearningObjectController` | **Giới hạn theo lớp:** tạo (chọn lớp), danh sách (sinh viên theo lớp, giảng viên lọc), xem chi tiết. Sửa, publish, regenerate, retry, restore version, archive, xóa giữ nguyên lớp vì thao tác trên chính học liệu đó (có test regenerate) |
  | `QuizAttemptController` | **Giới hạn theo lớp** (start, saveDraft, submit, history) |
  | `FlashcardStudyController` | **Giới hạn theo lớp** (dashboard, session, review, star, test, history) |
  | `LearningEventController` | **Giới hạn theo lớp**; event ghi `class_section_id` |
  | `StudentProgressController` | **Giới hạn theo lớp** |
  | `LearningAnalyticsController` | **Giới hạn theo lớp** (bộ lọc, mẫu số theo lớp, endpoint so sánh) |
  | `LecturerQuizResultController` | **Giới hạn theo lớp** (mẫu số là lớp của quiz) |
  | `BackgroundTaskController` | **Thêm thông tin lớp** cho task học liệu. Task xử lý tài liệu **cố ý giữ mức khóa** |
  | `CourseController` | **Cố ý giữ mức khóa**; thông tin lớp đã thêm ở C1 |
  | `DocumentController` | **Cố ý giữ mức khóa**: tài liệu dùng chung cho mọi lớp (quyết định của Epic) |
  | `DocumentProcessingController` | **Cố ý giữ mức khóa**: chunk, vector, retrieval test dùng chung |
  | `LearningObjectSourcePreviewController` (ngoài danh sách 11) | **Cố ý giữ mức khóa**: chỉ giảng viên dùng, tài liệu nguồn chọn ở mức khóa. TopicGuard không đổi |

* **Kết quả test thật:** PHPUnit **110 tests / 905 assertions OK**. Thêm 4 test trong `ClassScopedLearningApiTest.php`: chọn lớp khi tạo, cách ly sinh viên giữa 2 lớp, analytics không trộn lớp, regenerate giữ lớp. 106 test cũ pass mà không phải sửa. `npm run build` thành công.
* **Lỗi tìm thấy trong lúc làm (đã sửa trong nhánh):** gọi `->when(...)` trên quan hệ belongsToMany rồi dùng `wherePivot` bên trong sẽ bị chuyển xuống query builder thường, biến thành điều kiện `where pivot = ...` và luôn trả rỗng. Analytics dùng `if` thường thay cho `when`.
* **Kiểm tra thủ công trên stack** (anh Triều Nguyên đồng ý; đã rebuild `api`, `queue-worker`, `generation-worker` từ nhánh C2): **19/19 điểm kiểm tra đạt**, gọi Gemini thật.
  * Dữ liệu tạo trên course 9 (Kinh Tế Vi Mô), tài liệu 18: lớp mới **"Lớp 2 (kiểm thử C2)"** (id 5, mã `KT02`); 2 sinh viên kiểm thử `c2test-a@flts.test` (id 15, Lớp 1) và `c2test-b@flts.test` (id 16, Lớp 2), mật khẩu `C2test2026`; quiz 3 câu **58** ("Cung và cầu trên thị trường", Lớp 1) và **59** ("Độ co giãn của cầu theo giá", Lớp 2), cả hai đã publish; sinh viên A có một lượt làm quiz 58.
  * Kết quả: tạo quiz đúng lớp; tạo không chọn lớp trên khóa 2 lớp nhận 422 tiếng Việt; mỗi sinh viên chỉ thấy quiz của lớp mình; sinh viên A mở hoặc bắt đầu quiz 59 nhận 404; analytics Lớp 1 có 1 lượt làm, Lớp 2 có 0; endpoint so sánh lớp và trang kết quả quiz chỉ tính sinh viên của lớp sở hữu quiz.
  * Dữ liệu kiểm thử được giữ lại để anh xem trên giao diện; có thể xóa sau (bớt 2 sinh viên khỏi lớp, xóa 2 quiz, rồi xóa lớp `KT02`).
* **Phát hiện nhưng chưa sửa:**
  * Giao diện hiện tại chưa gửi `class_section_id`. Khóa có từ 2 lớp sẽ không tạo được học liệu từ web cho tới C3 (API trả 422 rõ ràng).
  * Lịch sử quiz attempt và flashcard của một sinh viên vẫn gắn với học liệu. Việc chuyển sinh viên giữa các lớp nằm ngoài phạm vi Epic.

### Phiên làm việc 16 — Ngày 11/11/2026 (Epic Lớp học phần C3: giao diện)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/class-sections-ui`, tạo từ `main` sau khi PR #48 (C2) được merge.
* **Commit đứng tên:** Le The Khanh Hung (code và tài liệu), theo prompt C3.
* **Không sửa backend, không thêm thư viện.** Dùng design tokens và base components có sẵn; style mới dùng biến màu chung nên chạy được cả theme sáng/tối; bố cục co lại trên màn hình hẹp.
* **Phần dùng chung mới (`frontend/src/`):**
  * `services/classSectionService.js`: gọi 9 endpoint lớp của C1.
  * `composables/useClassSections.js`: tải danh sách lớp và **nhớ lớp đang chọn theo từng khóa** trong `localStorage` (khóa `flts.classSection.<courseId>`, mọi lần đọc/ghi đều bọc try/catch). Mặc định chọn lớp đầu tiên; analytics có thêm lựa chọn "Tất cả lớp".
  * `components/ClassSectionPicker.vue`: ô chọn lớp.
  * `components/ClassSectionManager.vue`: bảng lớp (tên, mã lớp, mã tham gia bấm để sao chép, trạng thái, số sinh viên, số học liệu) với các thao tác Chọn, Sửa, Đóng/Mở tham gia, Đổi mã, Xóa, và form tạo/sửa lớp. Lỗi của API (xóa lớp còn sinh viên, còn học liệu, lớp cuối cùng; trùng tên/mã) hiện bằng tiếng Việt.
* **Màn hình đã sửa:**

  | Màn hình | Thay đổi |
  |---|---|
  | `CourseDetailView` (giảng viên) | Thanh "Lớp đang chọn" dưới phần đầu trang; tab mới **Lớp học phần**; tab Học liệu và Sinh viên lọc theo lớp đang chọn (số trên tab cũng theo lớp); thẻ mã tham gia, đổi mã, đóng/mở dùng API của lớp; "Thêm sinh viên vào lớp" / "Bớt khỏi lớp" dùng API của lớp; hộp thêm sinh viên liệt kê riêng những sinh viên **đã thuộc lớp khác** với nhãn "Không thể thêm"; nút tạo học liệu mang theo lớp đang chọn |
  | `LearningObjectsView` | Ô chọn lớp ở đầu trang; tiêu đề form ghi **"Tạo Quiz mới cho {lớp}"**; gửi `class_section_id` khi tạo; danh sách chỉ hiện học liệu của lớp; nhận `?class_section_id=` từ trang khóa học và Task Center |
  | `CourseAnalyticsView` | Bộ lọc lớp (có "Tất cả lớp", hiện khi khóa có từ 2 lớp); bảng **So sánh các lớp** ở tab Tổng quan, bấm một hàng để lọc theo lớp đó |
  | `StudentDashboardView` | Hộp tham gia đổi thành "Mã tham gia lớp"; thông báo sau khi tham gia ghi tên khóa và tên lớp; thẻ khóa học hiện tên lớp |
  | `StudentCourseView` | Dòng đầu trang hiện tên lớp |
  | `BackgroundTaskCenter` | Task tạo học liệu hiện tên lớp |

* **Kiểm tra:**
  * `npm run build` thành công (chỉ còn cảnh báo kích thước chunk có từ trước).
  * Đã rebuild `web`; `http://localhost:8080` trả 200 và bundle chứa các chuỗi giao diện mới.
  * **Không mở được trình duyệt trong phiên này** (không có công cụ trình duyệt; WebFetch không truy cập được localhost), nên chưa kiểm tra lỗi console và giao diện bằng mắt. Thay vào đó đã chạy kịch bản ở mức API, gọi đúng các endpoint mà màn hình mới gọi, trên course 9: **11/11 điểm kiểm tra đạt**:
    * Tab Lớp học phần có 2 lớp kèm mã và số đếm.
    * 2 sinh viên mới `c3test-a@flts.test` và `c3test-b@flts.test` (mật khẩu `C3test2026`) tự tham gia bằng 2 mã và vào đúng lớp. Sinh viên A nhập mã lớp kia nhận 422.
    * Dashboard của mỗi sinh viên hiện đúng tên lớp; mỗi sinh viên chỉ thấy quiz của lớp mình (58 hoặc 59).
    * Bảng so sánh có 2 hàng (Lớp 1: 2 sinh viên, 1 lượt làm quiz; Lớp 2: 2 sinh viên, 0 lượt); analytics lọc lớp 2 chỉ tính lớp 2.
    * Task Center có tên lớp.
  * Bước "mỗi lớp tạo và publish một quiz" dùng lại quiz 58 và 59 của bài kiểm tra C2 để không gọi thêm Gemini.
* **Anh Triều Nguyên cần kiểm tra bằng trình duyệt:** các màn hình ở bảng trên, theme tối, màn hình hẹp, và console không có lỗi.
* **Phát hiện nhưng chưa sửa:**
  * `AppModal` không có prop `hide-confirm`. Hộp thêm sinh viên (có từ trước) vẫn hiện nút "Xác nhận" không làm gì.
  * Một số `AppModal` cũ truyền object vào `v-model` kiểu Boolean, nên Vue có thể in cảnh báo kiểu prop. Các modal mới của C3 dùng Boolean.
  * Trang tổng quan khóa học vẫn đếm học liệu và sinh viên của cả khóa (có chủ đích); chỉ tab Học liệu và Sinh viên theo lớp.

### Phiên làm việc 17 — Ngày 11/11/2026 (Sửa lỗi `AppModal` và Epic Lớp học phần C4: kiểm thử cách ly và E2E)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Phần 1: sửa lỗi có từ trước (đã báo ở Phiên 16).**
  * Nhánh `fix/app-modal-props`, commit đứng tên Le The Khanh Hung (người phụ trách frontend), đã push và chờ PR.
  * `AppModal.vue` nhận `v-model` là Boolean **hoặc object** (hết cảnh báo kiểu prop ở các hộp thoại truyền bản ghi), và có thêm `hideConfirm`, `cancelLabel`. Hộp "Thêm sinh viên vào lớp" không còn nút "Xác nhận" vô tác dụng và nút đóng ghi "Đóng".
  * `npm run build` thành công. Container `web` đang chạy chưa có bản sửa này; cần rebuild `web` sau khi merge.
* **Phần 2: C4.** Nhánh `test/class-isolation-e2e`, tạo từ `main` tại `ffcfd89`. Commit đứng tên Dang Trung Vuong. Không sửa code ứng dụng.
  * **Ma trận cách ly** `ClassIsolationMatrixTest.php`: 5 vai trò (chủ khóa, giảng viên khác, SV lớp A, SV lớp B, SV chưa vào khóa) × 12 thao tác (quiz, flashcard study, flashcard test, mindmap, slide, source preview, analytics, learning event, danh sách SV của lớp, tạo, regenerate, retry). Kết quả **60/60 ô đúng mã kỳ vọng**; không có lỗi cách ly.
  * **Ràng buộc** `ClassSectionConstraintsTest.php`: 7 test ở tầng database (unique một lớp mỗi khóa, FK chặn xóa lớp còn sinh viên hoặc học liệu, NOT NULL, mã lớp đã đóng, xóa khóa xóa lớp, và một test tái hiện xóa khóa qua API).
  * **Lỗi tìm thấy (mức cao, chưa sửa, cần giao người phụ trách C1):** trên **MySQL**, xóa khóa học còn sinh viên hoặc học liệu bị từ chối với `ERROR 1451`. Khóa ngoại `class_section_id` (`RESTRICT`) chặn cascade xóa `class_sections`. SQLite xử lý cascade theo thứ tự khác nên PHPUnit không bắt được. Nghiêm trọng hơn, `CourseController@destroy` xóa vector Chroma và file **trước** khi xóa DB, nên khi DB từ chối, khóa còn nhưng vector và file đã mất. Tái hiện, nguyên nhân và hướng sửa ở `sample_document/CLASS_SECTIONS_E2E_EVIDENCE.md` mục 3.3.
  * **E2E trên stack** (qua `http://localhost:8080/api`, Gemini thật, course 9): 2 lớp `E2E-C4`, 2 sinh viên vào bằng 2 mã, mỗi lớp một quiz (60, 61), làm bài, analytics và bảng so sánh tách đúng. **26/26 điểm kiểm tra đạt.** Đã dọn: số bản ghi ở 7 bảng sau bằng trước (`users` 10, `class_sections` 5, `course_enrollments` 11, `learning_objects` 10, `learning_object_generation_runs` 10, `quiz_attempts` 3, `learning_events` 37).
  * **File bằng chứng:** `sample_document/CLASS_SECTIONS_E2E_EVIDENCE.md` (bản nháp, chờ anh duyệt rồi chuyển sang `docs/`).
  * **Kết quả test thật:** PHPUnit **178 tests / 1099 assertions OK** (thêm 68 test).
* **Đề xuất:** thêm job CI chạy PHPUnit trên MySQL. `phpunit.xml` đang ép dùng SQLite, nên các lỗi phụ thuộc thứ tự khóa ngoại như trên không bị bắt.

### Phiên làm việc 18 — Ngày 11/11/2026 (Sửa lỗi xóa khóa học trên MySQL và chạy PHPUnit trên MySQL)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `fix/course-delete-with-sections`, tạo từ `main` tại `d44f672` (sau PR #50, #51).
* **Commit đứng tên:** Tra Van Minh Khoa (người đứng tên migration C1 gây ra lỗi; anh Triều Nguyên chưa chỉ định người khác).
* **Lỗi (tìm ở C4, Phiên 17):** trên MySQL, xóa khóa học còn sinh viên hoặc học liệu bị từ chối với `ERROR 1451`, do khóa ngoại `class_section_id` RESTRICT chặn cascade xóa `class_sections`. Trước khi bị từ chối, controller đã xóa vector Chroma và file.
* **Cách sửa** (`CourseController@destroy`, không cần migration):
  1. Trong transaction: xóa học liệu và enrollment của khóa trước, rồi mới xóa khóa.
  2. Gọi dọn vector Chroma **bên trong** transaction: Chroma lỗi thì mọi dòng đã xóa được rollback, API trả 503 "Dữ liệu chưa bị thay đổi".
  3. Xóa file **sau khi** commit. File không xóa được chỉ ghi log cảnh báo, không chặn việc xóa đã hoàn tất.
* **Vì sao PHPUnit không bắt được:** `tests/CreatesApplication.php` luôn ép SQLite `:memory:`, một rào an toàn có chủ đích để PHPUnit không xóa trắng DB demo. Trong lúc làm, lần chạy đầu với cấu hình MySQL thực ra **vẫn chạy SQLite**; kết quả đó đã bị loại.
* **Chạy PHPUnit trên MySQL:**
  * `backend/phpunit.mysql.xml` bật `FLTS_TEST_DB=mysql`. `CreatesApplication` chỉ dùng MySQL khi có biến này **và** `DB_DATABASE` kết thúc bằng `_test`, nên DB demo `flts` vẫn được bảo vệ.
  * CI có thêm job `backend-mysql` (MySQL 8.4 service container).
  * Lần chạy MySQL đầu tiên lộ thêm 1 test so thứ tự key JSON bằng `assertSame` (MySQL trả key JSON theo thứ tự riêng). Đây không phải lỗi ứng dụng; test đổi sang `assertEquals`.
* **Kết quả test thật:**
  * Test tái hiện trên MySQL: **fail khi chưa sửa** (đúng `1451`), **pass sau khi sửa**.
  * Thêm test: Chroma lỗi thì enrollment, học liệu và lớp đều được giữ lại.
  * Toàn bộ suite: **179 tests / 1103 assertions OK trên SQLite và trên MySQL 8.4**.
* **Kiểm tra trên stack** (sau khi rebuild `api`, `queue-worker`, `generation-worker`, `web`): tạo khóa tạm `E2E-FIX` có 2 lớp và 1 sinh viên, xóa qua `DELETE /api/courses/{id}` → **200**. Số bản ghi `courses`/`class_sections`/`course_enrollments` trước 4/5/11, trong lúc chạy 5/7/12, sau 4/5/11.
* `web` cũng đã rebuild với bản sửa `AppModal` (PR #50).

### Phiên làm việc 19 — Ngày 13/11/2026 (Nhận diện thương hiệu FLTS trên giao diện)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/brand-identity`, tạo từ `main` tại `3aa8bc3` (sau PR #52).
* **Commit đứng tên:** Le The Khanh Hung (người phụ trách giao diện; anh Triều Nguyên chưa chỉ định người khác).
* **Nguồn:** anh Triều Nguyên thêm thư mục `flts-logo/` (logo phương án B "Sách tri thức": SVG, PNG, favicon, bảng màu teal `#0F766E`, mint `#5EEAD4`, ink `#141A2E`). Thư mục này được commit làm nguồn gốc của bộ nhận diện.
* **Đã làm:**
  * `frontend/public/`: `favicon.ico`, `logo/` (5 SVG và icon PNG 180, 192, 512), `site.webmanifest`.
  * `index.html`: favicon ICO và SVG, `apple-touch-icon`, manifest, `theme-color` `#0F766E`, thẻ `description`.
  * Component mới `BrandLogo.vue`: biểu tượng (sidebar, topbar mobile) hoặc logo ngang (màn hình đăng nhập, đăng ký, khôi phục mật khẩu). Logo ngang tự đổi sang bản trắng ở theme tối; màn hình đăng nhập luôn dùng bản trắng vì nền tối.
  * `main.css`: màu nhấn đổi từ xanh dương `#1e5eff` sang **teal `#0F766E`** (theme sáng) và **mint `#5EEAD4`** (theme tối), kèm các sắc hover, nền nhạt, viền. Nền khu giới thiệu ở trang đăng nhập dùng màu ink của thương hiệu. Màu loại học liệu **Flashcard** đổi từ teal sang **indigo** để không trùng màu nhấn mới.
  * `nginx.conf`: phục vụ `site.webmanifest` với `application/manifest+json`.
* **Kiểm tra:**
  * `npm run build` thành công.
  * Đã rebuild `web`: trang, favicon, các file logo, icon PNG, manifest đều trả 200 đúng kiểu nội dung. CSS đã build chứa màu teal và mint, không còn `#1e5eff`. API và điều hướng SPA vẫn trả 200.
  * Chưa kiểm tra bằng mắt vì phiên này không có trình duyệt. Anh Triều Nguyên cần xem: sidebar, topbar mobile, đăng nhập, đăng ký, khôi phục mật khẩu, ở cả theme sáng và tối.
* **Độ tương phản:** teal `#0F766E` trên nền trắng khoảng 5,5:1, chữ trắng trên nút teal đạt chuẩn AA. Mint trên nền tối của theme tối và chữ `#042F2E` trên nút mint có tương phản cao.

### Phiên làm việc 20 — Ngày 13/11/2026 (UX1: những lỗi trải nghiệm người dùng gặp trực tiếp)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Bối cảnh:** sau khi merge nhận diện thương hiệu (PR #53), anh Triều Nguyên yêu cầu rà UX/UI. Kết quả rà được chia làm 2 đợt: **UX1** (làm ngay, trước S7+8a) và **UX2** (trang tài khoản, nút "Xử lý lại" tài liệu, breadcrumb; Hưng và Vương đứng tên; làm sau S7+8a, phần "Xử lý lại" nên xong trước S8b).
* **Nhánh:** `fix/ux-essentials`, tạo từ `main` tại `dc5481b`.
* **Commit đứng tên:** Le The Khanh Hung (frontend), Tra Van Minh Khoa (backend và tài liệu).
* **1. Hết phiên đăng nhập** (`api.js`, `stores/auth.js`, `App.vue`, `LoginView.vue`): request có token mà nhận 401 thì xóa phiên và chuyển về trang đăng nhập, kèm `redirect` để quay lại đúng trang và dòng báo "Phiên đăng nhập đã hết hoặc tài khoản vừa đăng nhập ở nơi khác". Trước đây app vẫn ở trong trang và mọi thao tác báo lỗi tiếng Anh. Nhiều request lỗi cùng lúc chỉ chuyển trang một lần.
* **2. Chặn rời trình soạn khi chưa lưu** (composable mới `useUnsavedChanges`): Quiz, Flashcard, Mindmap, Slide hỏi xác nhận khi chuyển trang trong app và khi đóng tab nếu form khác bản đã tải hoặc đã lưu. Xóa Quiz xong thì không hỏi.
* **3. Hộp thoại và thông báo:**
  * `AppModal`: đóng bằng Esc, giữ Tab bên trong hộp thoại, focus vào ô nhập đầu tiên, trả focus về nút đã mở khi đóng.
  * Toast: có hàng đợi (thông báo mới không ghi đè thông báo cũ, tối đa 5, bỏ thông báo lặp), lỗi hiện lâu hơn (7 giây), có vùng `aria-live`, lỗi mang `role="alert"`.
* **4. Việt hóa thông báo từ API:**
  * Khoảng 80 câu tiếng Anh trong controller, middleware, job và service đã dịch.
  * `app.locale = vi` cùng `lang/vi/validation.php` (các quy tắc API dùng, tên trường tiếng Việt, viết hoa chữ đầu) và `lang/vi.json` (câu "(và N lỗi khác)").
  * Lỗi HTTP không kèm câu (abort 403, model không tồn tại, mặc định của framework) trả câu tiếng Việt. Vì Docker chạy `APP_DEBUG=true`, trước đây lỗi 404 còn lộ tên class model nội bộ.
* **Kết quả test thật:**
  * PHPUnit **183 tests / 1120 assertions OK trên cả SQLite và MySQL 8.4** (thêm `ApiMessagesInVietnameseTest.php`).
  * `npm run build` thành công.
  * Trên stack sau khi rebuild `api`, `queue-worker`, `generation-worker`, `web`: không token → "Vui lòng đăng nhập để tiếp tục."; token sai → câu hết phiên; đăng nhập sai → "Email hoặc mật khẩu không đúng."; đăng ký thiếu dữ liệu → "Vui lòng nhập tên. (và 3 lỗi khác)" với lỗi từng trường bằng tiếng Việt.
* **Chưa kiểm tra bằng trình duyệt** (phiên không có công cụ trình duyệt). Anh Triều Nguyên cần thử:
  * Đăng nhập cùng một tài khoản ở 2 trình duyệt: trình duyệt cũ phải được đưa về trang đăng nhập.
  * Sửa một Quiz rồi bấm Quay lại.
  * Mở/đóng hộp thoại bằng bàn phím.
  * Thông báo khi 2 tác vụ cùng xong.

### Phiên làm việc 21 — Ngày 13/11/2026 (Session S7 + 8a: giới hạn upload và cảnh báo trang không có chữ)
* **Người thực hiện:** Claude Code & Trương Công Triều Nguyên.
* **Nhánh:** `feat/upload-limits-empty-page-warning`, **tạo nối tiếp từ `fix/ux-essentials` (UX1)** vì UX1 chưa merge khi bắt đầu và hai nhánh sửa trùng `api.js`. Merge UX1 trước.
* **Commit đứng tên:** Le The Khanh Hung (theo prompt S7+8a).
* **Giới hạn đã chọn:** **50 MB** (mức mặc định đề xuất trong prompt; anh Triều Nguyên chưa chọn 25 hay 50). Đổi bằng một biến `DOCUMENT_MAX_MB`, không cần build lại image.
* **S7, gom về một nguồn:**
  * `backend/config/documents.php` đọc `DOCUMENT_MAX_MB` và `DOCUMENT_LARGE_PAGES`. `DocumentController` dùng `config()` thay cho `env()` (vốn trả null khi đã cache config), báo lỗi tiếng Việt kèm đúng con số.
  * Endpoint mới `GET /api/settings/documents` trả `max_mb`, `max_bytes`, `extensions`, `large_document_pages`.
  * **PHP:** lệnh khởi động container `api` ghi `upload_max_filesize = N M` và `post_max_size = N+1 M`.
  * **Nginx:** `frontend/docker-entrypoint.d/40-upload-limit.sh` ghi `client_max_body_size N+1 m` lúc khởi động (image nginx tự chạy script này; Dockerfile bỏ ký tự CRLF của checkout Windows).
  * `docker-compose.yml` và `.env.example` đổi `DOCUMENT_MAX_KB` thành `DOCUMENT_MAX_MB`. **Lưu ý:** `.env` trên máy anh vẫn còn `DOCUMENT_MAX_KB=10240`. Dòng này không còn được dùng, có thể xóa; muốn đổi giới hạn thì thêm `DOCUMENT_MAX_MB=…`.
  * Vue: dropzone và tab Tài liệu đọc giới hạn từ API; không còn chuỗi "10 MB" ghi cứng.
* **S7, tài liệu lớn, N = 300 trang** (`DOCUMENT_LARGE_PAGES`):
  * Số đo thật: 2 giáo trình hiện có, ~105 trang mỗi cuốn, chỉ có 259–265 chunk phân cấp và xử lý trong 25–63 giây. Con số "926 chunk" trong prompt là từ thời chunking phẳng.
  * 300 trang ≈ 3 giáo trình. Khi chọn chế độ toàn tài liệu với tổng số trang vượt N, giao diện **cảnh báo** (không chặn) rằng quá trình có thể lâu và tốn nhiều lượt gọi AI. Tham số `max_pages` lúc xử lý tài liệu vẫn như cũ.
* **8a, trang không có chữ:**
  * `rag_pipeline._extract_pdf` thêm `text_pages`, `skipped_pages`, `skipped_page_numbers` (tối đa 500) vào metadata trích xuất. Chỉ thêm field; cột JSON `document_extractions.metadata` có sẵn nên **không có migration**.
  * Danh sách tài liệu trả `extraction_summary` (tổng trang, trang đã đọc, trang có chữ, trang không có chữ, số trang, số chunk). Tài liệu xử lý trước 8a trả `null` cho số trang không có chữ (không rõ, không phải 0).
  * Giao diện hiện "N/M trang không có chữ (có thể là ảnh), nội dung các trang này sẽ không được dùng" ở tab Tài liệu và ô chọn tài liệu nguồn. Khu upload ghi rõ hệ thống không đọc chữ trong ảnh (slide nên xuất PDF từ PowerPoint, sách scan nên OCR trước).
* **Kết quả test thật:**
  * PHPUnit **187 tests / 1133 assertions OK**. Thêm `DocumentUploadLimitsTest.php`; test cũ của Sprint 1 về file vượt giới hạn giờ dùng giới hạn từ config.
  * Pytest **113 passed** (thêm `test_empty_page_report.py`: PDF trộn trang có chữ và trang trắng dựng trong test).
  * `npm run build` thành công.
* **Kiểm tra trên stack** (sau `docker compose up -d --build ai api queue-worker generation-worker web`):
  * PHP trong container: `upload_max_filesize=50M`, `post_max_size=51M`. Nginx: log khởi động "client_max_body_size 51m (upload limit 50 MB)".
  * Upload qua `http://localhost:8080/api` vào khóa demo: **45 MB → 201**; **50,5 MB → 422** "Tệp vượt quá giới hạn tải lên 50 MB hoặc tải lên bị gián đoạn." (PHP chặn ở 50 MB, Laravel báo tiếng Việt); **55 MB → 413** từ Nginx.
  * PDF 6 trang có 2 trang trắng, xử lý thật: `extraction_summary` = 6 trang, 4 có chữ, 2 không có chữ (trang 3, 5), 1 chunk.
  * Đã xóa cả 2 tài liệu thử qua API và các file tạm.
* **Ngoài phạm vi (ghi chú, chưa làm):**
  * FastAPI đọc cả file vào bộ nhớ thay vì đọc theo luồng.
  * `php artisan serve` thay bằng PHP-FPM/Octane cho upload lớn và nhiều người dùng.
  * Chia job xử lý tài liệu theo cụm trang.
  * Nâng quota Gemini.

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
* **Nhánh:** `fix/slide-deck-outline` (tạo từ `main` sau PR #61).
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
* **Phải làm sau khi merge:** bấm "Xử lý lại" 13 bài giảng Software Process & Quality và 3 giáo trình. Dữ liệu cũ vẫn mang mục lục và chữ lỗi cho tới lúc đó. Mỗi bài giảng thêm 1 lời gọi Gemini để tóm tắt.
* **Chưa kiểm:** chưa tạo lại mindmap tổng quan sau khi xử lý lại (cần anh Triều Nguyên xử lý lại trên giao diện).
* **Không sửa:**
  * Toán rời rạc: mục "7. Mệnh đề phức hợp" ở trang 5 là dòng liệt kê bị nhận làm tiêu đề cấp 2 dưới Chương 1. Quy tắc tổng quát để loại nó sẽ ảnh hưởng các tiêu đề "1. …" thật của Triết học.
  * Bảng chân trị bị dàn thành chuỗi số: do pypdf đọc bảng thành văn bản thường.
  * Triết học: không còn bookmark rác trong dữ liệu hiện tại (42 mục); mục rỗng "B. NỘI DUNG" không ảnh hưởng.
  * Tài liệu không có mục mà rất dài (ví dụ bản scan 200 trang) cũng thành một mục: tóm tắt một lần cho cả tài liệu, tối đa 12 ý chính.
