# 04 — Các luồng chạy của hệ thống (sơ đồ tuần tự)

> **Bạn sẽ học được gì:** theo dõi **từng bước** dữ liệu đi qua frontend ↔ backend ↔ AI trong 4 tình huống: (1) đăng nhập + router guard, (2) một request API qua `services/api.js` kể cả lỗi 401, (3) kịch bản demo đầy đủ, (4) tác vụ chạy nền.
> **Cần đọc trước:** `02-vue-co-ban.md`, `03-kien-truc-frontend.md`. Nếu chưa quen sơ đồ tuần tự, đọc nhanh `05-doc-so-do.md` mục 3.
> **Quy ước đường dẫn:** `file:dòng` tính từ `frontend/src/`. Phần backend ghi rõ tiền tố `backend/…`, AI ghi `ai-service/…`.
> **Trong sơ đồ:** mũi tên liền `->>` = "gọi/gửi"; mũi tên nét đứt `-->>` = "trả lời". Thời gian đi **từ trên xuống dưới**.

---

## 1. Đăng nhập + router guard (phân quyền theo vai trò)

### 1.1. Ba vai trò
Hệ thống có **3 vai trò**: `lecturer` (giảng viên), `student` (sinh viên), `admin` (quản trị). Vai trò nằm trong đối tượng `user` mà server trả về, lưu ở `authStore` (`stores/auth.js:86` → `role`).

### 1.2. Sơ đồ đăng nhập

```mermaid
sequenceDiagram
    autonumber
    actor U as Người dùng
    participant L as LoginView
    participant S as authStore
    participant A as apiRequest
    participant B as Laravel API
    participant LS as localStorage
    participant R as router

    U->>L: nhập email, mật khẩu, bấm Đăng nhập
    L->>L: kiểm tra rỗng, bật loading
    L->>S: login(form)
    S->>A: authService.login: POST /auth/login
    A->>B: fetch, chưa có token nên không gắn Authorization
    B->>B: kiểm tra mật khẩu, tạo token 64 ký tự, lưu hash SHA-256
    B-->>A: 200 gồm token và user
    A-->>S: data
    S->>LS: persist: lưu flts_token và flts_user
    S-->>L: trả user
    L->>L: toast chào mừng
    L->>R: router.push(redirect hoặc trang chủ theo vai trò)
    R->>S: beforeEach: initialize
    S-->>R: đã đăng nhập
    R-->>U: vào trang đích
```

**Cách đọc sơ đồ này:** mỗi cột là một thành phần; đọc từng mũi tên theo số thứ tự (nhờ `autonumber`). Bước 1–2 là phần **giao diện** (view kiểm tra form). Bước 3–5 là **chuỗi gọi** `view → store → service/api → server`. Bước 6 (`B->>B`, mũi tên quay lại chính nó) là server tự xử lý: kiểm tra mật khẩu, tạo token **ngẫu nhiên 64 ký tự**, chỉ lưu **bản băm** của token trong cơ sở dữ liệu (nên lộ database cũng không dùng lại được token). Bước 9: `store` tự ghi vào `localStorage` (token + user) để F5 vẫn còn đăng nhập. Bước 12–14: `router.push` kích hoạt guard (mục 1.3) — lần này `initialize()` trả về "đã đăng nhập" ngay vì `login` đã đặt `state.initialized = true` (`stores/auth.js:53`).

**Bảng tham chiếu:**

| Bước | Code |
|---|---|
| Form + validate + loading | `views/LoginView.vue:22-28` |
| Gọi store | `views/LoginView.vue:30` → `stores/auth.js:49-56` |
| Service | `services/authService.js:5` |
| `apiRequest` | `services/api.js:23-51` |
| Server kiểm tra + tạo token | `backend/app/Http/Controllers/AuthController.php:45-64` (token ở `:60`, lưu hash ở `:62`) |
| Chuyển trang | `views/LoginView.vue:32-37` — nếu URL có `?redirect=...` thì quay lại đó, không thì về trang chủ theo vai trò |

### 1.3. Router guard — người gác cổng

Mọi lần đổi trang, `router.beforeEach` chạy **trước** khi trang hiển thị (`router/index.js:76-85`):

