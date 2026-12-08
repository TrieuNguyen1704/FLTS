# Hướng dẫn đọc codebase FLTS

> Bản đầu viết ngày 26/09/2026 cho demo Sprint 1. **Đối chiếu lại với source ngày 04/11/2026** (sau khi tách `ai-service` thành package `app/`) và cập nhật ngày 11/11/2026 sau H1 (hierarchical chunking, mục 6.4). Các tệp trạng thái/bằng chứng theo Sprint từng nằm trong `docs/` đã được gỡ ngày 11/11/2026; khi một mục bên dưới nhắc tới chúng, nội dung nằm trong lịch sử Git. Các mục 12–19 giữ dạng nhật ký theo Sprint nhưng đường dẫn file đã được cập nhật theo cấu trúc hiện tại. Đây vẫn chưa phải tuyên bố MVP hoàn chỉnh; xem mục 9 cho phần chưa triển khai.

## 1. Bức tranh ngắn gọn

FLTS gồm tám container chạy bằng Docker Compose:

```text
Browser
  -> web (Nginx + Vue 3 build, :8080) -- /api proxy --> api (Laravel 12/PHP 8.4, :8000) -> mysql (MySQL 8.4, :3306)
                                                          |  queue-worker      (queue documents,default: xử lý tài liệu)
                                                          |  generation-worker (queue generation: sinh học liệu)
                                                          v
                                                        ai (FastAPI, :8001, internal token) -> chroma (ChromaDB 0.5.23, :8002)
                                                                                             -> Google Gemini API
  mailpit (:8025) có sẵn nhưng nhóm đang gửi mail thật qua Gmail SMTP (cấu hình `MAIL_*` trong `.env`)
```

Luồng chính: Lecturer/Student đăng nhập bằng bearer token; Lecturer tạo course, upload PDF/DOC/DOCX rồi chủ động bấm xử lý. Laravel tạo processing run và đẩy job vào `queue-worker`; job gọi FastAPI để extraction → chunking → embedding (Gemini) → lưu vector (Chroma). Sau đó Lecturer sinh Quiz/Flashcard/Mindmap/Slides bất đồng bộ qua `generation-worker`, xem trước, sửa (tạo version mới) và publish; Student đã enroll học trên bản published.

Lưu ý: upload vẫn chỉ ghi `uploaded_pending_processing`; tài liệu chỉ thành `processed` sau khi Lecturer bắt đầu xử lý và job hoàn tất.

## 2. Cây thư mục và file quan trọng

```text
FLTS/
├── .env.example                    # Mẫu port, MySQL, Gemini key, AI_SERVICE_TOKEN, giới hạn upload
├── docker-compose.yml              # 8 service + volumes mysql_data, document_storage, chroma_data, ai_cache
├── docker-compose.prod.yml         # Production (project flts-prod): Caddy HTTPS, không mở cổng database, không seed demo
├── deploy/                         # README vận hành, Caddyfile, mẫu .env.production, prod.sh, cài server, tạo admin, sao lưu/khôi phục
├── .github/workflows/ci.yml        # CI: php -l, PHPUnit, npm run build, pytest (có ChromaDB service)
├── README.md                       # Hướng dẫn chạy demo nhanh và trạng thái theo Sprint
├── PROJECT_CONTEXT.md              # Bối cảnh/ranh giới dự án đã được nhóm ghi nhận
├── SESSION_HANDOVER.md             # Quy tắc làm việc (branch/PR) và nhật ký phiên cho AI agent
├── frontend/
│   ├── Dockerfile                  # Build Vite rồi phục vụ dist bằng Nginx
│   ├── nginx.conf                  # SPA fallback và proxy /api sang Laravel
│   ├── package.json, vite.config.js # Vue 3, Vue Router 4, KaTeX; không dùng Pinia/UI framework
│   └── src/
│       ├── main.js, App.vue        # Điểm khởi động Vue và chọn layout
│       ├── router/index.js          # Route và navigation guard theo role
│       ├── stores/                  # Store reactive tự viết: auth, backgroundTasks, taskTransitions, toast
│       ├── services/                # api.js + auth/course/document/rag/learningObject/task/analytics/studentProgress/admin
│       ├── views/                   # Login/Register/Recovery, dashboard 3 role, course, editor & player học liệu, analytics, admin
│       ├── components/              # Base UI + FlashcardPlayer, MindmapViewer, SlidePlayer, MathText, BackgroundTaskCenter...
│       ├── layouts/AppShell.vue     # Khung sidebar + topbar khi đã đăng nhập
│       ├── utils/formatters.js
│       └── assets/main.css          # CSS giao diện tự viết
├── backend/
│   ├── Dockerfile                   # PHP extensions, upload limit, migrate/seed khi start
│   ├── routes/api.php               # Toàn bộ REST API
│   ├── app/Http/Controllers/        # Auth, Course, Document, DocumentProcessing, LearningObject(+SourcePreview),
│   │                                #   QuizAttempt, LecturerQuizResult, FlashcardStudy, LearningEvent, LearningAnalytics,
│   │                                #   StudentProgress, BackgroundTask, AdminDashboard/AdminUser/AdminAuditLog
│   ├── app/Http/Middleware/         # AuthenticateToken, EnsureRole
│   ├── app/Jobs/                    # ProcessTeachingDocument, Generate{Quiz,Flashcard,Mindmap,Slide}LearningObject
│   ├── app/Services/                # RagService (gọi FastAPI), FsrsService, LearningEventRecorder
│   ├── app/Models/, app/Mail/       # Eloquent models; PasswordResetMail, WelcomeMail
│   ├── database/migrations/, seeders/DatabaseSeeder.php
│   ├── tests/Feature/               # 13 file feature test (Sprint 1–4, analytics, admin, progress, topic guard...)
│   ├── bootstrap/app.php            # Alias middleware và cấu hình exception API JSON
│   ├── config/rag.php               # URL, token gọi ai-service và tên embedding model; còn lại phần lớn là scaffold
│   └── composer.json, phpunit.xml
├── ai-service/                      # FastAPI, chạy bằng `uvicorn main:app`
│   ├── main.py                      # Chỉ tạo FastAPI app, exception handler và gắn router
│   ├── rag_pipeline.py              # Parse PDF/DOC/DOCX, làm sạch, outline, chunking (PipelineError)
│   ├── slide_deck.py                # Chỉ cho slide (trang nằm ngang): sửa chữ tách/dính/lặp đôi, font cũ, lấy tiêu đề slide
│   ├── app/
│   │   ├── config.py, security.py   # Biến môi trường; kiểm tra internal service token
│   │   ├── routers/                 # Endpoint mỏng: system, documents, retrieval, learning_objects, fsrs
│   │   ├── schemas/                 # Pydantic model theo domain: retrieval, quiz, flashcard, mindmap, slide, fsrs
│   │   ├── services/                # gemini, vector_store (Chroma), retrieval, ingestion, slide_outline (mục lục slide), grounding (cache), citations, fsrs
│   │   └── generators/              # evidence, quiz, flashcard, mindmap, slides, document_outline, mindmap_structure, quality
│   ├── tests/                       # pytest (144 test; có test hierarchical chunking và slide)
│   ├── requirements.txt
│   └── Dockerfile
├── sample_document/                 # Bản nháp tài liệu chờ duyệt trước khi đưa vào docs/
└── docs/
    ├── CODEBASE_GUIDE_VI.md          # File hiện tại
    ├── ADMIN_CONTROL_CENTER_STATUS.md # Phạm vi và giới hạn Admin Control Center
    └── reference/                    # Word/Excel nguồn tham chiếu: US v1.1, Sprint backlog, plan/proposal
```

