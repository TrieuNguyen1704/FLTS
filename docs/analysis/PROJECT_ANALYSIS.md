# FLTS — Báo cáo phân tích dự án (Project Knowledge Report)

| Thuộc tính | Giá trị |
|---|---|
| Trạng thái | **Bản phân tích đầu vào.** Không phải tài liệu kỹ thuật cuối cùng và chưa qua phê duyệt |
| Ngày khảo sát | 04/11/2026 |
| Mốc mã nguồn | `main` tại `201e37e` (PR #31) |
| Phương pháp | Đọc tĩnh tài liệu và mã nguồn. **Không chạy** ứng dụng, Docker, migration hay bộ test |
| Bảo mật | Không đọc file `.env`. Không ghi secret, API key, mật khẩu hay thông tin liên hệ cá nhân vào tài liệu này |

**Quy ước phân loại**

| Nhãn | Ý nghĩa |
|---|---|
| `IMPLEMENTED` | Có bằng chứng trong source code |
| `DOCUMENTED_ONLY` | Có trong tài liệu, chưa xác nhận được là đã triển khai |
| `CODE_ONLY` | Có trong code, chưa được tài liệu hóa ở mức đặc tả |
| `UNKNOWN` | Chưa đủ bằng chứng để kết luận |

> `IMPLEMENTED` chỉ có nghĩa là **có code**. Nhãn này không khẳng định chức năng đã đạt acceptance criteria hay chạy đúng ở runtime. Các kết quả kiểm thử được nhắc đến đều do tài liệu của nhóm ghi lại, không phải do lần khảo sát này chạy.

## Phạm vi khảo sát và độ bao phủ

| Khu vực | Đọc toàn bộ | Đọc một phần (chữ ký hàm, grep, diff) | Chưa đọc |
|---|---|---|---|
| Hạ tầng | `docker-compose.yml`, 3 Dockerfile, `nginx.conf`, `ci.yml`, tên biến trong `.env.example` | | `.env` (cố ý bỏ qua) |
| Backend | `routes/api.php`, 2 middleware, toàn bộ 31 migration; controller: Auth, Course, Document, DocumentProcessing, LearningObject, SourcePreview, QuizAttempt, LecturerQuizResult, LearningEvent, BackgroundTask, AdminUser; toàn bộ `app/Services`; job `ProcessTeachingDocument`, `GenerateQuizLearningObject` | `FlashcardStudyController`, `LearningAnalyticsController`, `StudentProgressController`, `AdminDashboardController`, `AdminAuditLogController`; 3 job Generate còn lại; quan hệ Model; Mail; Seeder; config | Nội dung từng test |
| AI service | `main.py`, `app/config.py`, `app/security.py`, toàn bộ routers, schemas, services; `generators/quiz.py`, `generators/quality.py` | `rag_pipeline.py` (khoảng một nửa), `generators/document_outline.py` (80/182 dòng), `flashcard`, `mindmap`, `slides`, `evidence`, `mindmap_structure` (chữ ký hàm) | Nội dung từng test |
| Frontend | `router/index.js`, `services/api.js`, `stores/auth.js`; endpoint của mọi service | `stores/backgroundTasks.js`, `LoginView`, `LearningObjectVersionPanel`; kích thước toàn bộ view và component | Đa số view và component chưa đọc từng dòng |
| Tài liệu `.md` | `README`, `SESSION_HANDOVER`, `AntigravityTask`, `CODEBASE_GUIDE_VI`, các file `*_STATUS`, `PROJECT_PROGRESS`, `DEVELOPMENT`, `DEMO`, `RAG_INGESTION_RELIABILITY`, `LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE` | `PROJECT_CONTEXT.md` (dòng 1018–1339 chỉ xem tiêu đề); `SPRINT_2_EXECUTION_PLAN.md` (tiêu đề và grep); một số dòng dài trong tài liệu Sprint 3/4 bị cắt khi đọc | |
| Tài liệu tham chiếu | | Proposal, Project Plan, User Story (tìm từ khóa và đọc các mục liên quan; nội dung PB/US đối chiếu qua `PROJECT_CONTEXT.md`) | Hai file Sprint `.xlsx` chỉ xem tên sheet và phần đầu; `TemplateDocument.docx` chỉ xem heading |
| Runtime | | | MySQL, ChromaDB, cache SQLite, file upload, log, GitHub ruleset, Jira |

Vì vậy, báo cáo này **không** tuyên bố đã đọc toàn bộ repository.

---

## 1. Project Overview

**FLTS: A RAG-Based Learning Content Generation Platform for Flipped Learning** là đồ án Capstone C1SE.32 (CMU-SE 450, Đại học Duy Tân), thực hiện từ 03/09/2026 đến 05/12/2026 (`PROJECT_CONTEXT.md` §2).

Hệ thống giúp giảng viên chuyển tài liệu giảng dạy (PDF, DOC, DOCX) thành học liệu trước giờ lên lớp bằng RAG bám theo tài liệu nguồn. Bốn loại học liệu là Quiz, Flashcard, Mindmap và Interactive Slide. AI chỉ tạo **bản nháp**; giảng viên xem xét, chỉnh sửa và xuất bản; sinh viên chỉ học trên bản đã xuất bản.

| Tác nhân | Vai trò trong hệ thống | Bằng chứng |
|---|---|---|
| Lecturer | Quản lý khóa học và tài liệu, sinh, sửa, xuất bản học liệu, xem phân tích | `role:lecturer` trong `backend/routes/api.php` |
| Student | Ghi danh, học và làm bài trên học liệu đã xuất bản, xem tiến độ | `role:student` trong `backend/routes/api.php` |
| Administrator | Quản lý tài khoản, xem dashboard vận hành và audit log | `role:admin` trong `backend/routes/api.php` |
| Researcher | Dataset, ground truth, đánh giá thực nghiệm | Chỉ có trong tài liệu (`DOCUMENTED_ONLY`, xem §11.4) |

**Hiện trạng tóm tắt**

- Tầng sản phẩm đã có code cho cả chuỗi: tài khoản, khóa học, xử lý tài liệu, 4 loại học liệu, học tập, analytics và quản trị.
- Tầng nghiên cứu (PB40–42) chưa có artifact nào trong repo. Theo Project Plan, phần này thuộc Sprint 4 (06/11–19/11/2026), nên chưa thể coi là trễ hạn.
- Repo không có file SRS hay Architectural Drivers, dù Proposal liệt kê SRS và SAD là sản phẩm bàn giao (xem §11.1).

---

## 2. Technology Stack

Phiên bản lấy từ manifest và lockfile, được ưu tiên hơn tài liệu.

| Lớp | Công nghệ | Phiên bản | Bằng chứng |
|---|---|---|---|
| Frontend | Vue 3, Vue Router, Vite, KaTeX, CSS tự viết | Vue 3.5.43, Router 4.5.0, Vite 5.4.21, KaTeX 0.19.0 | `frontend/package.json`, `package-lock.json` |
| Web server | Nginx (SPA fallback, proxy `/api`) | 1.27-alpine | `frontend/Dockerfile`, `frontend/nginx.conf` |
| Backend | Laravel, PHP, Eloquent | Laravel 12.69.2, PHP runtime 8.4 (`composer.json` cho phép `^8.2`) | `backend/composer.lock`, `backend/Dockerfile` |
| Hàng đợi | Laravel database queue, 2 worker | | `docker-compose.yml`, `backend/config/queue.php` |
| AI service | Python, FastAPI, Uvicorn, Pydantic | Python 3.12, FastAPI 0.115.0, Uvicorn 0.30.6 | `ai-service/Dockerfile`, `requirements.txt` |
| Trích xuất tài liệu | pypdf, python-docx, antiword | pypdf 5.0.1, python-docx 1.1.2 | `ai-service/requirements.txt`, `rag_pipeline.py` |
| CSDL quan hệ | MySQL; SQLite in-memory khi test | MySQL 8.4 | `docker-compose.yml`, `backend/phpunit.xml` |
| CSDL vector | ChromaDB (HTTP, cosine) | 0.5.23 | `docker-compose.yml`, `app/services/vector_store.py` |
| Cache generation | SQLite trên volume `ai_cache` | | `app/services/grounding.py` |
| LLM và embedding | Google Gemini qua `google-genai` | SDK 2.28.0; mặc định `gemini-embedding-2` (768 chiều), `gemini-3.5-flash-lite` | `app/config.py`, `app/services/gemini.py` |
| Lặp lại ngắt quãng | Thư viện `fsrs` | 6.3.2 | `app/services/fsrs.py` |
| Email | SMTP; Mailpit khi local | Mailpit v1.22 | `docker-compose.yml`, `backend/app/Mail/` |
| Kiểm thử | PHPUnit, Pytest | PHPUnit 11.5.56, Pytest 8.3.3 | `backend/composer.lock`, `requirements.txt` |
| CI | GitHub Actions | | `.github/workflows/ci.yml` |
| Triển khai | Docker Compose | | `docker-compose.yml` |

**Không có trong dependency:** Laravel Sanctum, thư viện JWT, Pinia, Tailwind, PyMuPDF, thư viện re-ranking.

---

## 3. Repository Structure

276 file được Git theo dõi: `backend` 128, `frontend` 68, `ai-service` 49, `docs` 22, còn lại 9.

| Khu vực | Số file code | Số dòng |
|---|---|---|
| `backend/app` | 51 | 5.166 |
| `backend/database` | 32 | 932 |
| `backend/routes` | 1 | 100 |
| `backend/tests` | 14 | 2.393 |
| `ai-service` (gồm test) | 46 | 4.817 |
| `frontend/src` (`.vue`, `.js`; chưa tính CSS) | 61 | 8.281 |

```text
FLTS/
├── docker-compose.yml          # 8 service, 4 named volume
├── .github/workflows/ci.yml    # php -l, PHPUnit, build frontend
├── .env.example                # Mẫu biến môi trường
├── README.md, PROJECT_CONTEXT.md, SESSION_HANDOVER.md, AntigravityTask.md
├── backend/                    # Laravel API
│   ├── routes/api.php          # Toàn bộ REST API (71 route)
│   ├── app/Http/Controllers/   # 16 controller
│   ├── app/Http/Middleware/    # AuthenticateToken, EnsureRole
│   ├── app/Jobs/               # 5 queue job
│   ├── app/Services/           # RagService, FsrsService, LearningEventRecorder
│   ├── app/Models/, app/Mail/
│   ├── database/migrations/    # 31 migration
│   └── tests/Feature/          # 12 file, 67 test
├── ai-service/                 # FastAPI nội bộ
│   ├── main.py                 # Tạo app và gắn router
│   ├── rag_pipeline.py         # Trích xuất, làm sạch, outline, chunking
│   ├── app/{routers,schemas,services,generators}/
│   └── tests/                  # 10 file, 61 test
├── frontend/src/
│   ├── router/, stores/, services/, layouts/, utils/, assets/
│   ├── views/                  # 25 file
│   └── components/             # 17 file
├── docs/                       # Trạng thái, bằng chứng, kế hoạch theo Sprint
│   └── reference/              # Proposal, Project Plan, User Story, workbook Sprint
└── sample_document/            # Mẫu tài liệu và nơi lưu bản nháp theo quy trình nhóm
```

Số test được đếm tĩnh bằng grep, không phải kết quả chạy.

---

## 4. Current Architecture

### 4.1. Tổng quan

Kiến trúc gồm SPA, API nghiệp vụ, worker bất đồng bộ và AI service nội bộ. Laravel giữ quyền nghiệp vụ và phân quyền; FastAPI chỉ thực thi tác vụ AI và không truy cập MySQL.

```mermaid
flowchart LR
  B[Browser] -->|":8080"| W["web: Nginx + Vue SPA"]
  W -->|"/api proxy"| A["api: Laravel"]
  A --> M[("mysql")]
  A --> F[("document_storage")]
  A -->|"đẩy job"| M
  QW["queue-worker<br/>documents, default"] --> M
  GW["generation-worker<br/>generation"] --> M
  QW --> F
  A -->|"Bearer AI_SERVICE_TOKEN"| AI["ai: FastAPI"]
  QW -->|"Bearer AI_SERVICE_TOKEN"| AI
  GW -->|"Bearer AI_SERVICE_TOKEN"| AI
  AI --> C[("chroma")]
  AI --> S[("ai_cache: SQLite")]
  AI --> G["Google Gemini API"]
  A -->|SMTP| MP["mailpit hoặc SMTP ngoài"]
```

### 4.2. Container và cấu hình triển khai

| Service | Image/Build | Cổng host | Volume | Vai trò |
|---|---|---|---|---|
| `web` | `./frontend` | 8080 | | Phục vụ SPA, proxy `/api` |
| `api` | `./backend` | 8000 | `document_storage` | REST API; khi khởi động chạy migrate, seed và `artisan serve` |
| `queue-worker` | `./backend` | | `document_storage` | Queue `documents,default`, `--timeout=600` |
| `generation-worker` | `./backend` | | | Queue `generation`, `--timeout=1800` |
| `ai` | `./ai-service` | 8001 | `ai_cache` | Trích xuất, embedding, truy xuất, sinh học liệu, FSRS |
| `chroma` | `chromadb/chroma:0.5.23` | 8002 | `chroma_data` | Kho vector |
| `mysql` | `mysql:8.4` | 3306 | `mysql_data` | Dữ liệu nghiệp vụ và hàng đợi |
| `mailpit` | `axllent/mailpit:v1.22` | 8025 | | Hộp thư local |

Cấu hình trong repo chỉ phục vụ môi trường local: `APP_ENV=local`, `APP_DEBUG=true` (`docker-compose.yml:24`). Repo không có cấu hình HTTPS, reverse proxy production, secret manager, backup hay manifest cho nơi hosting cụ thể.

### 4.3. Lưu trữ theo trách nhiệm

| Nơi lưu | Nội dung | Chủ quản lý |
|---|---|---|
| MySQL | Tài khoản, khóa học, metadata tài liệu, text trích xuất, chunk, học liệu, bài làm, sự kiện, audit, hàng đợi | Laravel |
| `document_storage` | File gốc tại `storage/app/documents/{course_id}/{uuid}.{ext}` | Laravel |
| Chroma `flts_document_chunks` | Vector đang dùng để truy xuất | FastAPI |
| Chroma `flts_document_chunks_staging` | Checkpoint embedding theo batch | FastAPI |
| SQLite `generation_cache` | Kết quả generation đã qua kiểm định | FastAPI |
| `localStorage` trình duyệt | Bearer token, thông tin user | Vue |

Nội dung chunk được ghi ở cả MySQL và Chroma. Laravel điều phối tính nhất quán bằng trình tự staging, promote và finalize (xem §9.2).

### 4.4. Phụ thuộc giữa các module

```text
Vue views → stores, services → api.js → Laravel routes → middleware → controllers
controllers → Models, Jobs, RagService, FsrsService, LearningEventRecorder
Jobs → RagService → FastAPI routers → generators → services → Chroma, Gemini, SQLite
FastAPI routers (documents) → services/ingestion → rag_pipeline
```

- Chỉ `services/api.js` gọi `fetch`, nên frontend có một cổng HTTP duy nhất (đã xác nhận bằng grep).
- Laravel không kết nối trực tiếp tới Chroma hay Gemini. Mọi lời gọi đi qua `RagService` và `FsrsService`.
- **Flashcard Review phụ thuộc AI service lúc chạy**, vì `FlashcardStudyController@review` gọi `FsrsService`. Nếu `ai` ngừng hoạt động, sinh viên không ghi nhận được lượt ôn tập.
- `app/services/grounding.py` import `generators/mindmap_structure` trong khi generators cũng import services, nên hai lớp này phụ thuộc lẫn nhau.

### 4.5. Tích hợp bên ngoài

| Tích hợp | Mục đích | Bằng chứng | Ghi chú |
|---|---|---|---|
| Google Gemini | Embedding, sinh nội dung có cấu trúc | `app/services/gemini.py` | Điểm phụ thuộc bên ngoài chính; có xử lý 429 và 503 |
| SMTP | Email chào mừng, đặt lại mật khẩu | `AuthController`, `backend/app/Mail/` | Nhà cung cấp thực tế nằm trong `.env`: `UNKNOWN` |
| GitHub Actions | CI | `.github/workflows/ci.yml` | |
| Jira | Quản lý dự án | Chỉ có trong `SESSION_HANDOVER.md` | Không kiểm chứng được từ repo |

---

## 5. Module Inventory

### 5.1. Backend

| Module | File chính | Trách nhiệm |
|---|---|---|
| Xác thực | `AuthController` | Đăng ký, đăng nhập, đăng xuất, đặt lại mật khẩu |
| Quản trị | `AdminDashboardController`, `AdminUserController`, `AdminAuditLogController` | Số liệu vận hành, quản lý tài khoản, audit |
| Khóa học | `CourseController` | CRUD, ghi danh, mã tham gia, xóa khóa học có dọn vector |
| Tài liệu | `DocumentController` | Tải lên, tìm kiếm, tải xuống, xóa |
| Xử lý RAG | `DocumentProcessingController`, `ProcessTeachingDocument` | Tạo processing run, retry, xem trạng thái, tìm thử, evidence prototype |
| Học liệu | `LearningObjectController` (881 dòng) | Sinh, retry, regenerate, sửa, version, restore, publish, archive, xóa |
| Sinh nền | `Generate{Quiz,Flashcard,Mindmap,Slide}LearningObject` | Gọi AI service, lưu version vào MySQL |
| Xem trước nguồn | `LearningObjectSourcePreviewController` | Kiểm tra nguồn trước khi cho phép tạo |
| Quiz | `QuizAttemptController`, `LecturerQuizResultController` | Làm bài, lưu nháp, deadline, chấm điểm, báo cáo |
| Flashcard | `FlashcardStudyController`, `FsrsService` | Phiên học, FSRS, đánh dấu sao, bài kiểm tra |
| Theo dõi học tập | `LearningEventController`, `LearningEventRecorder` | Ghi sự kiện có chống trùng |
| Phân tích | `LearningAnalyticsController`, `StudentProgressController` | Báo cáo cho giảng viên, tiến độ cho sinh viên |
| Tác vụ nền | `BackgroundTaskController` | Gộp tiến trình xử lý và sinh học liệu |
| Cổng AI | `RagService`, `RagServiceException` | Gọi FastAPI, ánh xạ lỗi thành thông điệp an toàn |

Repo không dùng FormRequest hay Policy. Validation và kiểm tra quyền sở hữu nằm trực tiếp trong từng controller, qua các hàm private như `ensureOwner`.

### 5.2. AI service

| Module | Trách nhiệm |
|---|---|
| `main.py` | Tạo app, đăng ký xử lý `PipelineError`, gắn router |
| `app/security.py` | `require_service_token`: từ chối khi token rỗng hoặc sai |
| `rag_pipeline.py` | Trích xuất PDF, DOCX, DOC; `clean_text`; `infer_document_outline`; `chunk_text` (mặc định 420 từ, overlap 60, chiến lược `sentence-structure-v2`) |
| `services/ingestion.py` | Khóa theo document, staging, promote, finalize |
| `services/gemini.py` | Client, phân loại lỗi, retry, `embed`, `generate_structured_content` |
| `services/vector_store.py` | Collection, metadata chunk, che email, xóa vector |
| `services/retrieval.py` | `search_collection`, đọc toàn tài liệu, `source_preview` |
| `services/grounding.py` | Cache SQLite, kiểm tra citation, sinh lại có giới hạn |
| `services/citations.py` | Ánh xạ citation index sang metadata thật |
| `services/fsrs.py` | Tính lịch ôn tập, không dùng Gemini hay Chroma |
| `generators/*` | Prompt và kiểm định cho từng loại học liệu; `document_outline` (map toàn tài liệu); `mindmap_structure` (dựng cây); `quality` (quality gate) |
| `schemas/*` | Model Pydantic cho request, bản nháp từ Gemini, response |

### 5.3. Frontend

| Nhóm | File | Ghi chú |
|---|---|---|
| Khởi động | `main.js`, `App.vue`, `layouts/AppShell.vue` | |
| Điều hướng | `router/index.js` | 27 route; guard theo role, chỉ phục vụ trải nghiệm người dùng |
| Trạng thái | `stores/auth.js`, `backgroundTasks.js`, `taskTransitions.js`, `toast` | `reactive()` tự viết, không dùng Pinia |
| Gọi API | `services/*.js` | 9 service nghiệp vụ dùng chung `api.js` |
| Xác thực | `LoginView`, `RegisterView`, `PasswordRecoveryView` | `LoginView` có nút điền tài khoản demo |
| Lecturer | `LecturerDashboardView`, `CourseManagementView`, `CourseDetailView` (1.473 dòng), `LearningObjectsView` (944 dòng), 4 editor, `QuizResultsView`, `CourseAnalyticsView` | |
| Student | `StudentDashboardView`, `StudentCourseView`, `StudentProgressView`, `QuizAttemptView`, `StudentFlashcardView`, `StudentMindmapView`, `StudentSlideView` | |
| Admin | `AdminDashboardView`, `AdminUsersView`, `AdminAuditLogView` | |
| Thành phần học liệu | `FlashcardPlayer`, `MindmapViewer`, `MindmapNodeEditor`, `SlidePlayer`, `MathText`, `LearningObjectVersionPanel` | |
| Thành phần dùng chung | `BaseButton`, `BaseInput`, `AppModal`, `AppToast`, `AppState`, `AppSidebar`, `AppTopbar`, `CourseCard`, `FileDropzone`, `StatusBadge`, `BackgroundTaskCenter` | |

Biến `VITE_API_BASE_URL` được đọc trong `services/api.js`, mặc định `/api`.

---

## 6. API Inventory

### 6.1. Laravel API công khai (71 route, tiền tố `/api`)

Nguồn: `backend/routes/api.php`. Chữ "Chủ" nghĩa là Lecturer sở hữu khóa học (controller kiểm tra thêm). Chữ "Ghi danh" nghĩa là Student đã ghi danh vào khóa học.

**Không cần xác thực (5)**

| Method | Path | Xử lý |
|---|---|---|
| GET | `/health` | Closure |
| POST | `/auth/register` | `AuthController@register` |
| POST | `/auth/login` | `AuthController@login` |
| POST | `/auth/password-reset/request` | `AuthController@requestPasswordReset` |
| POST | `/auth/password-reset` | `AuthController@resetPassword` |

**Phiên làm việc (2)**, mọi role: `GET /auth/me`, `POST /auth/logout`.

**Quản trị (5)**, `role:admin`

| Method | Path | Xử lý |
|---|---|---|
| GET | `/admin/dashboard` | `AdminDashboardController` |
| GET | `/admin/users` | `AdminUserController@index` |
| GET, PATCH | `/admin/users/{user}` | `@show`, `@update` |
| GET | `/admin/audit-logs` | `AdminAuditLogController@index` |

**Khóa học và ghi danh (12)**

| Method | Path | Quyền | Xử lý (`CourseController`) |
|---|---|---|---|
| GET | `/courses` | Mọi role, kết quả lọc theo role | `@index` |
| GET | `/courses/{course}` | Admin, Chủ, Ghi danh | `@show` |
| POST | `/courses` | Lecturer | `@store` |
| PATCH, DELETE | `/courses/{course}` | Chủ | `@update`, `@destroy` |
| GET | `/courses/{course}/students` | Chủ | `@students` |
| GET | `/courses/{course}/students/available` | Chủ | `@availableStudents` |
| POST | `/courses/{course}/enrollments` | Chủ | `@enroll` |
| DELETE | `/courses/{course}/enrollments/{student}` | Chủ | `@unenroll` |
| POST | `/courses/join` | Student | `@join` |
| POST | `/courses/{course}/enrollment-code/regenerate` | Chủ | `@regenerateEnrollmentCode` |
| PATCH | `/courses/{course}/enrollment-code/toggle` | Chủ | `@toggleEnrollment` |

**Tác vụ nền (1):** `GET /background-tasks` (Lecturer, `BackgroundTaskController@index`).

**Tài liệu và RAG (9)**, đều dành cho Chủ

| Method | Path | Xử lý |
|---|---|---|
| GET, POST | `/courses/{course}/documents` | `DocumentController@index`, `@store` |
| GET | `/courses/{course}/documents/{document}/download` | `@download` |
| DELETE | `/courses/{course}/documents/{document}` | `@destroy` |
| POST | `/courses/{course}/documents/{document}/processing-runs` | `DocumentProcessingController@start` |
| POST | `/courses/{course}/documents/{document}/processing-runs/retry` | `@retry` |
| GET | `/courses/{course}/documents/{document}/processing` | `@show` |
| POST | `/courses/{course}/retrieval-tests` | `@search` |
| POST | `/courses/{course}/evidence-prototypes` | `@generateEvidence` |

**Học liệu (15)**, tiền tố `/courses/{course}/learning-objects`, `LearningObjectController` trừ khi ghi khác

| Method | Path | Quyền | Xử lý |
|---|---|---|---|
| GET | `/` | Chủ, Ghi danh (Student chỉ thấy bản published) | `@index` |
| GET | `/{learningObject}` | Chủ, Ghi danh | `@show` |
| POST | `/source-preview` | Chủ | `LearningObjectSourcePreviewController@store` |
| POST | `/quizzes`, `/flashcards`, `/mindmaps`, `/slides` | Chủ | `@storeQuiz`, `@storeFlashcards`, `@storeMindmap`, `@storeSlides` (trả 202) |
| POST | `/{learningObject}/generation-runs/retry` | Chủ | `@retryGeneration` |
| POST | `/{learningObject}/regenerate` | Chủ | `@regenerate` |
| GET | `/{learningObject}/versions` | Chủ | `@versions` |
| POST | `/{learningObject}/versions/{version}/restore` | Chủ | `@restoreVersion` |
| PATCH, DELETE | `/{learningObject}` | Chủ | `@update`, `@destroy` |
| POST | `/{learningObject}/publish`, `/archive` | Chủ | `@publish`, `@archive` |

**Quiz (6)**, tiền tố `/courses/{course}/learning-objects/{learningObject}`

| Method | Path | Quyền | Xử lý |
|---|---|---|---|
| POST, GET | `/quiz-attempts` | Ghi danh | `QuizAttemptController@start`, `@history` |
| PATCH | `/quiz-attempts/{attempt}` | Ghi danh, chủ bài làm | `@saveDraft` |
| POST | `/quiz-attempts/{attempt}/submit` | Ghi danh, chủ bài làm | `@submit` |
| GET | `/quiz-results` | Chủ | `LecturerQuizResultController@index` |
| GET | `/quiz-results/attempts/{attempt}` | Chủ | `@show` |

**Flashcard (8)**, Ghi danh, cùng tiền tố, `FlashcardStudyController`

| Method | Path | Xử lý |
|---|---|---|
| GET | `/flashcard-study` | `@dashboard` |
| POST | `/flashcard-study/sessions` | `@startSession` |
| POST | `/flashcard-study/reviews` | `@review` |
| PATCH | `/flashcard-study/cards/{cardUuid}/star` | `@toggleStar` |
| POST, GET | `/flashcard-tests` | `@startTest`, `@testHistory` |
| PATCH | `/flashcard-tests/{attempt}` | `@saveTestDraft` |
| POST | `/flashcard-tests/{attempt}/submit` | `@submitTest` |

**Sự kiện, tiến độ, phân tích (8)**

| Method | Path | Quyền | Xử lý |
|---|---|---|---|
| POST | `/courses/{course}/learning-objects/{learningObject}/events` | Ghi danh | `LearningEventController@store` |
| GET | `/student/progress` | Student | `StudentProgressController@dashboard` |
| GET | `/student/courses/{course}/progress` | Ghi danh | `@course` |
| GET | `/courses/{course}/learning-analytics` | Chủ | `LearningAnalyticsController@show` |
| GET | `/courses/{course}/learning-analytics/students` | Chủ | `@students` |
| GET | `/courses/{course}/learning-analytics/students/{student}` | Chủ | `@student` |
| GET | `/courses/{course}/learning-analytics/learning-objects/{learningObject}` | Chủ | `@learningObject` |
| GET | `/courses/{course}/learning-analytics/activity` | Chủ | `@activity` |

Ngoài ra `bootstrap/app.php` đăng ký route health `/up` của framework.

### 6.2. FastAPI nội bộ (15 route)

Mọi route trừ `/health` đều yêu cầu `Authorization: Bearer <AI_SERVICE_TOKEN>`.

| Method | Path | Xử lý | Bên gọi |
|---|---|---|---|
| GET | `/health` | `system.health` | Docker healthcheck |
| POST | `/internal/v1/documents/process` | `documents.process_document` | `RagService::processDocument` |
| GET | `/internal/v1/documents/{id}/processing-status` | `get_document_processing_status` | `documentProcessingStatus` |
| DELETE | `/internal/v1/documents/{id}/vectors` | `delete_document_vectors` | `deleteDocumentVectors` |
| DELETE | `/internal/v1/courses/{id}/vectors` | `delete_course_vectors` | `deleteCourseVectors` |
| DELETE | `/internal/v1/documents/{id}/processing-runs/{run}/vectors` | `delete_processing_run_vectors` | `deleteProcessingRunVectors` |
| DELETE | `/internal/v1/documents/{id}/processing-runs/{run}/finalize/{checkpoint}` | `finalize_document_ingestion` | `finalizeDocumentIngestion` |
| POST | `/internal/v1/retrieval/search` | `retrieval_search` | `search` |
| POST | `/internal/v1/retrieval/source-preview` | `source_preview` | `previewSources` |
| POST | `/internal/v1/evidence/generate` | `generate_evidence` | `generateEvidence` |
| POST | `/internal/v1/generation/quiz` | `generate_quiz` | `generateQuiz` |
| POST | `/internal/v1/learning-objects/generate-flashcards` | `generate_flashcards` | `generateFlashcards` |
| POST | `/internal/v1/learning-objects/generate-mindmap` | `generate_mindmap` | `generateMindmap` |
| POST | `/internal/v1/learning-objects/generate-slides` | `generate_slides` | `generateSlides` |
| POST | `/internal/v1/fsrs/schedule` | `schedule_fsrs_review` | `FsrsService::review` |

Quy ước lỗi của FastAPI là `{detail: {code, message, stage}}` (`main.py`). `RagService::unwrap` đổi lỗi này thành thông điệp an toàn trước khi trả cho trình duyệt.

---

## 7. Database Overview

### 7.1. Bảng MySQL

31 migration tạo **26 bảng** (`backend/database/migrations/`). Repo không có sơ đồ ERD.

| Nhóm | Bảng | Điểm chính |
|---|---|---|
| Danh tính | `users` | `role`: admin, lecturer, student; `account_status`: active, suspended; `api_token_hash` duy nhất, nullable |
| | `password_reset_tokens` | Khóa chính là email; lưu hash; có `expires_at` |
| | `admin_audit_logs` | Giá trị trước và sau, IP, user-agent; khóa ngoại `nullOnDelete` |
| Khóa học | `courses` | `lecturer_id`, `code`, `enrollment_code` duy nhất, `is_enrollment_open` |
| | `course_enrollments` | Duy nhất theo (`course_id`, `student_id`) |
| Tài liệu | `teaching_documents` | `processing_status`: uploaded_pending_processing, processing, processed, failed; `latest_processing_run_id` |
| | `document_processing_runs` | `attempt_number`, `status`, `stage`, `pipeline_config`, `error_detail` |
| | `document_extractions` | Quan hệ 1-1 với run; `normalized_text` |
| | `document_sections` | Cây mục lục; `detection_source`, `confidence` |
| | `document_chunks` | Nội dung, locator, page span, `heading_path`, `chunking_strategy`, `content_hash` |
| | `document_vector_references` | `vector_id` duy nhất, `embedding_model`, `dimensions` |
| Học liệu | `learning_objects` | `type`: quiz, flashcard, mindmap, slide; `status`: draft, published, archived; `published_version_id` |
| | `learning_object_versions` | `version_number`, `content_payload` (JSON), `generation_params`, `change_type` |
| | `learning_object_generation_runs` | `request_id` duy nhất, `attempt_number`, `status`, `error_code` |
| Quiz | `quizzes` | Quan hệ 1-1 với version đã materialize; `time_limit_minutes`, `passing_score` |
| | `quiz_questions`, `quiz_options` | Hiện chỉ có `single_choice`; `is_correct` nằm ở option |
| | `quiz_attempts`, `quiz_attempt_answers` | `attempt_number`, `expires_at`, `draft_answers`, `auto_submitted` |
| Flashcard | `flashcard_progress` | Trạng thái FSRS theo (student, object, `card_uuid`) |
| | `flashcard_study_sessions` | `mode`: browse, review, learn, test |
| | `flashcard_review_logs` | `request_id` duy nhất, rating, trạng thái trước và sau |
| | `flashcard_test_attempts` | `question_snapshot`, `draft_answers`, `score` |
| Phân tích | `learning_events` | `event_type`, `request_id` duy nhất, `metadata`, `occurred_at` |
| Hàng đợi | `jobs`, `failed_jobs` | Laravel database queue |

### 7.2. Mô hình dữ liệu cần lưu ý

- **Nội dung học liệu đa hình.** Mindmap, Slide và Flashcard không có bảng riêng; nội dung nằm trong `learning_object_versions.content_payload`:
  - Flashcard: `{cards: [...]}`
  - Mindmap: `{root, markdown}`
  - Slide: `{slides: [...]}`
- **Quiz có hai dạng lưu trữ.** Snapshot JSON nằm trong version, còn dạng chuẩn hóa `quizzes/questions/options` được tạo khi sinh bản đầu hoặc khi publish. Nhờ vậy, bài làm cũ vẫn trỏ về đúng phiên bản Quiz.
- **Bản phục vụ sinh viên** được xác định bằng `learning_objects.published_version_id`, không phải version mới nhất.
- **Xóa theo cascade.** Xóa course hoặc learning object sẽ xóa theo version, Quiz, bài làm, tiến độ Flashcard. Riêng `learning_events.learning_object_id` là `nullOnDelete`.

### 7.3. Máy trạng thái

```text
Tài liệu:     uploaded_pending_processing → processing → processed | failed (failed → retry → processing)
Processing run: status  queued → processing → processed | failed
                stage   queued → extracting → persisting → completed | failed
Generation run: queued → generating → completed | failed
Học liệu:     draft → published → archived
              (version mới có thể tồn tại song song với bản đang published)
Bài Quiz:     in_progress → completed (có thể auto_submitted)
```

### 7.4. Dữ liệu ngoài MySQL

| Kho | Cấu trúc | Bằng chứng |
|---|---|---|
| Chroma active | ID `{document}:{run}:{chunk}`; metadata gồm `course_id`, `document_id`, `document_name`, locator, page span, `heading_path`, `chunk_index`, `processing_run_id`, `checkpoint_id` | `vector_store.chunk_metadata`, `ingestion.process_document_content` |
| Chroma staging | ID `stage:{document}:{checkpoint[:20]}:{chunk}` | `ingestion.process_document_content` |
| SQLite | `generation_cache(cache_key, payload_json, created_at)`; khóa là SHA-256 của model, prompt version, stage, schema, instruction | `grounding.structured_generation_cache_key` |

---

## 8. Authentication & Authorization

### 8.1. Xác thực

| Cơ chế | Hiện thực | Bằng chứng |
|---|---|---|
| Bearer token tự quản lý | Chuỗi ngẫu nhiên 64 ký tự; DB chỉ lưu SHA-256 | `AuthController@login`, `AuthenticateToken` |
| Một token cho mỗi tài khoản | Đăng nhập mới ghi đè token cũ | `users.api_token_hash` |
| Không có hạn dùng | Token chỉ mất hiệu lực khi đăng xuất, đăng nhập lại, đặt lại mật khẩu, đổi role hoặc tạm khóa | `AuthController`, `AdminUserController@update` |
| Lưu ở trình duyệt | `localStorage` | `frontend/src/stores/auth.js` |
| Mật khẩu | `Hash::make`, tối thiểu 8 ký tự, có xác nhận | `AuthController@register` |
| Đặt lại mật khẩu | Token 64 ký tự, lưu hash, hết hạn sau 1 giờ, xóa sau khi dùng; phản hồi trung lập | `AuthController@requestPasswordReset`, `@resetPassword` |
| Tạm khóa tài khoản | Middleware từ chối và xóa token | `AuthenticateToken` |
| Dịch vụ với dịch vụ | Bearer `AI_SERVICE_TOKEN`; thiếu cấu hình thì từ chối | `app/security.py` |

### 8.2. Phân quyền

Phân quyền gồm ba lớp, và chỉ hai lớp đầu là ranh giới bảo mật:

1. **Route:** `auth.token`, `role:*` (`backend/bootstrap/app.php`, `routes/api.php`).
2. **Tài nguyên:** kiểm tra chủ sở hữu, ghi danh và quan hệ cha-con trong controller, ví dụ `ensureOwner`, `ensureCourseAccess`, `ensureObjectCourse`, `ensureAttemptOwner`.
3. **Giao diện:** `router.beforeEach` chỉ phục vụ điều hướng.

| Hành động | Admin | Lecturer | Student |
|---|---|---|---|
| Quản lý tài khoản, xem audit | Có | Không | Không |
| Xem danh sách khóa học | Tất cả | Của mình | Đã ghi danh |
| Sửa, xóa khóa học; quản lý ghi danh | Không | Chủ | Không |
| Tài liệu và xử lý RAG | Không | Chủ | Không |
| Sinh, sửa, xuất bản học liệu | Không | Chủ | Không |
| Xem nội dung học liệu | Không | Chủ, gồm bản nháp | Ghi danh, chỉ bản published |
| Làm Quiz, học Flashcard, ghi sự kiện | Không | Không | Ghi danh |
| Xem kết quả và phân tích khóa học | Không | Chủ | Không |
| Tự ghi danh bằng mã | Không | Không | Có |

**Biện pháp bảo vệ dữ liệu đã có code**

- Student không nhận `is_correct`, `explanation`, `citations` trước khi nộp bài (`LearningObjectController::detail`, `QuizAttemptController::studentQuiz`).
- Speaker notes bị loại khỏi response cho Student (`LearningObjectController::slidePayload`).
- Bài nộp muộn chỉ được chấm từ bản nháp đã lưu trước hạn (`QuizAttemptController@submit`).
- Option được chọn phải thuộc đúng câu hỏi (`QuizAttemptController::validatedAnswers`).
- Admin không thể tự đổi quyền của mình hoặc loại bỏ Admin đang hoạt động cuối cùng (`AdminUserController@update`).
- Citation từ Gemini chỉ là chỉ số, server mới ánh xạ sang nguồn thật (`services/citations.py`).

Xem các lỗ hổng phân quyền và lộ dữ liệu ở §12.2.

---

## 9. Main Business Flows

### 9.1. Đăng ký và đăng nhập

1. `RegisterView` gọi `POST /auth/register`. Chỉ cho chọn `lecturer` hoặc `student`, sau đó gửi `WelcomeMail` (lỗi gửi mail không chặn đăng ký).
2. `LoginView` → `authStore.login` → `POST /auth/login`. Token được lưu vào `localStorage`.
3. `router.beforeEach` gọi `authStore.initialize`, xác minh lại token qua `/auth/me`.

### 9.2. Xử lý tài liệu

```mermaid
sequenceDiagram
  participant L as Lecturer
  participant A as Laravel API
  participant Q as queue-worker
  participant F as FastAPI
  participant C as Chroma
  participant G as Gemini
  L->>A: POST documents (lưu file, uploaded_pending_processing)
  L->>A: POST processing-runs
  A-->>L: 202, run queued
  A->>Q: ProcessTeachingDocument (queue documents)
  Q->>F: POST documents/process (file)
  F->>F: Trích xuất, làm sạch, outline, chunk, tính checkpoint
  loop Theo batch 40 chunk còn thiếu
    F->>G: Embedding
    F->>C: Upsert staging
  end
  F->>C: Promote sang active khi đủ chunk
  F-->>Q: Extraction, sections, chunks, ingestion
  Q->>Q: Transaction MySQL, đánh dấu processed
  Q->>F: Finalize (xóa vector cũ và checkpoint)
```

- Checkpoint là SHA-256 của document, model, `max_pages` và hash các chunk, nên retry chỉ embed phần còn thiếu.
- `ACTIVE_DOCUMENT_PROCESSING` là khóa trong tiến trình, trả 409 nếu tài liệu đang được xử lý.
- Nếu ghi MySQL lỗi, chỉ vector của run hiện tại bị xóa. Nếu finalize lỗi, run vẫn là `processed` và được đánh dấu `ingestion_cleanup_pending`.
- PDF scan trả `NO_EXTRACTABLE_TEXT`; hệ thống không có OCR.

Bằng chứng: `DocumentProcessingController`, `ProcessTeachingDocument`, `services/ingestion.py`, `rag_pipeline.py`.

### 9.3. Sinh học liệu

1. Lecturer kiểm tra nguồn qua `POST source-preview`. Giao diện chỉ mở nút Tạo khi có kết quả preview mới và không phải `insufficient` (theo `LEARNING_EXPERIENCE_STATUS_2026-10-17.md` §8).
2. `POST quizzes|flashcards|mindmaps|slides` kèm `request_id` để chống trùng; trả 202; tạo `LearningObject` draft và `GenerationRun`.
3. `Generate*LearningObject` chạy trên queue `generation`, gọi FastAPI.
4. FastAPI xử lý theo `scope_mode`:
   - **`topic`:** embedding câu truy vấn → Chroma (lấy tập ứng viên lớn hơn, đa dạng theo section, mở rộng chunk lân cận) → Gemini với JSON schema → kiểm tra citation, nếu sai được sinh lại 1 lần.
   - **`whole_document`:** đọc toàn bộ chunk của tài liệu đã chọn → chia batch theo section (khoảng 60.000 ký tự) → map thành outline có dẫn chứng, cache trong SQLite → sinh học liệu từ outline → quality gate, nếu yếu được sửa 1 lần, vẫn yếu thì từ chối.
5. Laravel lưu thành version mới. Lỗi được phân loại, ví dụ `GROUNDING_VALIDATION_FAILED`, `QUALITY_INSUFFICIENT`, `RATE_LIMITED`.

### 9.4. Duyệt và xuất bản

| Hành động | Quy tắc | Bằng chứng |
|---|---|---|
| Sửa | Tạo version mới; chỉ khi là draft hoặc có version chưa publish | `LearningObjectController@update` |
| Sửa Mindmap | Chỉ đổi nhãn, giữ cấu trúc và citation | `mergeMindmapLabels` |
| Sửa Slide | Đổi nội dung, giữ citation cũ | `updateSlides` |
| Regenerate | Tạo version mới, không đổi bản đang published | `@regenerate` |
| Restore | Sao chép version cũ thành version mới | `@restoreVersion` |
| Publish | Kiểm định theo loại rồi cập nhật `published_version_id` | `@publish` |

Điều kiện publish:

- **Quiz:** ít nhất 3 câu; mỗi câu có 4 lựa chọn, 1 đáp án đúng, giải thích và citation.
- **Flashcard:** ít nhất 3 thẻ; mỗi thẻ có mặt trước, mặt sau và citation.
- **Mindmap:** ít nhất 2 nhánh chính; mọi nút đều có citation.
- **Slide:** ít nhất 5 slide; mỗi slide có tiêu đề, ít nhất 3 ý, speaker notes và citation.

### 9.5. Làm Quiz

1. `start` tạo bài làm và `expires_at`, trả `server_time`. Bài cũ đã hết giờ được chấm từ bản nháp.
2. `saveDraft` tự lưu câu trả lời.
3. `submit` chấm điểm và ghi sự kiện `quiz_completed`. Không giới hạn số lần làm; hệ thống tính điểm mới nhất và điểm cao nhất.

### 9.6. Học Flashcard

- `dashboard` → `startSession` → `review` (rating 1–4) → `FsrsService` → FastAPI. Trạng thái được lưu trong transaction; `request_id` chống ghi trùng.
- `startTest`, `saveTestDraft`, `submitTest` là luồng kiểm tra riêng. Theo `LEARNING_EXPERIENCE_STATUS_2026-10-17.md`, luồng này không đổi lịch FSRS.

### 9.7. Sự kiện, phân tích và tiến độ

Sự kiện được ghi gồm hai nhóm:

- **Client gửi:** `learning_object_opened`, `mindmap_completed`, `slide_completed` (danh sách cho phép trong `LearningEventController`).
- **Server tự ghi:** `quiz_completed`, `flashcard_session_completed`, `flashcard_test_completed`.

`LearningAnalyticsController` phục vụ giảng viên; `StudentProgressController` phục vụ sinh viên. Tài liệu trạng thái ghi rằng hai nơi này dùng dữ liệu thật và không suy diễn thời lượng học.

### 9.8. Quản trị

Admin tìm và lọc tài khoản, xem mức ảnh hưởng rồi đổi role hoặc trạng thái. Thay đổi và audit log nằm trong cùng transaction; đổi role hoặc tạm khóa sẽ thu hồi token (`AdminUserController@update`).

### 9.9. Xóa khóa học

`CourseController@destroy` lần lượt: kiểm tra chủ sở hữu và mã xác nhận → chặn nếu còn tác vụ đang chạy → xóa vector → xóa file → xóa DB trong transaction.

---

## 10. Existing Documentation

Mức tin cậy dưới đây là đánh giá khi đối chiếu với code tại `201e37e`.

| Tài liệu | Nội dung | Mức tin cậy | Ghi chú |
|---|---|---|---|
| `docs/CODEBASE_GUIDE_VI.md` | Hướng dẫn đọc code | **Cao** | Đối chiếu lại ngày 04/11/2026; nguồn gần code nhất |
| `docs/LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md` | Kiến trúc chất lượng RAG | **Cao** | Tài liệu kiến trúc chi tiết nhất hiện có |
| `docs/RAG_INGESTION_RELIABILITY.md` | Thiết kế ingestion | **Cao** | Khớp `ingestion.py` |
| `docs/ADMIN_CONTROL_CENTER_STATUS.md`, `STUDENT_PROGRESS_EXPERIENCE_STATUS.md`, `PRIORITY_3_4_EXECUTION_STATUS.md` | Trạng thái theo gói | **Cao** | Nêu rõ giới hạn |
| `docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md` | Quiz có giờ, FSRS | **Trung bình** | Mục giới hạn về PB32 đã lỗi thời |
| `README.md` | Cách chạy, trạng thái | **Trung bình** | Dòng 37 ghi PB32 chưa triển khai là đã cũ |
| `PROJECT_CONTEXT.md` | Bối cảnh, backlog, nhật ký | **Trung bình** | Phần đầu giữ quyết định cũ; ngày cập nhật ở đầu file đã cũ; các mục cuối mới hơn |
| `SESSION_HANDOVER.md` | Phân vai, quy trình tài liệu | **Trung bình** | Quy trình rõ ràng, nhưng mục kỹ thuật có nhiều sai lệch (§12.1) |
| `docs/SPRINT_*`, `DEMO_*` | Kế hoạch và bằng chứng theo thời điểm | **Lịch sử** | Một số lệnh và đường dẫn không còn đúng sau refactor |
| `AntigravityTask.md` | Nhật ký bàn giao | **Lịch sử** | Không dùng để mô tả hiện trạng |
| `docs/PROJECT_PROGRESS.md` | Báo cáo tiến độ 10/10/2026 | **Thấp** | Sai về stack và phạm vi (§12.1) |
| `docs/DEVELOPMENT.md` | Quy ước phát triển Sprint 1 | **Trung bình** | Mẫu tên nhánh khác `SESSION_HANDOVER.md` |
| `docs/reference/*` | Proposal, Plan v1.0, User Story v1.1, workbook | **Nguồn yêu cầu** | Theo `PROJECT_CONTEXT.md`, ưu tiên User Story v1.1 khi xung đột |

---

## 11. Documentation Gaps

### 11.1. Tài liệu còn thiếu

Proposal §11 và Project Plan liệt kê các sản phẩm thiết kế sau, nhưng **repo không có file tương ứng**. Chúng có thể nằm ngoài repo (`UNKNOWN`).

| Tài liệu được hứa | Tình trạng trong repo |
|---|---|
| SRS (yêu cầu chức năng và phi chức năng) | Không có. Chỉ có User Story và các ràng buộc nêu trong Proposal §8 |
| Architectural Drivers | Không có. Không tìm thấy cụm từ này trong tài liệu tham chiếu |
| SAD / Architecture Design | Không có bản hoàn chỉnh; chỉ có các tài liệu từng phần |
| Database Design, ERD | Không có; chỉ có bảng tóm tắt trong `CODEBASE_GUIDE_VI.md` §7 |
| API Contract | Không có bản đầy đủ; chỉ có một phần trong `SPRINT_2_EXECUTION_PLAN.md` §5 |
| UI Design | Không có |
| Test Plan, Test Cases, Test Report | Không có bản chính thức; chỉ có kết quả rải rác trong tài liệu trạng thái |
| Deployment Guide | Chỉ có hướng dẫn chạy local trong README |
| Tài liệu nghiên cứu | Không có |

### 11.2. Đối chiếu Product Backlog với code

Theo User Story v1.1, đối chiếu qua `PROJECT_CONTEXT.md` §12–13.

| PB / US | Hạng mục | Nhãn | Bằng chứng và ghi chú |
|---|---|---|---|
| PB01–03 / US-01–03 | Repo, môi trường, quy chuẩn | `IMPLEMENTED` | Compose, `DEVELOPMENT.md`. Việc mọi thành viên chạy được và review thực tế: `UNKNOWN` |
| PB04 / US-04 | CI và test | `IMPLEMENTED` | CI thiếu Pytest (§12.2) |
| PB05 / US-05 | Đăng ký | `IMPLEMENTED` | Khác tài liệu: Actor có Administrator, nhưng code không cho đăng ký Admin |
| PB06–07 / US-06–07 | Đăng nhập, khôi phục mật khẩu | `IMPLEMENTED` | `AuthController` |
| PB08–09 / US-08–09 | RBAC, quản lý tài khoản | `IMPLEMENTED` | Middleware, `AdminUserController` |
| PB10–11 / US-10–11 | Khóa học, quyền truy cập | `IMPLEMENTED` | `CourseController` |
| PB12–14 / US-12–14 | Tải lên, trạng thái, quản lý | `IMPLEMENTED` | `DocumentController`, `DocumentProcessingController` |
| PB15 / US-30 | Trích xuất PDF | `IMPLEMENTED` | `_extract_pdf` (pypdf) |
| PB16 / US-31 | Trích xuất DOC, DOCX | `IMPLEMENTED` | `_extract_docx`, `_extract_doc`. Độ chính xác với file DOC thật: `UNKNOWN`, tài liệu ghi chưa có fixture |
| PB17–18 / US-32–33 | Làm sạch, chunking | `IMPLEMENTED` | `clean_text`, `chunk_text`. Tham số chunk chưa được lưu đúng (§12.2) |
| PB19–20 / US-34–35 | Embedding, lưu vector | `IMPLEMENTED` | `gemini.embed`, `ingestion` |
| PB21 / US-36 | Truy xuất tương đồng | `IMPLEMENTED` | `search_collection` |
| PB22 / US-37 | Re-ranking, tối ưu context | **Một phần** | Có đa dạng theo section và mở rộng chunk lân cận. **Không có** re-ranker và không có cơ chế so sánh với truy xuất cơ bản theo AC thứ ba |
| PB23 / US-38 | Pipeline sinh RAG | `IMPLEMENTED` | `generators/evidence.py`, `grounding.py` |
| PB24–27 / US-15–18 | Sinh 4 loại học liệu | `IMPLEMENTED` | `generators/*`, `Generate*LearningObject` |
| PB28–29 / US-19–20 | Kiểm định, tham số sinh | `IMPLEMENTED` | Pydantic, validation Laravel |
| PB30–32 / US-21–23 | Xem trước, sửa, tạo lại | `IMPLEMENTED` | Editor views, `@update`, `@regenerate`. Quiz regenerate mất cấu hình (§12.2) |
| PB33 / US-24 | Duyệt và xuất bản | `IMPLEMENTED` | `@publish`. Không có bước "approved" riêng |
| PB34 / US-25 | Version và trạng thái | **Một phần** | Có version. US-25 nêu trạng thái "approved", nhưng enum chỉ có draft, published, archived |
| PB35–37 / US-27–29 | Workspace, Quiz, tương tác | `IMPLEMENTED` | Các view Student, `QuizAttemptController`, `FlashcardStudyController` |
| PB38–39 / US-39, US-26 | Sự kiện, phân tích | `IMPLEMENTED` | `LearningEventRecorder`, `LearningAnalyticsController` |
| PB40 / US-40 | Dataset, ground truth | `DOCUMENTED_ONLY` | Không có artifact trong repo |
| PB41 / US-41 | Baseline, đánh giá | `DOCUMENTED_ONLY` | Không có code đánh giá hay kết quả |
| PB42 / US-42 | Ablation, tái lập | `DOCUMENTED_ONLY` | Không có cấu hình thí nghiệm |

### 11.3. `CODE_ONLY`: có code, chưa có đặc tả

**Tính năng ngoài Product Backlog.** Các tính năng này chỉ được ghi ở tài liệu trạng thái, chưa có User Story hay acceptance criteria:

| Tính năng | Bằng chứng |
|---|---|
| Background Task Center | `BackgroundTaskController`, `BackgroundTaskCenter.vue` |
| Mã tham gia khóa học | `CourseController@join`, `@regenerateEnrollmentCode`, `@toggleEnrollment` |
| Ôn tập FSRS và Flashcard Test | `FlashcardStudyController`, `services/fsrs.py` |
| Quiz có giới hạn thời gian, tự lưu, tự nộp | `QuizAttemptController` |
| Xem trước nguồn trước khi sinh | `LearningObjectSourcePreviewController` |
| Chế độ `whole_document` và cache map-reduce | `generators/document_outline.py`, `grounding.py` |
| Ingestion có checkpoint | `services/ingestion.py` |
| Audit log quản trị | `AdminAuditLogController` |
| Trang tiến độ Student | `StudentProgressController` |

**Thông số quan trọng chưa được đặc tả ở đâu**

| Nội dung | Vị trí |
|---|---|
| Công thức điểm `1/(1+distance)`; ngưỡng 0,45, 0,5, 0,55, 0,7 | `services/retrieval.py` |
| Điểm cố định 0,5 cho chunk lân cận | `retrieval.search_collection` |
| Giới hạn khuyến nghị số mục đầu ra | `retrieval.recommended_output_limit` |
| Ngân sách batch 60.000 ký tự | `document_outline.context_batches` |
| Quy tắc quality gate | `generators/quality.py`, `mindmap_structure.mindmap_quality_issues` |
| Định dạng ID vector, schema metadata Chroma, schema cache SQLite | `ingestion.py`, `vector_store.py`, `grounding.py` |
| Biến `GEMINI_GENERATION_MAX_RETRIES`, `GEMINI_GENERATION_RETRY_BASE_SECONDS` | `app/config.py`; không có trong `.env.example` và `docker-compose.yml` |
| Biến `DB_QUEUE_RETRY_AFTER`, `VITE_API_BASE_URL` | `config/queue.php`, `services/api.js` |
| Danh mục loại sự kiện, mã lỗi FastAPI và Laravel | `LearningEventController`, `RagServiceException` |

### 11.4. `DOCUMENTED_ONLY`: có trong tài liệu, chưa thấy trong code

| Nội dung | Nguồn | Tìm trong repo |
|---|---|---|
| Dataset, ground truth, baseline, proposed method, metric, ablation | `PROJECT_CONTEXT.md` §8, US-40–42 | Không có file liên quan |
| So sánh kết quả re-ranking với truy xuất cơ bản | US-37 | Không có |
| Trạng thái "approved" cho học liệu | US-25 | Không có trong enum |
| Môi trường triển khai thật | Project Plan §11 | Không có |
| Antivirus, OCR, export học liệu | Tài liệu ghi rõ là chưa làm | Không có, đúng như tài liệu |

### 11.5. `UNKNOWN`: chưa đủ bằng chứng

| Câu hỏi | Lý do |
|---|---|
| SRS và SAD có tồn tại ngoài repo không? | Không có trong repo |
| Các chức năng có chạy đúng tại `201e37e` không? | Lần khảo sát này không chạy. Tài liệu ghi 67 test PHPUnit (23/10) và 61 test Pytest (04/11) đều đạt |
| Gemini key từng lộ đã được thu hồi chưa? | Tài liệu yêu cầu rotate, không có bằng chứng đã làm. Tìm theo mẫu key Google trong working tree và lịch sử Git local không có kết quả, nhưng điều này không chứng minh key đã được thu hồi |
| GitHub ruleset đang áp dụng ra sao? | Không xem từ repo được |
| Nhà cung cấp SMTP thực tế? | Nằm trong `.env`, cố ý không đọc |
| Chất lượng nội dung sinh ra? | Chưa có đánh giá định lượng |
| Giờ thực tế và mức đóng góp của từng người? | Theo `PROJECT_CONTEXT.md` §14, sheet `Actual` của Sprint 1 chưa có số liệu vào thời điểm ghi nhận; chưa kiểm tra lại workbook |
| Dự án đang ở mốc nào so với Midterm? | Plan ghi 27–30/10/2026; `SESSION_HANDOVER.md` (03/11) vẫn ghi đang chuẩn bị Midterm |
| Hosting cuối cùng? | `PROJECT_CONTEXT.md` §21 ghi TBD |

---

## 12. Risks and Inconsistencies

### 12.1. Tài liệu mâu thuẫn với code

| # | Tài liệu ghi | Code thực tế | Bằng chứng |
|---|---|---|---|
| D1 | Laravel 11 (`SESSION_HANDOVER.md`, `PROJECT_PROGRESS.md`) | Laravel 12.69.2 | `backend/composer.lock` |
| D2 | Sanctum, JWT (`PROJECT_PROGRESS.md`) | Token tự quản lý, không có Sanctum | `AuthenticateToken`, `composer.lock` |
| D3 | Pinia (`SESSION_HANDOVER.md`) | Store `reactive()` tự viết | `frontend/package.json`, `stores/` |
| D4 | PyMuPDF (`SESSION_HANDOVER.md`, `PROJECT_PROGRESS.md`) | pypdf | `requirements.txt`, `rag_pipeline.py` |
| D5 | 66 PHPUnit, 51 Pytest (`SESSION_HANDOVER.md` §2, §4) | Đếm được 67 và 61 test; chính nhật ký cuối file đó cũng ghi 61 | Grep `tests/` |
| D6 | PB32 chưa triển khai (`README.md:37`) | Đã có regenerate và restore | `LearningObjectController` |
| D7 | Model `text-embedding-004`, `gemini-1.5-flash` là "Confirmed" (`PROJECT_CONTEXT.md` §7, §21) | Mặc định `gemini-embedding-2`, `gemini-3.5-flash-lite` | `app/config.py`. §48 cùng file đã ghi đúng |
| D8 | "Hoàn thành toàn bộ Core MVP" (`PROJECT_PROGRESS.md`) | README nói chưa phải toàn bộ MVP; PB40–42 chưa có | `README.md:3` |
| D9 | Đã gỡ nút tài khoản demo (`AntigravityTask.md` §2) | Nút này đang có, kèm mật khẩu trong code | `LoginView.vue:15`, `:90-95` |
| D10 | FastAPI "chỉ truy cập được trong Docker network" (comment) | Cổng 8001 được publish ra host | `RagService.php:13`, `docker-compose.yml:86` |
| D11 | Giới hạn upload cấu hình qua `DOCUMENT_MAX_KB` (`README.md:111`) | PHP và Nginx cố định 10/11 MB, nên biến này chỉ có tác dụng khi giảm | `backend/Dockerfile:11`, `nginx.conf` |
| D12 | README liệt kê cổng cần trống, thiếu 8002 | Chroma publish 8002 | `docker-compose.yml:155` |
| D13 | Lệnh `main.chroma_collection()` (`SPRINT_4_PHASE1_EVIDENCE.md`, `SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md`) | Hàm đã chuyển sang `app/services/vector_store.py`, nên lệnh này không còn chạy được | `ai-service/main.py` |
| D14 | "PII Redaction" (`SESSION_HANDOVER.md` §2) | Chỉ che email, và chỉ khi đọc từ Chroma. Text gốc vẫn được gửi đi embedding và lưu trong MySQL | `vector_store.redact_sensitive_text`, `ingestion.process_document_content` |
| D15 | Coursera Design System (`PROJECT_PROGRESS.md`, `SPRINT_4_EXECUTION_PLAN.md`) so với bảng màu giáo dục khác (`SPRINT_3_EXECUTION_STATUS.md`) | Chưa đối chiếu CSS | `UNKNOWN` |

**Mâu thuẫn giữa các tài liệu**

- **Tên dự án:** "FLTS: A RAG-Based…", "Teaching And Learning Support System…" (Plan, workbook), "Flipped Learning Teaching System" (`README.md`, `SESSION_HANDOVER.md`).
- **Công cụ quản lý:** Trello (`PROJECT_CONTEXT.md` §7), Jira (`SESSION_HANDOVER.md` §3).
- **Phân vai:** mọi thành viên cùng làm mọi việc (`PROJECT_CONTEXT.md` §3), phân vai chuyên môn (`SESSION_HANDOVER.md` §2).
- **Tên nhánh:** `feature/<pb>-…` (`DEVELOPMENT.md`), `feat/…`, `docs/…` (`SESSION_HANDOVER.md`).
- **Mapping PB–US:** Project Plan v1.0 dùng mapping cũ; User Story v1.1 đã sửa (`DEMO_2026-09-28.md`).
- **Nơi lưu tài liệu mới:** `SESSION_HANDOVER.md` yêu cầu bản nháp ở `sample_document/` và chỉ vào `docs/` sau khi được duyệt. Chính báo cáo này được lưu ở `docs/analysis/` theo yêu cầu trực tiếp, nên cần được nhóm xác nhận.

### 12.2. Rủi ro kỹ thuật

**Cách đọc:** mọi mục đều rút ra từ **đọc code, chưa tái hiện ở runtime**. "Tiền đề" là điều kiện để rủi ro xảy ra. Nhiều mục bảo mật chấp nhận được với demo local, nhưng phải xử lý trước khi triển khai ra ngoài.

**Mức Cao**

| # | Rủi ro | Bằng chứng | Hậu quả |
|---|---|---|---|
| R1 | Tài khoản demo, gồm Admin, được seed ở **mỗi lần khởi động**; mật khẩu nằm trong mã frontend và tài liệu | `backend/Dockerfile:21`, `LoginView.vue:15`, `README.md` | Tiền đề: truy cập được từ bên ngoài. Ai cũng có thể đăng nhập quyền Admin |
| R2 | `APP_KEY` ghi cứng và commit; `APP_DEBUG=true` | `docker-compose.yml:24-25`, `:104-105`, `:132-133` | Tiền đề: dùng cấu hình này khi triển khai. Lộ khóa ứng dụng và thông tin debug |
| R3 | MySQL, FastAPI, Chroma publish ra host; có mật khẩu mặc định; Compose không cấu hình xác thực cho Chroma | `docker-compose.yml:7-10`, `:86`, `:155` | Tiền đề: máy nằm trong mạng dùng chung. Có thể đọc hoặc xóa vector và dữ liệu, bỏ qua phân quyền Laravel |
| R4 | Không có rate limit ở bất kỳ route nào (grep `throttle`, `RateLimiter` không có kết quả) | `backend/routes/api.php` | Dò mật khẩu, dò mã tham gia, spam email. Ai cũng tự đăng ký được Lecturer, nên có thể tiêu tốn quota Gemini |
| R5 | Bộ đánh giá nghiên cứu chưa có, trong khi đây là sản phẩm bàn giao. Rủi ro RAG/AI được Plan chấm cao nhất (25/25) cũng dựa vào dataset và ground truth để kiểm soát | §11.4, Project Plan §10 | Cả ba PB40–42 đều cần hoàn thành trong Sprint 4, kết thúc 19/11/2026 |

**Mức Trung bình**

| # | Rủi ro | Bằng chứng | Hậu quả |
|---|---|---|---|
| R6 | **Lộ metadata bản nháp cho Student.** Response `show` có danh sách mọi version (tiêu đề, `change_type`); `index` và `show` có `has_unpublished_changes`, `generation`; `index` tính `total_cards`, `total_nodes`, `total_slides` theo version mới nhất | `LearningObjectController.php:477-491`, `:510-515`, `:29` | Phần metadata vi phạm một phần nguyên tắc "Student không thấy bản nháp". Nội dung câu hỏi không bị lộ. View Student hiện không đọc các trường version (grep) |
| R7 | **Regenerate Quiz làm mất cấu hình.** `generation_params` loại `time_limit_minutes`, `passing_score`, nên snapshot mới về `null` và `60` | `GenerateQuizLearningObject.php:83`, `:143-144`; `LearningObjectController.php:202`, `:225` | Quiz có giờ có thể mất giới hạn thời gian sau khi tạo lại và xuất bản |
| R8 | **Citation của Quiz và Flashcard do client gửi lên.** Khi sửa, server chỉ kiểm tra kiểu dữ liệu, không đối chiếu với nguồn. Mindmap và Slide thì giữ citation phía server | `LearningObjectController.php:310-314`, `:563-567`, `:582` | Lecturer hoặc client lỗi có thể lưu citation không có thật, làm yếu đảm bảo về tính bám nguồn |
| R9 | **Cấu hình pipeline ghi sai.** `pipeline_config` ghi cố định `paragraph-window-v1`, trong khi chunk thực tế là `sentence-structure-v2`; `target_words` và `overlap_words` không được lưu | `DocumentProcessingController.php:122-123`, `rag_pipeline.chunk_text` | Ảnh hưởng tính tái lập nghiên cứu (US-33, US-42). Cột `chunking_strategy` của chunk vẫn đúng |
| R10 | **Chunk lân cận chiếm chỗ Top-K và có điểm cố định.** Mỗi seed thêm chunk trước và sau đến khi đủ `top_k`, nên ít seed thật hơn dự kiến. Điểm 0,5 của chunk lân cận được tính là "usable" (ngưỡng ≥ 0,5) | `retrieval.search_collection`, `retrieval.build_source_preview` | Top-K thực tế khác nghĩa thông thường; đánh giá nguồn có thể lạc quan. Cần làm rõ trước khi đo metric retrieval |
| R11 | **Truy xuất theo chủ đề không lọc run mới nhất**, chỉ whole-document mới lọc | `retrieval.search_collection`, `document_collection_matches` | Tiền đề: finalize lỗi, hoặc đang trong khoảng chờ finalize. Vector cũ và mới có thể cùng xuất hiện |
| R12 | **`retry_after` (240 giây) nhỏ hơn timeout của job (600 và 1.800 giây).** Compose không đặt `DB_QUEUE_RETRY_AFTER` | `config/queue.php:13`, `docker-compose.yml` | Với 1 worker mỗi queue thì hiện chưa phát sinh. Khi thêm worker, job đang chạy có thể bị nhận lại rồi đánh dấu thất bại do `$tries = 1` |
| R13 | **Khóa xử lý nằm trong tiến trình; `artisan serve` là server phát triển** | `services/ingestion.py`, `backend/Dockerfile:21` | Không mở rộng ngang được; tài liệu đã ghi nhận phần khóa |
| R14 | **Token không hết hạn, lưu ở `localStorage`, mỗi tài khoản một phiên** | `AuthenticateToken`, `stores/auth.js` | Lỗi XSS có thể lấy token dùng lâu dài; đăng nhập thiết bị thứ hai đẩy thiết bị đầu ra. README đã ghi nhận là giới hạn demo |
| R15 | **CI không chạy Pytest**, không có test frontend, E2E hay phân tích tĩnh ngoài `php -l` | `.github/workflows/ci.yml` | 61 test AI không chạy khi mở PR; lỗi có thể lọt qua |
| R16 | **Phụ thuộc Gemini free tier.** Tài liệu ghi nhận nhiều lần 429, 503 và phải đổi model do khả năng truy cập | `PROJECT_CONTEXT.md` §48 | Rủi ro khi demo và thực nghiệm; dữ liệu thí nghiệm có thể bị ảnh hưởng nếu model thay đổi |
| R17 | **Xóa học liệu không có chặn ở backend**, gồm bản published có bài làm hoặc đang có generation chạy; dữ liệu mất theo cascade | `LearningObjectController.php:405-415` | Mất điểm của sinh viên. UI có hộp xác nhận, nhưng API không kiểm tra thêm |
| R18 | **Nội dung chunk được gửi tới Gemini khi embedding mà chưa che dữ liệu** (kể cả email) | `ingestion.process_document_content` | Proposal §8 cam kết không gửi dữ liệu nhạy cảm khi không cần thiết. Cần quyết định và ghi rõ chính sách |

**Mức Thấp**

| # | Rủi ro | Bằng chứng |
|---|---|---|
| R19 | Background Task: run `queued` không được tính là active (`pending, processing`); nhãn stage dùng `extraction…`, còn job ghi `extracting`, `persisting`, nên nhãn hiển thị có thể là mã thô | `BackgroundTaskController.php:29`, `:33`; `DocumentProcessingController.php:133`; `ProcessTeachingDocument.php:48`, `:114` |
| R20 | Thông báo lỗi xóa khóa học ghi "dữ liệu chưa bị thay đổi", nhưng lúc đó vector đã bị xóa | `CourseController.php`, hàm `destroy` |
| R21 | `requestPasswordReset` gửi mail đồng bộ, không `try/catch`. Lỗi SMTP có thể trả 500 chỉ với email tồn tại, làm lộ tài khoản | `AuthController.php`, hàm `requestPasswordReset` |
| R22 | Giới hạn `depth` của Mindmap không đồng nhất: tạo mới tối đa 5, regenerate tối đa 4. UI hiện không gửi `depth` khi regenerate | `LearningObjectController.php:215`, `:628`; `LearningObjectVersionPanel.vue` |
| R23 | `enrollment_code` không bị ẩn trong response `Course`, nên Student cũng nhận được | `Course.php`, `CourseController@show` |
| R24 | `vector_id` trong citation cũ không còn tồn tại sau khi xử lý lại tài liệu, vì ID chứa run và finalize xóa vector cũ. `document_name` và locator vẫn hiển thị được | `ingestion.py` |
| R25 | Build image frontend chỉ copy `package.json` rồi `npm install`, không dùng lockfile, khác `npm ci` của CI; `frontend` và `ai-service` không có `.dockerignore` | `frontend/Dockerfile:3-4`, `git ls-files` |
| R26 | Repo không có `.gitattributes`. Trước đó từng có 218 file bị báo sửa chỉ do khác CRLF/LF, gây cản trở `git pull` | Quan sát trong phiên ngày 04/11/2026 |
| R27 | File lớn khó bảo trì và có code lặp: `CourseDetailView.vue` (1.473 dòng), `LearningObjectController.php` (881 dòng); kiểm tra quyền lặp lại ở nhiều controller | §5 |
| R28 | Thông tin liên hệ cá nhân của thành viên nằm trong file được commit | `PROJECT_CONTEXT.md` §3 |

### 12.3. Điểm mạnh nên giữ khi viết tài liệu

- Đường đi của citation từ Gemini đến dữ liệu lưu được kiểm định nhiều lớp, và có test cho citation ngoài phạm vi.
- Ingestion chịu lỗi tốt: checkpoint, promote, bù trừ, retry tiết kiệm quota.
- Lỗi từ nhà cung cấp AI không đi thẳng tới trình duyệt.
- Deadline Quiz được thực thi ở backend, không tin vào đồng hồ client.
- Tài liệu trạng thái của nhóm thường tách bạch "đã kiểm chứng" với "chưa làm".

---

## 13. Recommended Technical Documents

Thứ tự ưu tiên dựa trên: danh mục cam kết trong Proposal và Plan, nhu cầu bảo vệ đồ án, và mức sẵn có của nguồn. Bộ mẫu `sample_document/TemplateDocument.docx` theo `SESSION_HANDOVER.md` có 13 mẫu; **cần xác nhận mẫu nào tương ứng** vì lần này mới chỉ xem heading.

| Ưu tiên | Tài liệu | Nguồn chính trong báo cáo | Cần nhóm làm rõ thêm |
|---|---|---|---|
| **P0** | SRS | §1, §8, §9, §11.2; User Story v1.1 | Yêu cầu phi chức năng có số đo; đưa `CODE_ONLY` (§11.3) vào backlog hay không |
| **P0** | Architectural Drivers và SAD (C4, luồng, ADR) | §4, §5, §9, §12 | Thứ tự ưu tiên quality attribute; lý do các quyết định trước đây |
| **P0** | Database Design (ERD, từ điển dữ liệu, trạng thái) | §7, migrations | Chính sách lưu giữ và xóa dữ liệu |
| **P0** | API Specification (OpenAPI) | §6; schema Pydantic; validation trong controller | Body và response của từng route; phiên bản API; bảng mã lỗi chuẩn |
| **P1** | Test Plan, Test Cases, Test Report | Test hiện có; `SPRINT_2_E2E_EVIDENCE.md` | Chạy lại toàn bộ test; đo coverage; quyết định về test frontend và E2E |
| **P1** | Research Evaluation Plan | `PROJECT_CONTEXT.md` §8; US-40–42 | Mọi mục đang TBD: dataset, baseline, metric, ngưỡng |
| **P1** | RAG Pipeline Specification | §9.2–9.3, §11.3 | Xử lý R9, R10 trước khi chốt định nghĩa tham số |
| **P1** | Security Design | §8, §12.2 | Mô hình đe dọa; R1–R4, R6, R8; chính sách dữ liệu gửi cho Gemini |
| **P2** | Deployment and Operations Guide | §4.2; README | Môi trường đích (đang TBD); backup; biến môi trường đầy đủ |
| **P2** | UI/UX Design | `router/index.js`, §5.3 | Cần đọc toàn bộ views; chốt định hướng thiết kế (D15) |
| **P2** | Traceability Matrix (PB ↔ US ↔ API ↔ test) | §11.2 và test | Đọc nội dung test để ánh xạ chính xác |
| **P3** | Developer Guide (làm mới `CODEBASE_GUIDE_VI.md`, `DEVELOPMENT.md`) | §10, §12.1 | Thống nhất quy ước nhánh |
| **P3** | Dọn tài liệu cũ | §10, §12.1 | Đánh dấu lịch sử cho tài liệu cũ; sửa `README.md`, `SESSION_HANDOVER.md` §2 và §4, `PROJECT_PROGRESS.md` |

**Những việc nên làm trước khi viết bộ tài liệu cuối**

1. **Chạy lại toàn bộ test và lưu kết quả** trên `201e37e`, để tài liệu dựa trên số liệu hiện tại.
2. **Tái hiện và quyết định xử lý R6–R10.** Các mục này ảnh hưởng trực tiếp đến nội dung đặc tả: tài liệu nên mô tả hành vi mong muốn hay hành vi hiện tại.
3. **Xác nhận SRS, SAD và các tài liệu thiết kế có tồn tại ngoài repo không**, tránh viết lại từ đầu.
4. **Thống nhất các mục mâu thuẫn ở §12.1**, nhất là tên dự án, công cụ quản lý và phân vai.
5. **Xác nhận nơi lưu tài liệu** (`sample_document/` hay `docs/`) và người phê duyệt.