```js
// router/index.js:76-85
router.beforeEach(async (to) => {
  // Restore a saved session before deciding a protected route; backend middleware remains the security authority.
  const authenticated = await authStore.initialize()

  if (to.meta.guestOnly && authenticated) return homeForRole(authStore.role.value)
  if (!to.meta.requiresAuth) return true
  if (!authenticated) return { name: 'login', query: { redirect: to.fullPath } }
  if (to.meta.roles && !to.meta.roles.includes(authStore.role.value)) return homeForRole(authStore.role.value)
  return true
})
```

Mỗi route mang "nhãn" `meta` (`router/index.js:35-63`): `guestOnly` (chỉ cho người **chưa** đăng nhập — như `/login`), `requiresAuth` (phải đăng nhập), `roles: [...]` (vai trò được vào). Ví dụ `/lecturer/dashboard` có `meta: { requiresAuth: true, roles: ['lecturer'] }` (`:39`).

```mermaid
flowchart TD
    Start([Người dùng đi tới trang to]) --> Init["authStore.initialize<br/>khôi phục phiên, hỏi server GET /auth/me"]
    Init --> G{"Trang chỉ cho khách<br/>guestOnly và đã đăng nhập?"}
    G -- có --> H1["Chuyển về trang chủ theo vai trò"]
    G -- không --> RA{"Trang cần đăng nhập<br/>requiresAuth?"}
    RA -- không --> OK1([Cho vào])
    RA -- có --> AU{"Đã đăng nhập?"}
    AU -- chưa --> LG["Chuyển tới login kèm redirect = trang định vào"]
    AU -- rồi --> RL{"Trang có giới hạn roles<br/>và vai trò không nằm trong đó?"}
    RL -- có --> H2["Chuyển về trang chủ theo vai trò"]
    RL -- không --> OK2([Cho vào])
```

**Cách đọc sơ đồ này:** hình thoi là câu hỏi Có/Không; hình bầu dục là điểm kết thúc. Guard hỏi **lần lượt từ trên xuống**, câu nào "ăn" thì dừng. Ví dụ: sinh viên gõ tay `/lecturer/dashboard` → đã đăng nhập, trang cần đăng nhập, nhưng `roles` chỉ có `lecturer` → bị đẩy về `/student/dashboard` (`homeForRole`, `router/index.js:69-74`). Người chưa đăng nhập gõ `/lecturer/courses/1` → bị đẩy về `/login?redirect=/lecturer/courses/1`; sau khi đăng nhập `LoginView.vue:37` đưa họ quay lại đúng trang đó.

**Điều phải nhớ khi hội đồng hỏi:** guard chỉ là **tầng tiện dụng (UX)** — chính comment ở `router/index.js:77` nói *"backend middleware remains the security authority"*. Bảo mật thật nằm ở backend: `AuthenticateToken` (`backend/app/Http/Middleware/AuthenticateToken.php:20-28`) kiểm tra token và `EnsureRole` (`backend/app/Http/Middleware/EnsureRole.php:15`) trả **403** nếu sai vai trò. Có sửa `localStorage` giả vai trò thì gọi API vẫn bị chặn.

---

## 2. Một request API qua `services/api.js` (kể cả lỗi 401)

### 2.1. Sơ đồ

```mermaid
sequenceDiagram
    autonumber
    participant V as View
    participant SV as Service
    participant A as apiRequest
    participant LS as localStorage
    participant B as Laravel API
    participant W as window
    participant APP as App.vue
    participant ST as authStore
    participant R as router

    V->>SV: courseService.list()
    SV->>A: apiRequest('/courses')
    A->>LS: đọc flts_token
    A->>B: fetch /api/courses kèm Authorization Bearer token
    alt Thành công, status 2xx
        B-->>A: 200 và JSON
        A-->>SV: data
        SV-->>V: data, view gán vào ref
    else Lỗi nghiệp vụ hoặc kiểm tra dữ liệu, ví dụ 422
        B-->>A: 422 message và errors
        A-->>V: throw ApiError với message, status, errors
        V->>V: catch: hiện lỗi theo từng ô nhập
    else 401 và request có kèm token
        B-->>A: 401
        A->>W: dispatchEvent flts:session-expired
        A-->>V: throw ApiError 401 với câu hết phiên
        W->>APP: onSessionExpired
        APP->>ST: expire: xoá token và user
        APP->>R: replace tới login, reason=session-expired, redirect=trang hiện tại
    end
```