`docs/reference/` là tài liệu nguồn, không phải source chạy. Khi chi tiết xung đột, ưu tiên User Story v1.1 và Sprint 1 mới nhất, nhưng không biến một mục TBD thành quyết định kỹ thuật đã chốt.

## 3. Phân loại: cái gì tự sinh, cái gì nhóm cần hiểu

| Nhóm | Ví dụ trong repo | Cách hiểu |
|---|---|---|
| Dependency/tự sinh, không sửa/comment | `frontend/node_modules/`, `backend/vendor/`, `frontend/dist/`, `package-lock.json`, `composer.lock` | Code package/build output. Tạo lại bằng install/build; không phải logic Sprint 1. |
| Runtime cache/log/volume | `backend/storage/framework/`, `backend/storage/logs/`, `backend/bootstrap/cache/`, Docker volumes `mysql_data`, `document_storage`, `chroma_data`, `ai_cache` | Laravel/Docker tạo khi chạy. Không commit hoặc giải thích như code nghiệp vụ. Xóa volume sẽ mất dữ liệu demo, vector đã embed (tốn quota Gemini để tạo lại) và cache sinh học liệu. |
| Scaffold/boilerplate có thể cấu hình | `backend/artisan`, `backend/public/index.php`, phần lớn `backend/config/`, `frontend/index.html`, `frontend/main.js`, `vite.config.js`, Dockerfile khung base image | Do Laravel/Vite/Docker tạo hoặc theo convention. Cần hiểu mục đích và chỉ sửa khi cần cấu hình dự án. `bootstrap/app.php` là scaffold đã được nhóm chỉnh để đăng ký middleware. |
| Manifest/cấu hình nhóm kiểm soát | `.env.example`, `docker-compose.yml`, `backend/.env.example`, `composer.json`, `frontend/package.json`, `frontend/nginx.conf`, Dockerfile | Quyết định cách chạy local/build, package trực tiếp và giới hạn upload/proxy. Không chứa business flow nhưng rất quan trọng để demo chạy. |
| Code nghiệp vụ nhóm cần đọc kỹ | `frontend/src/**`, Laravel route/controller/middleware/job/service/model/migration/seeder/test, `ai-service/rag_pipeline.py`, `ai-service/app/**`, `ai-service/tests/`, docs | Đây là nơi hiện thực login/RBAC/course/upload, pipeline RAG, sinh học liệu, học tập và quản trị. |

Lưu ý: “boilerplate” không đồng nghĩa “không quan trọng”. Ví dụ `frontend/nginx.conf` quyết định `/api` có tới API được hay không, và `phpunit.xml`/`CreatesApplication.php` quyết định test có cô lập dữ liệu Docker hay không.

## 4. Thứ tự đọc code cho người mới

1. Đọc `README.md`, `PROJECT_CONTEXT.md`, `SESSION_HANDOVER.md` để biết phạm vi thật, quy tắc làm việc và lệnh chạy.
2. Đọc `.env.example`, `docker-compose.yml`, `frontend/nginx.conf`, các Dockerfile để hiểu tám service, port, queue và volume.
3. Bắt đầu UI ở `frontend/src/router/index.js`, rồi `stores/auth.js`, sau đó `services/api.js` và các service nghiệp vụ.
4. Đọc view tương ứng (`LoginView.vue`, `CourseManagementView.vue`, `CourseDetailView.vue`, dashboard) và các component tái sử dụng, nhất là `FileDropzone.vue`.
5. Đi theo request sang `backend/routes/api.php`, middleware, controller, model và migration.
6. Đọc `DatabaseSeeder.php` để biết dữ liệu demo được bảo đảm bởi source, rồi `SprintOneApiTest.php` để thấy các acceptance behavior cơ bản đã có kiểm tra.
7. Đọc phần AI theo mục 20: `ai-service/main.py` → `app/routers/` → `app/services/` → `app/generators/`, rồi các đường đọc theo Sprint ở mục 13–19.

## 5. Frontend Vue 3 + Vite

- `main.js` mount `App.vue`; `App.vue` dùng `RouterView` và chỉ bọc route cần đăng nhập trong `layouts/AppShell.vue`.
- `router/index.js` khai báo các route Lecturer, Student, Login, 404. `beforeEach` gọi `authStore.initialize()` để xác minh token đã lưu qua `/auth/me`, redirect khách sang Login, và đưa role sai về dashboard thích hợp. Đây chỉ là điều hướng UI; quyền thật luôn được Laravel kiểm tra.
- `stores/` là các store `reactive()` tự viết (không dùng Pinia). `stores/auth.js` là singleton reactive giữ `token`, `user`, `role`; token/user được lưu localStorage (`flts_token`, `flts_user`). `logout()` gọi API rồi luôn dọn local state để client không kẹt nếu token đã hết hạn.
- `services/api.js` là một cổng `fetch` duy nhất: thêm `Authorization: Bearer ...`, chỉ đặt JSON content type khi body không phải `FormData`, chuẩn hóa lỗi thành `ApiError`. Các service khác không tự gọi URL rải rác: `authService`, `courseService`, `documentService`, `ragService`, `learningObjectService`, `taskService`, `analyticsService`, `studentProgressService`, `adminService` đều đi qua đây.
- `components/` chứa phần dùng lại thay vì sao chép UI: `BaseButton`, `BaseInput`, `AppModal`, `AppToast`, `AppState`, `AppSidebar`, `AppTopbar`, `CourseCard`, `FileDropzone`, `StatusBadge`, cùng các component học liệu `FlashcardPlayer`, `MindmapViewer`, `MindmapNodeEditor`, `SlidePlayer`, `MathText` (KaTeX), `LearningObjectVersionPanel` và `BackgroundTaskCenter`. CSS tự viết nằm ở `assets/main.css`; không có UI framework nặng.

## 6. Luồng dữ liệu thực tế

### 6.1 Đăng nhập và RBAC