**Cách đọc sơ đồ này:** khối `alt … else … end` nghĩa là **"một trong các trường hợp"** — chỉ **một** nhánh xảy ra mỗi lần gọi. Phần trên `alt` (bước 1–4) là phần **chung** cho mọi request. Ba nhánh: (1) thành công → dữ liệu trả về view; (2) lỗi kiểm tra như 422 → `apiRequest` **ném** `ApiError` có đủ `message`, `status` và `errors` (lỗi theo từng ô) để view hiện ngay dưới ô nhập; (3) **401** → ngoài việc ném lỗi, nó còn **phát một sự kiện toàn cục** để `App.vue` đưa người dùng về trang đăng nhập. Mũi tên từ `A` sang `W` rồi sang `APP` cho thấy **hai thành phần không biết nhau**, chỉ liên lạc qua "loa phát thanh" `window`.

### 2.2. Từng bước kèm dòng code

| Bước | Điều xảy ra | Code |
|---|---|---|
| Đọc token | `localStorage.getItem('flts_token')` | `services/api.js:24` |
| Gắn token | `headers.set('Authorization', \`Bearer ${token}\`)` | `api.js:27` |
| Gửi | `fetch(\`${API_BASE_URL}${path}\`, …)` | `api.js:33` |
| Đọc JSON | `.json().catch(() => ({}))` | `api.js:34` |
| **401** | báo hết phiên + ném `ApiError` | `api.js:36-39`; phát sự kiện ở `:19-21` |
| Lỗi khác | thông điệp tiếng Việt riêng cho **413** (quá dung lượng) và **429** (quá nhanh), còn lại `Yêu cầu thất bại (mã)` | `api.js:41-48` |
| Nghe sự kiện | `App.vue:27` → `onSessionExpired` | `App.vue:14-25` |
| Xoá phiên | `authStore.expire()` | `stores/auth.js:77-80` |
| Về trang đăng nhập | `router.replace({ name: 'login', query: { reason: 'session-expired', redirect } })` | `App.vue:21` |
| Hiện thông báo | `LoginView` thấy `route.query.reason === 'session-expired'` và hiện đoạn giải thích | `views/LoginView.vue:68-70` |

### 2.3. Ba chi tiết đáng nhớ
1. **Vì sao 401 chỉ "báo hết phiên" khi request có token?** `reportSessionExpired(hadToken, path)` (`api.js:19-21`): nếu **không có token** (đang ở trang đăng nhập gõ sai mật khẩu) thì 401 không có nghĩa là hết phiên; và đường `/auth/login` được loại trừ để tránh tự đá chính mình.
2. **"Hết phiên" có thể do đăng nhập ở nơi khác.** Mỗi tài khoản chỉ có **một token** (đăng nhập mới → token cũ mất hiệu lực). Thông điệp ở `api.js:14` nói rõ điều này; backend: `AuthenticateToken.php:27`.
3. **Nhiều request lỗi cùng lúc** (trang tải 4 API song song) sẽ phát nhiều sự kiện; cờ `redirecting` (`App.vue:13-16`) bảo đảm chỉ **chuyển trang một lần**.

> Ghi chú: Knowledge base `06-frontend-architecture.md` còn ghi "thiếu xử lý 401 toàn cục" — **đã cũ**; code hiện đã xử lý như trên.

---

## 3. Kịch bản demo từ đầu đến cuối

Kịch bản (nguồn: `docs/redesign/03-scope.md` mục 1): **giảng viên** đăng nhập → tạo khoá học → tải tài liệu → AI sinh quiz → duyệt & xuất bản → **sinh viên** vào lớp → làm quiz → xem kết quả. Tách thành 3 sơ đồ cho dễ đọc.

**Hai từ khoá dùng chung ở các sơ đồ:** *Hàng đợi (queue)* = "hộp thư việc cần làm" lưu trong MySQL; *Worker* = tiến trình chạy nền lấy việc từ hộp ra làm.

### 3.1. Bước 1–3: đăng nhập, tạo khoá học, tải & xử lý tài liệu

```mermaid
sequenceDiagram
    autonumber
    actor GV as Giảng viên
    participant FE as Vue frontend
    participant API as Laravel API
    participant Q as Hàng đợi MySQL
    participant W as queue-worker
    participant AI as FastAPI AI

    Note over GV,API: Bước 1 - đăng nhập: xem mục 1

    GV->>FE: Tạo khóa học, điền tên và mã
    FE->>API: POST /courses
    API-->>FE: 201 course
    FE->>FE: toast, router.push tới course-detail

    GV->>FE: kéo thả tệp PDF DOC DOCX vào FileDropzone
    FE->>FE: kiểm tra đuôi tệp và dung lượng ngay trên trình duyệt
    FE->>API: POST /courses/:id/documents, FormData
    API-->>FE: 201 tài liệu, trạng thái Chờ xử lý

    GV->>FE: bấm Xử lý tài liệu, chọn 25 trang đầu hoặc toàn bộ
    FE->>API: POST /courses/:id/documents/:docId/processing-runs
    API->>Q: ghi job ProcessTeachingDocument, queue documents
    API-->>FE: 202 Đã đưa vào hàng đợi
    FE->>FE: đặt processing_status = processing, toast

    W->>Q: lấy job
    W->>AI: POST /internal/v1/documents/process, gửi tệp
    AI-->>W: số trang, đoạn văn đã lập chỉ mục
    W->>API: cập nhật trạng thái tài liệu thành processed

    loop polling 3,5 giây khi có tác vụ đang chạy
        FE->>API: GET /background-tasks
        API-->>FE: danh sách tác vụ
    end
    FE->>FE: thấy tác vụ completed, toast xong, tải lại danh sách tài liệu
```

**Cách đọc sơ đồ này:** `Note over GV,API` là **ghi chú** gắn với hai cột. Khối `loop` là phần **lặp lại**. Hãy để ý hai "nhịp": nhịp **nhanh** (bước 1–8: tạo khoá, tải tệp → server trả lời ngay) và nhịp **chậm** (bước 9–20: xử lý tài liệu). Với nhịp chậm, server trả **202 Accepted** ("đã nhận việc", chưa xong) rồi giao cho worker; frontend không đứng chờ mà **hỏi thăm định kỳ** (khối `loop`). Worker (cột `W`) mới là bên nói chuyện với AI, **không phải** trình duyệt.

| Việc | Frontend | Backend |
|---|---|---|
| Tạo khoá học | `views/CourseManagementView.vue:53-72` → `courseService.create` (`services/courseService.js:6`); sau đó `router.push` tới `course-detail` | `POST /courses` (`backend/routes/api.php:72`, `CourseController::store` `:32`) |
| Tải tài liệu | `views/CourseDetailView.vue:229-249` → `documentService.upload` (`services/documentService.js:5-10`, dùng `FormData`; trường tên `document`); kiểm tra tệp ở `components/FileDropzone.vue:13-21` | `POST /courses/{c}/documents` (`api.php:99`, `DocumentController::store` `:82`) |
| Bắt đầu xử lý | `views/CourseDetailView.vue:337-373` (`confirmProcessDocument`) → `ragService.startProcessing` (`services/ragService.js:5`); tuỳ chọn "demo" gửi `max_pages: 25` (`:340`) | `POST …/processing-runs` (`api.php:103`) → `DocumentProcessingController::start` (`:17`), dispatch job ở `:147` |
| Job xử lý | — | `backend/app/Jobs/ProcessTeachingDocument.php` (queue `documents` `:32`, timeout 1260s `:27`) → `RagService::processDocument` (`:15`) → `POST /internal/v1/documents/process` (`ai-service/app/routers/documents.py:15`) |
| Theo dõi tiến độ | `stores/backgroundTasks.js:66-82`; `CourseDetailView.vue:276-284` tải lại tài liệu khi tác vụ đổi trạng thái | `GET /background-tasks` (`api.php:96`, `BackgroundTaskController::index` `:13`) |

### 3.2. Bước 4–5: AI sinh quiz, duyệt và xuất bản