1. `frontend/src/views/LoginView.vue` gửi form `{ email, password }` bằng `authStore.login(form)`.
2. `frontend/src/stores/auth.js` gọi `frontend/src/services/authService.js`; service gọi `apiRequest('/auth/login', { method: 'POST', body: JSON.stringify(...) })`.
3. Nginx (`frontend/nginx.conf`) proxy `/api/...` đến `api:8000/api/...`. Laravel map `POST /api/auth/login` tại `backend/routes/api.php` vào `AuthController@login`.
4. `AuthController@login` dùng `$request->validate()` yêu cầu `email` hợp lệ và `password` string. Nó lower-case email, `Hash::check()` mật khẩu đã hash trong bảng `users`, tạo raw token ngẫu nhiên 64 ký tự và chỉ lưu SHA-256 (`api_token_hash`). Sai credentials hiện trả `422`; thiếu/sai format cũng do Laravel validation trả `422` với `errors`.
5. Response `{ token, user }` quay về auth store, được lưu localStorage. `router.push()` đưa Lecturer vào `lecturer-dashboard` hoặc Student vào `student-dashboard`.
6. Với API đã đăng nhập, `AuthenticateToken` đọc Bearer token, hash token để tìm user rồi đặt `$request->user()`. `EnsureRole` chỉ cho các role route cho phép. `CourseController`/`DocumentController` còn kiểm tra owner/enrollment ở resource level; không tin việc Vue đã ẩn nút.
7. `POST /api/auth/logout` trong `AuthController@logout` xóa `api_token_hash`. Vì schema chỉ có một hash, một lần login mới cũng thay token cũ: đây là lựa chọn demo tối thiểu, không phải session management production.

### 6.2 Course

- Lecturer: `CourseManagementView.vue` validate form cơ bản, gọi `courseService.create()` -> `POST /api/courses`. Route có `auth.token` và `role:lecturer`; `CourseController@store` validate `name` (tối đa 160), `code` (50), `description` (2000) và tạo qua `$request->user()->courses()` nên `lecturer_id` không do client quyết định.
- Danh sách: `CourseController@index` trả course do Lecturer sở hữu; Student chỉ nhận course có record pivot `course_enrollments`; Admin hiện nhận tất cả. `StudentDashboardView.vue` chỉ hiển thị response này.
- Chi tiết: `CourseController@show` gọi `ensureCanAccess()`: Admin, Lecturer sở hữu, hoặc Student đã được enroll mới qua. `POST /api/courses/{course}/enrollments` cần Lecturer và `ensureOwner()`, rồi `syncWithoutDetaching()` để cấp quyền lặp lại không tạo bản ghi trùng.

### 6.3 Upload document

1. `CourseDetailView.vue` nhận file từ `FileDropzone.vue`. Client chỉ kiểm tra phần mở rộng PDF/DOC/DOCX và giới hạn dung lượng lấy từ `GET /api/settings/documents` (mặc định 50 MB) để phản hồi sớm; đây không phải hàng rào bảo mật.
2. `documentService.upload()` tạo `FormData` với đúng field `document`; `apiRequest()` không gán JSON content type để browser tạo multipart boundary.
3. Route `POST /api/courses/{course}/documents` yêu cầu token + Lecturer. `DocumentController@store` lại gọi `ensureOwner()`, lấy `config('documents.max_kb')` từ `config/documents.php` (biến `DOCUMENT_MAX_MB`, mặc định 50; container `api` ghi `upload_max_filesize`/`post_max_size` và container `web` ghi `client_max_body_size` từ cùng biến khi khởi động), Laravel validate `required|file|mimes:pdf,doc,docx|max:...`.
4. Laravel sinh UUID, lưu binary vào local disk tại `storage/app/documents/{course_id}/...`; Docker volume `document_storage` giúp giữ file khi rebuild image. Bảng `teaching_documents` lưu original name, mime, extension, size, uploader và path.
5. Upload ghi status `uploaded_pending_processing`; sau upload, `loadCourse()` lấy lại metadata thật từ API. Xử lý là bước riêng: Lecturer gọi `POST /courses/{course}/documents/{document}/processing-runs` → `DocumentProcessingController@start` tạo processing run và dispatch `ProcessTeachingDocument` lên queue `documents`; job gọi FastAPI rồi cập nhật `processing`/`processed`/`failed` (xem mục 13–14).

### 6.4 Xử lý tài liệu: hierarchical chunking (đoạn con – mục cha – tóm tắt mục)

Từ Session H1 (11/2026), pipeline RAG mặc định là **hierarchical chunking (đoạn con – mục cha – tóm tắt mục)**. Biến môi trường `CHUNKING_MODE` của container `ai` chọn chế độ: `hierarchical` (mặc định) hoặc `flat` (pipeline cũ khoảng 420 từ/chunk, giữ lại để so sánh).

1. **Cấu trúc tài liệu** (`ai-service/rag_pipeline.py`).
   - Với PDF, `clean_pdf_bookmarks` lọc từng bookmark rác (link chú thích, câu mục tiêu bài học, câu văn dài, bookmark lệch thứ tự trang) và gộp "CHƯƠNG 2" với tên chương đi sau trên cùng trang.
   - Cả cây bookmark bị loại khi quá thưa (> 12 trang/bookmark), quá nửa tiêu đề giống câu văn, phủ dưới 60% tài liệu hoặc trên 20% trang đích lỗi. Khi đó hệ thống dùng `infer_document_outline`.
   - Quyết định và lý do được lưu trong `extraction.metadata.bookmark_quality` và `pipeline_config.document_structure.bookmark_quality`.
2. **Đoạn con** (`hierarchical_chunk_text`).
   - Mỗi mục sở hữu phần văn bản từ tiêu đề của nó đến tiêu đề kế tiếp. Với bookmark, tiêu đề được tìm trong trang đích để biết vị trí chính xác.
   - Đoạn con dài khoảng 180 từ (tối đa 240), chồng 30 từ, không bao giờ vượt ranh giới mục.
   - Mục có dưới 80 từ riêng được cắt chung với mục cha.
3. **Tóm tắt mục** (`app/services/summaries.py`).
   - Tóm tắt từ dưới lên: mục lá tóm tắt từ văn bản; mục cha tóm tắt từ tóm tắt mục con và phần mở đầu riêng.
   - Mỗi tóm tắt có các ý chính trích dẫn đoạn con.
   - Kết quả được cache trong `ai_cache` theo nội dung mục, nên retry không gọi Gemini lại.
   - Prompt yêu cầu chỉ tóm tắt nội dung có trong đoạn.
4. **Embedding.**
   - Đoạn con (`node_type=child`) và tóm tắt (`node_type=section_summary`, id `doc:run:s:<order>`) cùng nằm trong collection Chroma.
   - Cả hai đi qua staging checkpoint trước khi được promote.
   - Response của FastAPI chỉ thêm field: `sections[*].summary…`, `chunks[*].node_type…`, `ingestion.chunking_mode/summary_count/total_vectors/provider_usage`.
5. **Truy xuất theo chủ đề** (`retrieval.search_collection`).
   - Tìm trên cả đoạn con và tóm tắt mục, gom theo mục.
   - Ngữ cảnh cho mỗi mục là cả mục nếu ≤ 6.000 ký tự, nếu dài hơn thì là cửa sổ đoạn con liền nhau quanh đoạn trúng. Tổng ngữ cảnh ≤ 24.000 ký tự.
   - Mỗi nguồn đưa cho Gemini là một đoạn con có `vector_id` thật, nên citation vẫn kiểm chứng được.
   - Tóm tắt chỉ dùng để chọn mục, không bao giờ là nguồn trích dẫn.
   - Dữ liệu phẳng cũ vẫn dùng mở rộng chunk lân cận.