```mermaid
sequenceDiagram
    autonumber
    actor GV as Giảng viên
    participant FE as Vue frontend
    participant API as Laravel API
    participant Q as Hàng đợi MySQL
    participant GW as generation-worker
    participant AI as FastAPI AI

    GV->>FE: vào Thư viện học liệu, chọn Quiz, nhập chủ đề, chọn tài liệu
    GV->>FE: bấm Kiểm tra nguồn
    FE->>API: POST /courses/:id/learning-objects/source-preview
    API->>AI: POST /internal/v1/retrieval/source-preview
    AI-->>API: mức liên quan của nguồn
    API-->>FE: kết quả kiểm tra nguồn
    FE->>FE: chỉ cho bấm Tạo khi nguồn đủ liên quan

    GV->>FE: bấm Tạo Quiz
    FE->>API: POST /courses/:id/learning-objects/quizzes
    API->>Q: ghi job GenerateQuizLearningObject, queue generation
    API-->>FE: learning_object trạng thái queued
    FE->>FE: toast đã đưa vào hàng đợi, bắt đầu poll mỗi 3,5 giây

    GW->>Q: lấy job
    GW->>AI: POST /internal/v1/generation/quiz
    AI-->>GW: câu hỏi và đáp án sinh ra
    GW->>API: lưu Quiz bản nháp, trạng thái completed

    FE->>API: GET /courses/:id/learning-objects/:objId
    API-->>FE: generation.status = completed
    FE->>FE: toast, router.push tới trình sửa quiz

    GV->>FE: xem và sửa câu hỏi
    FE->>API: PATCH /courses/:id/learning-objects/:objId
    GV->>FE: bấm Xuất bản, xác nhận
    FE->>API: POST /courses/:id/learning-objects/:objId/publish
    API-->>FE: learning_object đã xuất bản, toast
```

**Cách đọc sơ đồ này:** bước 1–7 là phần **chuẩn bị** — hệ thống bắt giảng viên "kiểm tra nguồn" trước để tránh sinh quiz từ chủ đề **không có trong tài liệu** (nếu nguồn chưa đủ liên quan thì nút Tạo bị chặn, `LearningObjectsView.vue:381-390`). Bước 8–16 là **việc chạy lâu** (cùng khuôn "202 + worker" như mục 3.1) nhưng dùng **hàng đợi riêng `generation`** và worker riêng, để việc tương tác của giảng viên không phải xếp sau việc xử lý tài liệu dài. Bước 17–19: trình duyệt **hỏi thăm từng học liệu** đang `queued/generating`; khi thấy `completed` thì tự mở trình sửa quiz. Quiz sinh ra là **bản nháp** — sinh viên chỉ thấy sau khi **Xuất bản** (bước 22–24), và sau khi xuất bản thì không sửa được nữa (câu xác nhận ở `QuizEditorView.vue:64`).

| Việc | Frontend | Backend |
|---|---|---|
| Kiểm tra nguồn | `views/LearningObjectsView.vue:319-335` → `learningObjectService.previewSources` | `POST …/source-preview` (`api.php:111`, throttle `ai-source-preview`) → `RagService::previewSources` (`:60`) |
| Bấm Tạo | `LearningObjectsView.vue:368-415` (`generate`) chọn `generateQuiz` theo loại (`:394-399`) | `POST …/quizzes` (`api.php:112`, throttle `ai-generation`) → `LearningObjectController::storeQuiz` (`:40`) → `dispatchGeneration` (`:653-659`) |
| Job sinh Quiz | — | `backend/app/Jobs/GenerateQuizLearningObject.php` (queue `generation` `:29`, timeout 1800s `:23`) → `RagService::generateQuiz` (`:84`) → `POST /internal/v1/generation/quiz` (`ai-service/app/routers/learning_objects.py:18`) |
| Polling | `LearningObjectsView.vue:260-276` (`pollPending`), hẹn giờ `:464` | `GET …/learning-objects/{o}` |
| Sửa + xuất bản | `views/QuizEditorView.vue:48` (`save`), `:63-69` (`publish`) | `PATCH` (`api.php:120`), `POST …/publish` (`api.php:121`, `LearningObjectController::publish` `:374`) |

### 3.3. Bước 6–8: sinh viên vào lớp, làm quiz, xem kết quả

```mermaid
sequenceDiagram
    autonumber
    actor SV as Sinh viên
    actor GV as Giảng viên
    participant FE as Vue frontend
    participant API as Laravel API

    Note over SV,API: Đăng nhập bằng tài khoản sinh viên, xem mục 1. Guard đưa về student dashboard

    SV->>FE: nhập mã tham gia lớp
    FE->>API: POST /courses/join, body code
    API-->>FE: course và class_section
    FE->>FE: toast, đóng modal, tải lại tiến độ

    SV->>FE: mở khóa học
    FE->>API: GET /student/courses/:id/progress
    API-->>FE: khóa học và các học liệu đã xuất bản

    SV->>FE: mở Quiz
    FE->>API: GET học liệu và GET lịch sử các lượt làm
    SV->>FE: bấm Bắt đầu
    FE->>API: POST …/quiz-attempts
    API-->>FE: attempt, quiz, giờ hết hạn, giờ server
    FE->>FE: bắt đầu đồng hồ đếm ngược

    loop trong lúc làm bài
        FE->>API: PATCH …/quiz-attempts/:attemptId, lưu nháp đáp án
    end

    SV->>FE: bấm Nộp bài, hoặc hết giờ tự nộp
    FE->>API: POST …/quiz-attempts/:attemptId/submit
    API-->>FE: điểm và kết quả từng câu
    FE-->>SV: hiện kết quả ngay trong cùng trang

    GV->>FE: mở trang Kết quả quiz
    FE->>API: GET …/quiz-results
    API-->>FE: thống kê lớp và danh sách sinh viên
```

**Cách đọc sơ đồ này:** có **hai diễn viên** (`actor`): sinh viên và giảng viên; `Note over` nhắc rằng việc đăng nhập đã được mô tả ở mục 1. Khối `loop` là **lưu nháp tự động** — nếu sinh viên mất mạng hoặc tải lại trang thì đáp án đã chọn không mất (`QuizAttemptView.vue:100-112`). Chú ý **đồng hồ**: server gửi `expires_at` và `server_time` để frontend đếm ngược theo **giờ server**, không tin đồng hồ máy người dùng (`QuizAttemptView.vue:63`). Bước cuối là phía giảng viên: xem tổng hợp kết quả của cả lớp.

| Việc | Frontend | Backend |
|---|---|---|
| Vào lớp bằng mã | `views/StudentDashboardView.vue:50-66` → `courseService.joinCourse` (`services/courseService.js:16-17`) | `POST /courses/join` (`api.php:79`, `role:student`) → `CourseController::join` (`:150`) |
| Mở khoá học | `views/StudentCourseView.vue:30-39` → `studentProgressService.course` | `GET /student/courses/{c}/progress` (`api.php:93`) |
| Tải quiz | `views/QuizAttemptView.vue:35-50` (`load`, `Promise.all` hai yêu cầu) | `GET …/learning-objects/{o}`, `GET …/quiz-attempts` (`api.php:110,127`) |
| Bắt đầu / lưu nháp / nộp | `QuizAttemptView.vue:53` (`start`), `:100` (`saveDraft`), `:71` (`submit`) | `QuizAttemptController::start` (`:17`), `saveDraft`, `submit` (`:80`); `api.php:124-126` |
| Kết quả (giảng viên) | `views/QuizResultsView.vue:23-29` → `learningObjectService.quizResults` | `LecturerQuizResultController::index` (`:14`), `api.php:128` |

**Phân quyền ở backend:** mỗi route gắn `role:...` — ví dụ `quiz-attempts` chỉ cho `role:student` (`api.php:124`), `quiz-results` chỉ cho `role:lecturer` (`api.php:128`). Nên dù ai đó cố gọi nhầm API thì vẫn nhận **403**.

---

## 4. Tác vụ chạy nền — `BackgroundTaskCenter`

### 4.1. Vấn đề cần giải quyết
Xử lý tài liệu và sinh học liệu bằng AI mất từ vài chục giây đến vài phút. Nếu bắt trình duyệt chờ thì treo giao diện. Vì thế: server nhận việc rồi trả lời ngay, worker làm nền; frontend cần **biết khi nào xong** → dùng **polling** (hỏi định kỳ). Có một "trung tâm" gom mọi tác vụ để giảng viên theo dõi ở bất kỳ trang nào.

### 4.2. Ai làm gì