6. **Toàn tài liệu** (`document_outline.build_whole_document_outline`).
   - Nếu mọi mục có đoạn con đều đã có tóm tắt, dàn ý được dựng từ cây tóm tắt và ý chính, không gọi Gemini cho bước map.
   - Nếu thiếu tóm tắt, quay về map-reduce cũ.
   - Reduce và các quality gate giữ nguyên.

## 7. Database hiện có

| Bảng | Cột/ý nghĩa chính | Quan hệ |
|---|---|---|
| `users` | name, email unique, password hash, role (`lecturer`/`student`/`admin`), `account_status`, `api_token_hash` nullable unique | Lecturer `hasMany` courses; Student `belongsToMany` courses qua enrollment; user upload document. |
| `password_reset_tokens` | hash token, `expires_at` | Token một lần cho khôi phục mật khẩu. |
| `courses` | `lecturer_id`, name, code, description, mã tham gia (enrollment code) và cờ bật/tắt tham gia | `belongsTo` lecturer; `belongsToMany` students; `hasMany` documents. Xóa lecturer sẽ cascade course. |
| `course_enrollments` | course_id, student_id, timestamps, unique pair | Pivot cấp quyền Student xem course. Hai foreign key cascade. |
| `teaching_documents` | course_id, uploaded_by, original/stored name, mime, extension, size, status, error | `belongsTo` course. Upload tạo pending; queue processing cập nhật processing/processed/failed. |
| `document_processing_runs`, `document_extractions`, `document_chunks`, `document_sections`, `document_vector_references` | Lịch sử xử lý, văn bản chuẩn hóa, chunks (kèm metadata cấu trúc), outline chương/mục và ánh xạ vector Chroma | Cascade theo document/run/chunk; `latest_processing_run_id` giúp UI poll. |
| `document_sections` (bổ sung H1) | `content_word_count` (số từ mục sở hữu), `summary`, `summary_hash` (SHA-256 của prompt/nội dung mục), `summary_source` (`text`/`children`), `summary_key_points` (JSON ý chính kèm `vector_ids` đoạn con), `summary_vector_id` (vector tóm tắt trong Chroma) | Cây mục cha–con qua `parent_id`. Số vector Chroma của một run = số `document_chunks` + số mục có `summary_vector_id`. |
| `document_chunks` (bổ sung H1) | `node_type`: `child` cho đoạn con, `NULL` cho chunk phẳng cũ | Mục cha của đoạn con là `document_section_id` (đã có từ migration `000031`). |
| `jobs` | Hàng đợi database của Laravel | Dùng bởi `queue-worker` và `generation-worker`. |
| `learning_objects`, `learning_object_versions`, `learning_object_generation_runs` | Học liệu, snapshot phiên bản và từng lần chạy generation nền | Course có nhiều learning object; run lưu params/status/error an toàn. |
| `quizzes`, `quiz_questions`, `quiz_options` | Nội dung Quiz đã được Lecturer kiểm tra | Cascade từ learning object đến Quiz, câu hỏi và lựa chọn. |
| `quiz_attempts`, `quiz_attempt_answers` | Mọi lượt làm và câu trả lời của Student, thời hạn và bản nháp đã lưu | Cascade từ Quiz/attempt; giữ latest/best có thể tính lại. |
| `flashcard_progress`, `flashcard_study_sessions`, `flashcard_review_logs`, `flashcard_test_attempts` | Trạng thái FSRS từng thẻ, phiên học, lịch sử rating, bài kiểm tra Flashcard | Xem mục 19. |
| `learning_events` | Sự kiện học tập của Student | Nguồn cho analytics giảng viên và trang tiến độ Student. |
| `admin_audit_logs` | Người thực hiện và giá trị trước/sau khi Admin đổi role/status | Audit trail của Admin Control Center. |

## 8. Lệnh vận hành và tác động dữ liệu

| Lệnh (PowerShell, root repo) | Làm gì | Tạo/sửa dữ liệu? |
|---|---|---|
| `Copy-Item .env.example .env` | Tạo cấu hình local từ mẫu. Chỉ làm lần đầu hoặc khi muốn reset config. | Tạo `.env`; không tạo DB. |
| `docker compose up --build -d` | Build image nếu cần và khởi động tám service. API command chạy migration rồi seeder trước khi serve. | Tạo/cập nhật schema và seed idempotent; giữ volume cũ. |
| `docker compose ps` | Xem trạng thái container. | Không. |
| `docker compose logs api` | Xem startup/migration/error Laravel. | Không. |
| `docker compose exec api php vendor/bin/phpunit` | Chạy feature test Laravel. `CreatesApplication.php` ép SQLite in-memory cho test. | Chỉ tạo dữ liệu test tạm trong memory; không xóa user/course MySQL demo. |
| `docker compose exec api php artisan migrate --force` | Chạy migration đang thiếu trong MySQL container. Bình thường API startup đã làm việc này. | Có thể tạo/đổi schema. |
| `docker compose exec api php artisan db:seed --force` | Chạy `DatabaseSeeder`. | Bảo đảm ba account, khóa MTH 254 của cô Lan và ghi danh của Khánh Linh; `firstOrCreate`/`syncWithoutDetaching` không nhân bản seed. |
| `docker compose build --no-cache` | Build lại image không dùng cache. | Không sửa DB/volume, nhưng tốn thời gian. |
| `docker compose up -d --build ai` | Build lại và khởi động riêng FastAPI sau khi đổi code `ai-service`. | Không sửa DB/volume. |
| `docker compose down` | Dừng/xóa container và network. | Giữ `mysql_data`, `document_storage`, `chroma_data`, `ai_cache`. |
| `docker compose down -v` | Dừng và xóa cả volumes. | **Xóa không khôi phục** database, file upload, vector Chroma và cache sinh học liệu. Chạy `up` sau đó chỉ seed lại dữ liệu cơ bản; tài liệu phải xử lý (embed) lại. |
| `Set-Location frontend; npm run build` | Kiểm tra Vite compile production tại local. | Tạo/ghi đè `frontend/dist/` (build artifact). |

Tài khoản được source seeder đảm bảo: `lan.nguyen@flts.test` (giảng viên Nguyễn Thị Lan), `khanhlinh.mth@flts.test` (sinh viên Nguyễn Khánh Linh), `admin@flts.test`, đều có password `DemoPass123!`. Seeder cũng tạo khóa `MTH 254` (Toán Rời Rạc) của cô Lan và ghi danh Khánh Linh vào lớp mặc định. Course/tệp do người demo tạo có thể còn trong Docker volume từ lần chạy trước.

## 9. Chưa có trong repository hiện tại

Đối chiếu source ngày 11/11/2026:

- OCR cho ảnh trong DOCX và chữ viết tay, antivirus/file scanning và đánh giá chất lượng extraction tự động. Trang PDF không có lớp chữ thì đã có OCR (8b, 14/11/2026): `ai-service/app/services/ocr.py` dựng trang thành ảnh bằng pypdfium2, cho `gemini-3.5-flash-lite` chép lại, cache theo hash ảnh trong `ai_cache`; metadata có `ocr_pages`, `ocr_page_numbers`, `ocr_engine`.
- Xáo trộn câu hỏi/đáp án Quiz, anti-cheat và giới hạn số lần làm lại Quiz.
- Push notification thời gian thực qua WebSocket (hệ thống dùng polling theo tab visibility).
- Production-grade multi-device session: mỗi tài khoản chỉ có một `api_token_hash`, đăng nhập mới thay token cũ.
- Student xem/tải source document; document endpoint vẫn Lecturer-only.
- Export học liệu.
- Re-ranking (PB22) và bộ đánh giá RAG có dataset/ground truth (PB40–42).
- Lớp học phần theo đầy đủ thiết kế trong `sample_document/SESSION_PROMPTS_S1-S8.md`. C1 (bảng `class_sections`, API quản lý lớp, tham gia bằng mã lớp) và C2 (học liệu, phân quyền, analytics theo lớp, `app/Services/ClassSectionScope.php`) đã merge; C3 (giao diện: `useClassSections`, `ClassSectionPicker`, `ClassSectionManager`) đã merge; C4 (ma trận cách ly `ClassIsolationMatrixTest`, ràng buộc `ClassSectionConstraintsTest`, E2E) đã merge.
- Nút "Xử lý lại" cho tài liệu đã `processed` trên giao diện; hiện phải xóa và upload lại (endpoint retry chỉ nhận tài liệu `failed`).

Đã có code thật (không còn thuộc danh sách trên): RAG PDF/DOC/DOCX với ChromaDB + Gemini và ingestion có checkpoint; Quiz (timer cưỡng chế ở backend, báo cáo kết quả); Flashcard (FSRS, review/learn/test); Mindmap và Interactive Slides; regenerate learning object và restore version (`LearningObjectController@regenerate/restoreVersion`); learning events, Lecturer analytics và trang tiến độ Student; Admin Control Center với audit log; Background Task Center; Enrollment bằng mã tham gia; TopicGuard chặn chủ đề lạc đề (S1); hierarchical chunking với tóm tắt mục (H1). Bằng chứng và giới hạn của từng phần được ghi trong nhật ký phiên của `SESSION_HANDOVER.md` và `PROJECT_CONTEXT.md`.

## 10. Câu hỏi thường gặp khi demo

| Câu hỏi | Trả lời trung thực dựa trên repo |
|---|---|
| “Đây có phải MVP hoàn chỉnh không?” | Chưa hoàn toàn. Đã có account/RBAC, course, RAG, 4 loại học liệu, học tập/analytics và quản trị; các mục ở phần 9 (OCR, export, WebSocket...) chưa làm. |
| “Khi upload PDF, hệ thống đã đọc nội dung chưa?” | Chưa ngay lúc upload. `DocumentController@store` chỉ lưu file + metadata với `uploaded_pending_processing`; nội dung được đọc khi Lecturer bắt đầu xử lý và `ProcessTeachingDocument` chạy xong. |
| “AI service đang làm gì?” | FastAPI nhận lệnh từ Laravel (`RagService`, có internal token): parse/chunk/embed tài liệu vào Chroma, truy xuất, sinh học liệu bằng Gemini có trích dẫn nguồn, và tính lịch FSRS. Vue không gọi trực tiếp AI service. |
| “Student có thấy tất cả course không?” | Không. `CourseController@index` truy vấn `course_enrollments`, còn `ensureCanAccess()` chặn Student chưa được cấp quyền kể cả khi biết URL. |
| “Chỉ ẩn nút upload có đủ bảo mật không?” | Không. Route có `auth.token`, `role:lecturer`; controller còn đối chiếu `course.lecturer_id` với user đang đăng nhập. |
| “Tại sao dùng token chứ không dùng Laravel Sanctum?” | Source hiện dùng token random tự quản lý, hash trong `users`, một token/account cho demo. Đây là giới hạn đã ghi rõ, chưa phải giải pháp production. |
| “File nằm ở đâu?” | Laravel local storage `storage/app/documents/{course_id}`; Compose mount volume `document_storage` để file tồn tại qua rebuild container. |
| “Có test gì?” | Backend có 24 file feature test trong `backend/tests/Feature/` (199 test / 1292 assertion, chạy ngày 17/11/2026). Chạy trên MySQL bằng `phpunit -c phpunit.mysql.xml` với một database tên `*_test`; CI chạy cả SQLite và MySQL. AI service có 144 test pytest trong `ai-service/tests/` (chạy ngày 18/11/2026, cần ChromaDB thật cho một test tích hợp). CI chạy cả hai. Chạy cả hai trước demo để có bằng chứng của máy hiện tại. |
| “Vì sao tài liệu mới upload vẫn Pending?” | Upload chỉ lưu file; status chuyển `processing` → `processed`/`failed` sau khi Lecturer bấm xử lý và job nền chạy xong. |
| “Làm sao reset demo?” | `docker compose down -v` xóa dữ liệu; sau đó `docker compose up --build -d` chạy migration + seeder. Cần cảnh báo vì thao tác xóa tất cả upload/course, vector Chroma và cache AI local; tài liệu phải embed lại (tốn quota Gemini). |

## 11. Điểm cần giữ khi phát triển tiếp

- Giữ service layer frontend: không đưa `fetch()` trực tiếp trở lại nhiều component.
- Bất kỳ endpoint mới nào cũng cần backend authorization và test độc lập; Vue guard không thay thế authorization.
- Nếu thêm extraction/RAG, cần chọn có chủ đích queue/worker, file scanning, model/provider, embedding/vector DB, retry/error state và quyền Student trước khi đổi status document.
- Cập nhật `README.md`, `PROJECT_CONTEXT.md`, demo script và tests cùng với thay đổi behavior; không điền trạng thái hoàn thành chỉ vì đã có UI hoặc enum schema.

## 12. Cập nhật Sprint 1 — 26/09/2026

Các mục dưới đây là phần source có thật được bổ sung sau bản hướng dẫn ban đầu:

| Luồng | Frontend | Laravel | Dữ liệu / hạ tầng |
|---|---|---|---|
| Đăng ký | `views/RegisterView.vue`, `services/authService.js#register` | `POST /api/auth/register`, `AuthController@register` | Bảng `users`; chỉ cho role Lecturer/Student. |
| Quên/đặt lại mật khẩu | `PasswordRecoveryView.vue` | `AuthController@requestPasswordReset`, `resetPassword`, `PasswordResetMail` | `password_reset_tokens`: chỉ hash token, `expires_at`. |
| Kích hoạt tài khoản qua email | `RegisterView.vue`, `LoginView.vue` (nút "Gửi lại thư kích hoạt") | `AuthController@register`, `verifyEmail`, `resendVerification`, `WelcomeMail` | `users.email_verified_at`: tài khoản tự đăng ký phải bấm link ký số (hạn 24 giờ) mới đăng nhập được; tài khoản tạo bằng seeder/admin/test tự được coi là đã xác minh. |
| Duyệt giảng viên tự đăng ký | `RegisterView.vue` (ghi chú dưới ô vai trò), `AdminDashboardView.vue` ("Giảng viên chờ duyệt"), `AdminUsersView.vue` (lọc `?status=pending`) | `AuthController@register`, `login` (`code: account_pending`), `AdminUserController@update` | `users.account_status` thêm `pending`; admin duyệt bằng cách chuyển sang `active` (ghi vào `admin_audit_logs`); chỉ lần `pending` → `active` mới gửi `LecturerApprovedMail`. |
| Quản trị tài khoản | `AdminDashboardView.vue`, `adminService.js` | `AdminUserController@index/update`, `role:admin` | `users.account_status`; suspend xóa bearer token đang dùng. |
| Trung tâm điều hành Admin | `AdminDashboardView.vue`, `AdminUsersView.vue`, `AdminAuditLogView.vue`, `adminService.js` | `AdminDashboardController`, `AdminUserController`, `AdminAuditLogController`; `role:admin` | `admin_audit_logs` lưu người thực hiện và giá trị trước/sau; dashboard tổng hợp dữ liệu hiện hữu. |
| Sửa/tìm/tải document | `CourseDetailView.vue`, `courseService.js`, `documentService.js` | `CourseController@update`, `DocumentController@index/download` | Không đổi schema document; query và download vẫn bắt buộc ownership. |

Luồng token reset cần hiểu theo thứ tự: request hợp lệ luôn trả thông điệp chung để không lộ account; nếu user active tồn tại, server sinh raw token, chỉ lưu SHA-256 hash, gửi raw token qua email, rồi `resetPassword` kiểm tra hash + hạn dùng và xóa record trong transaction. Vì vậy token không dùng lại được.

`account_status` không chỉ là nút UI: `AuthenticateToken` từ chối và xóa token của user suspended; `AuthController@login` cũng trả 403. Admin không thể tự đổi role/status của mình và không thể bỏ/suspend Admin active cuối cùng.

Tình trạng document vẫn phải trình bày chính xác: file được lưu và metadata/list/search/download hoạt động, nhưng `uploaded_pending_processing` không phải state machine hay kết quả pipeline. Extraction/error/retry/RAG thuộc Sprint 2.

## 13. Cập nhật đường đọc Sprint 2 (05/10/2026)

Để đọc vertical slice RAG hiện tại, đi theo thứ tự: `docker-compose.yml` (worker/Chroma/env) → `backend/routes/api.php` → `DocumentProcessingController` → `ProcessTeachingDocument` → `RagService` → `ai-service/app/routers/documents.py` → `ai-service/app/services/ingestion.py` → `ai-service/rag_pipeline.py` → `frontend/src/services/ragService.js` → `CourseDetailView.vue`.

Các bảng mới cần hiểu là `document_processing_runs` (mỗi lần thử), `document_extractions` (text đã chuẩn hóa), `document_chunks` (đoạn + hash/source), và `document_vector_references` (liên kết chunk MySQL với vector Chroma). `TeachingDocument.latest_processing_run_id` chỉ là con trỏ để UI poll nhanh, không thay thế lịch sử runs.

Đây là implementation checkpoint, không phải tuyên bố RAG hoàn thành: local runtime đã xử lý thành công các PDF có thật bằng `gemini-embedding-2` (768 chiều) và `gemini-2.5-flash` (model sinh hiện tại là `gemini-3.5-flash-lite`, cấu hình qua `GEMINI_GENERATION_MODEL`), nhưng DOCX cần được chạy lại để lưu evidence độc lập; legacy DOC dùng `antiword` nhưng chưa có fixture DOC thật để xác minh fidelity; OCR/evaluation/quiz/publish/analytics vẫn chưa có. Xem `docs/SPRINT_2_EXECUTION_PLAN.md` và `docs/SPRINT_2_E2E_EVIDENCE.md` để biết evidence đã chạy và các blocker (tệp đã gỡ ngày 11/11/2026, xem lịch sử Git).

## 14. Bổ sung: batching và rate limit Gemini (05/10/2026)

Trong `ai-service/app/services/gemini.py`, hàm `embed()` không gửi toàn bộ document trong một request: nó chia chunk theo `GEMINI_EMBEDDING_BATCH_SIZE` (mặc định 40), tạo một `types.Content` cho mỗi chunk, rồi gọi Gemini theo từng batch. Nếu provider trả `429`/`RESOURCE_EXHAUSTED`, `embedding_retry_delay()` dùng exponential backoff từ 5 giây, tôn trọng gợi ý `Retry-After` dài hơn và chặn tối đa 60 giây. Document embedding thử tối đa `GEMINI_EMBEDDING_MAX_RETRIES=4`; query tương tác vẫn fail-fast với một lần gọi. Giới hạn này do FLTS cấu hình, không phải số lần bắt buộc của Google.

Lớp reliability mức 1 dùng collection `CHROMA_STAGING_COLLECTION` làm checkpoint bền vững theo batch. `process_document_content()` (trong `app/services/ingestion.py`) tính fingerprint ổn định, bỏ qua staging chunks đã có khi retry và chỉ promote sang `CHROMA_COLLECTION` sau khi đủ toàn bộ chunks. `ProcessTeachingDocument` commit artifacts MySQL trước khi gọi finalize; nếu persistence thất bại, nó chỉ bù trừ vectors của run mới để bảo toàn bản active trước đó. Đây là technical backlog, không phải Product Backlog/User Story mới. Chi tiết tại `docs/RAG_INGESTION_RELIABILITY.md` (tệp đã gỡ ngày 11/11/2026, xem lịch sử Git).

FastAPI còn giữ khóa in-process theo `document_id` (`ACTIVE_DOCUMENT_PROCESSING` trong `app/services/ingestion.py`). Laravel gọi `RagService::documentProcessingStatus()` trước manual retry; nếu request cũ vẫn sống sau khi HTTP caller ngắt, controller trả 409 mà không tạo processing run mới. Khóa này chỉ bao phủ deployment một FastAPI process hiện tại, chưa phải distributed lock cho mô hình nhiều replica.

HTTP client gọi `/documents/process` chờ tối đa 1200 giây; `ProcessTeachingDocument::$timeout` và queue-worker `--timeout` là 1260 giây, cao hơn một chút để lỗi timeout HTTP được bắt và ghi vào processing run trước khi worker ngắt job (UX2, 13/11/2026: lần xử lý đầu giáo trình Triết học 243 trang, 62 mục đã vượt mốc 600 giây cũ). Đây là thông số demo, không phải SLA production; file rất lớn vẫn có thể cần hàng đợi/timeout policy riêng. Khi lỗi provider xảy ra, FastAPI log chi tiết nội bộ nhưng trả Laravel một thông điệp an toàn, nhờ vậy UI không hiển thị raw provider diagnostics.