| Thành phần | Vai trò | Code |
|---|---|---|
| `BackgroundTaskCenter.vue` | Nút "Tác vụ" trên topbar + ngăn kéo danh sách; khởi động/dừng polling | `components/BackgroundTaskCenter.vue:9-17`; gắn vào `AppTopbar.vue:57` |
| `stores/backgroundTasks.js` | Giữ danh sách, đếm tác vụ đang chạy, hẹn giờ hỏi server | `stores/backgroundTasks.js` (151 dòng) |
| `stores/taskTransitions.js` | Hàm thuần: có vừa chuyển từ "đang chạy" sang "xong/lỗi"? | `taskTransitions.js:1-6` |
| `services/taskService.js` | `GET /background-tasks`, nút "thử lại" | `taskService.js:4-12` |
| `stores/toast.js` | Báo "xong/thất bại" bằng thông báo nổi | `toast.js:21` |

**Chỉ giảng viên** có polling: `fetchTasks` thoát sớm nếu `role !== 'lecturer'` (`backgroundTasks.js:23-28`); backend cũng chỉ cho `role:lecturer` (`api.php:96`).

### 4.3. Sơ đồ polling

```mermaid
sequenceDiagram
    autonumber
    participant C as BackgroundTaskCenter
    participant S as backgroundTasks store
    participant API as Laravel API
    participant T as toast store
    participant CD as CourseDetailView

    C->>S: onMounted, nếu là giảng viên thì startPolling
    S->>API: fetchTasks: GET /background-tasks
    API-->>S: tasks và active_count
    S->>S: lần đầu chỉ ghi nhớ trạng thái, không báo gì
    S->>S: scheduleNextPoll

    loop mỗi vòng
        alt tab đang ẩn
            S->>S: dừng, không hẹn giờ nữa
        else có tác vụ đang chạy
            S->>S: chờ 3,5 giây
        else không có tác vụ
            S->>S: chờ 15 giây
        end
        S->>API: GET /background-tasks
        API-->>S: tasks mới
        S->>S: so từng tác vụ với trạng thái đã thấy lần trước
        opt vừa chuyển từ đang chạy sang xong hoặc lỗi
            S->>T: toast Tác vụ hoàn tất hoặc thất bại
        end
        S-->>CD: state.tasks đổi, watch tải lại danh sách tài liệu
    end

    Note over C,S: Khi tab hiện lại, làm mới ngay. Khi component bị gỡ, stopPolling
```

**Cách đọc sơ đồ này:** `opt` là **"có thể có"** (chỉ chạy khi điều kiện đúng); `alt` bên trong `loop` là **chọn nhịp chờ**. Điểm thông minh nằm ở ba chỗ: (1) **nhịp thích ứng** — có việc đang chạy thì hỏi 3,5 giây/lần, rảnh thì 15 giây (`backgroundTasks.js:76-77`); (2) **tiết kiệm khi tab ẩn** — dừng hẳn, và hỏi ngay khi tab hiện lại (`:68-70`, `:84-91`); (3) **không báo trùng** — chỉ báo khi chính trình duyệt này đã **thấy** tác vụ ở trạng thái đang chạy rồi thấy nó xong (`taskTransitions.js:4-6`, `backgroundTasks.js:42-55`); lần tải đầu chỉ "ghi nhớ" nên không bắn một loạt thông báo cũ. Đây là polling bằng `setTimeout` **đệ quy** (xong một lần mới hẹn lần kế — `:78-81`), không phải `setInterval`, nên không bao giờ có hai lần hỏi chồng nhau.

Ngoài ra `views/LearningObjectsView.vue:464` có một vòng polling **riêng** (3,5 giây) cho các học liệu đang tạo — không dùng store này.

### 4.4. Vòng đời trạng thái của một tác vụ

```mermaid
stateDiagram-v2
    [*] --> queued: server nhận việc, trả 202
    queued --> processing: worker lấy job tài liệu
    queued --> generating: worker lấy job sinh học liệu
    processing --> completed: xử lý xong
    generating --> completed: sinh xong
    processing --> failed: lỗi hoặc quá thời gian
    generating --> failed: lỗi hoặc quá thời gian
    failed --> queued: giảng viên bấm Thử lại
    completed --> [*]
```