## 15. Đường đọc code Sprint 3 — Quiz Learning Object (06/10/2026)

Đọc theo chuỗi sau: `frontend/src/views/LearningObjectsView.vue` → `frontend/src/services/learningObjectService.js` → `backend/routes/api.php` → `LearningObjectController` → `RagService::generateQuiz()` → `ai-service/app/routers/learning_objects.py::generate_quiz()` → `ai-service/app/generators/quiz.py` → các model/migration `LearningObject`, `Quiz*` → `QuizAttemptController` → `StudentCourseView.vue` và `QuizAttemptView.vue`.

Điểm phân quyền quan trọng: Vue guard chỉ điều hướng giao diện. Laravel middleware/controller mới là authority: Lecturer phải sở hữu course; Student phải có enrollment; Student chỉ nhận object `published`. API Student không serialize `is_correct`, explanation hoặc citations trước khi nộp. Khi submit, controller còn kiểm tra option được chọn thuộc đúng question để tránh giả mạo ID.

Phiên bản không phải bản copy rời để Student chọn: nội dung hiện hành nằm trong `quizzes/quiz_questions/quiz_options`, còn `learning_object_versions.content_payload` là snapshot audit sau mỗi lần Lecturer sửa draft. API trả `current_version`; published quiz không còn được edit. Mọi attempt được lưu độc lập, nên latest/best có thể tính lại từ dữ liệu thật.

Chi tiết test và evidence xem `docs/SPRINT_3_EXECUTION_STATUS.md` (tệp đã gỡ ngày 11/11/2026, xem lịch sử Git). Tại thời điểm Sprint 3, Flashcards, Regenerate, restore version, timer cưỡng chế, analytics và learning-event tracking chưa có; các phần này đã được bổ sung ở các Sprint sau (mục 17–19 và mục 9).

## 16. Quiz background generation và xóa khóa học (06/10/2026)

Luồng tạo Quiz hiện tại: `LearningObjectsView.generateQuiz()` gửi UUID `request_id` → `LearningObjectController@storeQuiz` validate owner/document rồi tạo `LearningObject` + `LearningObjectGenerationRun` → trả HTTP 202 → `GenerateQuizLearningObject` chạy trên queue `generation` → gọi `RagService::generateQuiz()` → FastAPI retrieval/generation → transaction lưu Quiz/question/option/version → Vue gọi `LearningObjectController@show` mỗi 3 giây đến khi `completed` hoặc `failed`. Bảng `learning_object_generation_runs` giữ attempt, tham số, trạng thái và lỗi an toàn; retry tạo attempt mới, không ghi đè lịch sử.

Document ingestion dùng queue `documents`; Quiz dùng queue `generation`. Đây là lý do Compose có hai worker. Trong `ai-service/app/routers/documents.py`, endpoint document đọc upload bất đồng bộ rồi đưa phần extraction/embedding đồng bộ vào `run_in_threadpool()`, tránh retry Gemini dài khóa health check và request Quiz.

Luồng xóa course: `CourseManagementView` yêu cầu nhập đúng code → `courseService.destroy()` → `CourseController@destroy` xác minh Lecturer owner, confirmation và không có processing/generating task → `RagService::deleteCourseVectors()` → xóa file local → xóa course trong transaction. Foreign keys cascade enrollment, document run/chunk/reference, learning object/version/Quiz/question/option/attempt/answer. Nếu Chroma không xóa được, controller trả 503 an toàn trước khi đụng file/database.

## 17. Đường đọc code Sprint 4 Phase 1 — Flashcard (16/10/2026)

Đọc theo chuỗi: `LearningObjectsView.vue#generate()` → `learningObjectService.generateFlashcards()` → route `POST /courses/{course}/learning-objects/flashcards` → `LearningObjectController@storeFlashcards` → `GenerateFlashcardLearningObject` → `RagService::generateFlashcards()` → FastAPI `generate_flashcards()` (`app/routers/learning_objects.py` → `app/generators/flashcard.py`) → Chroma retrieval → Gemini structured JSON → Laravel lưu `learning_object_versions.content_payload`.

Không có bảng `flashcards` riêng. Mỗi phiên bản lưu snapshot JSON `{ cards: [...] }` trong `learning_object_versions`; `LearningObject::latestVersion()` lấy bản hiện hành. Khi giảng viên sửa draft, controller validate front/back/citations rồi tạo version mới. Publish yêu cầu tối thiểu 3 thẻ và mỗi thẻ có front, back, citation. Student chỉ lấy được object published của course đã enroll.

Frontend giảng viên dùng `FlashcardEditorView.vue`; phía Student dùng `StudentFlashcardView.vue`; cả hai tái sử dụng `FlashcardPlayer.vue` và `MathText.vue`. Ở Phase 1, Player chỉ giữ “đã hiểu/cần ôn lại” trong memory của component. Từ 17/10/2026, tiến độ ôn tập được lưu trên server qua `FlashcardStudyController` và lịch FSRS (xem mục 19).

`max_pages` không cắt file gốc hay xóa vector. FastAPI retrieve Top-K, sau đó giới hạn context theo số source locator/page duy nhất trước khi gửi Gemini để giảm latency/quota. Citation từ model chỉ là index; server mới map index đó về `vector_id`, `document_id`, `document_name`, `source_locator`, tránh model tự bịa nguồn.

Test trọng tâm: `SprintFourFlashcardApiTest.php` và `test_flashcard_generation.py`. Evidence runtime: `docs/SPRINT_4_PHASE1_EVIDENCE.md` (tệp đã gỡ ngày 11/11/2026, xem lịch sử Git).

## 18. Đường đọc code Sprint 4 — Mindmap và Interactive Slides (16/10/2026)

Đọc luồng tạo theo thứ tự: `LearningObjectsView.vue` → `learningObjectService.js` → `routes/api.php` → `LearningObjectController@storeMindmap/storeSlides` → `GenerateMindmapLearningObject` hoặc `GenerateSlideLearningObject` → `RagService::generateMindmap/generateSlides` → FastAPI `generate_mindmap/generate_slides` (`app/generators/mindmap.py`, `app/generators/slides.py`) → Chroma retrieval → Gemini structured JSON → `learning_object_versions.content_payload`.

Mindmap không có bảng riêng: snapshot JSON chứa `root` và `markdown`. FastAPI tạo ID ổn định (`root`, `node_1`, `node_1_1`) và map citation index sang metadata Chroma (`normalize_mindmap_node()` trong `app/generators/mindmap_structure.py`). `MindmapEditorView.vue` dùng `MindmapNodeEditor.vue` để sửa label; backend `mergeMindmapLabels()` giữ cấu trúc và citation của snapshot cũ. `MindmapViewer.vue` tự bố trí cây SVG, dùng `foreignObject` + `MathText.vue`, hỗ trợ zoom/pan/fold và xem nguồn nút.

Slide cũng không có bảng riêng: snapshot JSON chứa mảng `slides`. `SlideEditorView.vue` cho sửa title, layout, bullets và speaker notes; controller giữ citation cũ. `SlidePlayer.vue` hỗ trợ nút/phím mũi tên, tiến trình, fullscreen và notes. `detail(..., studentView: true)` xóa `speaker_notes` khỏi response, nên đây là kiểm soát backend chứ không phải ẩn UI.

RBAC giống Quiz/Flashcard: owner Lecturer mới được generate/edit/publish/archive; Student phải enrolled và chỉ thấy published. Test trọng tâm là `SprintFourMindmapSlideApiTest.php`, `test_mindmap_generation.py`, `test_slide_generation.py`; runtime evidence ở `docs/SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md` (tệp đã gỡ ngày 11/11/2026, xem lịch sử Git).

## 19. Đường đọc Quiz analytics, timer và Flashcard FSRS (17/10/2026)

Luồng giảng viên xem điểm: `CourseDetailView.vue` → `QuizResultsView.vue` → `learningObjectService.quizResults/quizAttemptResult` → route `quiz-results` → `LecturerQuizResultController`. Controller luôn xác minh role Lecturer, ownership course và Quiz thuộc đúng course trước khi trả answer key.

Luồng Quiz có thời gian: `QuizAttemptView.vue` lấy `server_time` và `expires_at`, tự lưu qua route PATCH attempt → `QuizAttemptController@saveDraft` → cột JSON `quiz_attempts.draft_answers`. Khi submit hoặc request draft đến sau hạn, backend chỉ chấm snapshot đã lưu trước hạn, ghi `auto_submitted` và tạo `quiz_attempt_answers`. Vì vậy đổi đồng hồ máy hoặc sửa payload cuối giờ không kéo dài hạn nộp.

Luồng ôn Flashcard: `StudentFlashcardView.vue` → `FlashcardPlayer.vue` → `learningObjectService` → `FlashcardStudyController`. Với mỗi rating 1–4, Laravel gọi `FsrsService` → FastAPI `/internal/v1/fsrs/schedule` (`app/routers/fsrs.py` → `app/services/fsrs.py`) → package `fsrs`, sau đó lưu card state/due/review log trong transaction. Endpoint này dùng internal token nhưng không dùng Gemini hay Chroma.

Bảng mới: `flashcard_progress` (trạng thái FSRS của một student/card), `flashcard_study_sessions` (phiên browse/review/learn), `flashcard_review_logs` (lịch sử rating idempotent bằng request UUID), `flashcard_test_attempts` (snapshot đề, câu trả lời và điểm). Quiz Test và FSRS tách nhau có chủ đích: làm bài kiểm tra không tự thay đổi lịch ôn.

Đọc test theo thứ tự `LearningExperienceApiTest.php` rồi `test_fsrs_schedule.py`. Bằng chứng runtime và giới hạn còn lại ở `docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md` (tệp đã gỡ ngày 11/11/2026, xem lịch sử Git).

## 20. Cấu trúc ai-service sau khi tách module (04/11/2026)

`ai-service/main.py` trước đây chứa toàn bộ logic (~2.300 dòng). Hiện nó chỉ tạo FastAPI app, đăng ký handler cho `PipelineError` và gắn các router; lệnh `uvicorn main:app`, URL endpoint và payload không đổi nên Laravel `RagService` không phải sửa.

| Thư mục/file | Vai trò | Nên mở khi |
|---|---|---|
| `app/config.py` | Đọc biến môi trường: tên collection Chroma, model Gemini, batch/retry, đường dẫn cache, `CHUNKING_MODE`, kích thước đoạn con, giới hạn ngữ cảnh mục cha, ngưỡng TopicGuard | Đổi cấu hình hoặc tìm giá trị mặc định |
| `app/security.py` | `require_service_token`: chặn mọi endpoint nội bộ thiếu `AI_SERVICE_TOKEN` | Lỗi 401 giữa Laravel và FastAPI |
| `app/routers/` | Endpoint mỏng: `system` (`/health`), `documents` (process, status, xóa vector, finalize), `retrieval` (search, source-preview, evidence), `learning_objects` (quiz/flashcard/mindmap/slides), `fsrs` | Lần theo một URL mà Laravel gọi |
| `app/schemas/` | Model Pydantic theo domain: request, bản nháp Gemini trả về, response | Đổi field/validation của một loại học liệu |
| `app/services/gemini.py` | Gemini client, phân loại lỗi 429/503, retry, `generate_structured_content`, `embed` | Lỗi quota, timeout, embedding |
| `app/services/vector_store.py` | Kết nối Chroma (active + staging), metadata chunk, xóa vector | Vấn đề lưu/xóa vector |
| `app/services/ingestion.py` | Khóa theo document, chọn `CHUNKING_MODE`, embed đoạn con và tóm tắt mục vào staging theo batch, promote, finalize; báo số lời gọi/token Gemini | Xử lý tài liệu bị lỗi/treo, retry |
| `app/services/retrieval.py` | Tìm kiếm ngữ nghĩa; với dữ liệu phân cấp: gom theo mục và trả ngữ cảnh mục cha (`hierarchical_search_result`, `section_window`); với dữ liệu phẳng: mở rộng chunk lân cận. Đọc toàn tài liệu (bỏ node tóm tắt), source preview | Kết quả truy xuất sai/thiếu |
| `app/services/summaries.py` | Tóm tắt mục từ dưới lên khi ingest (Gemini, cache `ai_cache`), ý chính trích dẫn đoạn con | Tóm tắt mục sai/thiếu, chi phí ingest |
| `app/services/topic_guard.py` | Chặn chủ đề lạc đề: ngưỡng cosine + Gemini phán xét (S1); với dữ liệu phân cấp đo trên đoạn con trúng | Chủ đề đúng bị chặn hoặc lạc đề lọt qua |
| `app/services/grounding.py` | Cache SQLite (`ai_cache`), kiểm tra citation index, sinh lại khi citation sai | Học liệu bị trích dẫn sai, cache |
| `app/generators/` | Prompt và ánh xạ output cho từng loại: `quiz`, `flashcard`, `mindmap`, `slides`, `evidence`; `document_outline` (dàn ý toàn tài liệu từ cây tóm tắt mục, map-reduce làm dự phòng), `mindmap_structure` (dựng/kiểm tra cây), `quality` (kiểm tra độ phủ, sửa bản nháp) | Chỉnh prompt hoặc chất lượng một loại học liệu |

Quy ước: module gọi chéo nhau qua tên module (ví dụ `gemini.embed(...)`, `config.EMBEDDING_BATCH_SIZE`) để test chỉ cần `monkeypatch` một chỗ. Test nằm ở `ai-service/tests/`, patch đúng module sở hữu hàm (ví dụ `monkeypatch.setattr(gemini, 'gemini_client', ...)`).