**Cách đọc sơ đồ này:** mỗi **ô tròn góc** là một trạng thái; mũi tên có nhãn là **sự kiện làm đổi trạng thái**; `[*]` là điểm bắt đầu/kết thúc. Trong code, nhóm "đang chạy" (`pending`, `queued`, `processing`, `generating`) và nhóm "kết thúc" (`completed`, `processed`, `failed`) được khai báo ở `stores/taskTransitions.js:1-2`; **chỉ chuyển từ nhóm đầu sang nhóm sau mới sinh toast** (`:5`). Hai điểm cần lưu ý: (1) `processed` là trạng thái của **tài liệu** (`processing_status`, thấy trong `StatusBadge`), còn **tác vụ nền** dùng `completed` (`backend/app/Http/Controllers/BackgroundTaskController.php:40`); frontend chấp nhận cả hai cho chắc (`taskTransitions.js:2`, `backgroundTasks.js:48`); (2) nút **Thử lại** (`retryTask`, `backgroundTasks.js:111-132`) gọi lại API xử lý/sinh và xoá trạng thái đã nhớ (`:124`) để lần chạy mới lại được báo.

---

## Tự kiểm tra

**Câu 1.** Sinh viên gõ tay địa chỉ `/lecturer/dashboard`. Hãy mô tả điều xảy ra từng bước (router guard) và nói vì sao đây **chưa phải** bảo vệ bảo mật thật sự.

**Câu 2.** Một request API nhận 401. Liệt kê chuỗi sự kiện từ `api.js` tới khi người dùng thấy trang đăng nhập. Vì sao dùng `CustomEvent` mà không để `api.js` gọi thẳng `router.push`?

**Câu 3.** Vì sao server trả `202` khi xử lý tài liệu/sinh quiz thay vì đợi xong mới trả lời? Frontend biết khi nào xong bằng cách nào?

**Câu 4.** Trong demo, "Kiểm tra nguồn" để làm gì và nút "Tạo" bị chặn khi nào?

**Câu 5.** Chu kỳ polling của `backgroundTasks.js` là bao nhiêu giây trong từng trường hợp? Hai biện pháp nào giảm tải khi người dùng không cần theo dõi?

<details>
<summary>Đáp án</summary>

1. Guard chạy `authStore.initialize()` → sinh viên đã đăng nhập; trang không `guestOnly`, có `requiresAuth`; nhưng `meta.roles = ['lecturer']` không chứa `student` → trả về `homeForRole('student')` → `/student/dashboard` (`router/index.js:76-85`). Đây chỉ là tầng UX; bảo mật thật nằm ở backend: `AuthenticateToken` kiểm tra token và `EnsureRole` trả 403 khi sai vai trò, nên dù lách được guard (vd. sửa `localStorage`) thì mọi lệnh gọi API vẫn bị chặn.
2. `api.js:36-39` thấy 401 có kèm token → `reportSessionExpired` phát `flts:session-expired` (`:19-21`) và ném `ApiError` → `App.vue:27` đang nghe → `onSessionExpired` (`:14-25`) gọi `authStore.expire()` (xoá token/user) → `router.replace` tới `login?reason=session-expired&redirect=…` → `LoginView.vue:68-70` hiện giải thích. Dùng sự kiện để `api.js` (lớp truyền thông thuần JS) **không phụ thuộc router/giao diện**, giữ các lớp tách biệt.
3. Việc AI mất vài chục giây đến vài phút, giữ kết nối sẽ treo giao diện và dễ quá thời gian. `202 Accepted` = "đã nhận việc"; worker làm nền. Frontend **hỏi thăm định kỳ** (polling): store `backgroundTasks` (3,5s/15s) và `LearningObjectsView` (3,5s) → khi thấy `completed/failed` thì thông báo và/hoặc tải lại dữ liệu.
4. Để kiểm tra chủ đề giảng viên nhập **có nằm trong tài liệu đã chọn** hay không (`POST …/source-preview`). Nút Tạo bị chặn khi chưa kiểm tra với cấu hình hiện tại, hoặc nguồn chưa đủ liên quan / chủ đề không có trong tài liệu (`LearningObjectsView.vue:381-390`).
5. 3,5 giây khi có tác vụ đang chạy, 15 giây khi rảnh (`backgroundTasks.js:76-77`). Giảm tải: **dừng khi tab ẩn** và **làm mới ngay khi tab hiện lại**; và **chỉ chạy cho giảng viên**.
</details>
