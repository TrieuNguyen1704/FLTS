# 06. Kiến trúc Frontend (Vue 3)

> Mốc: `201e37e`. Đã đọc phần `<script>` của mọi view và component (một số file dài bị cắt ở 90 dòng khi đọc: `CourseAnalyticsView`), toàn bộ router, stores, services. **Chưa đọc từng dòng** phần `<template>` và CSS. Giao diện chưa chạy trên trình duyệt trong đợt này.

## 1. Khởi động và bố cục

`main.js` → `createApp(App).use(router)`; `App.vue` bọc route có `meta.requiresAuth` trong `layouts/AppShell.vue` (Sidebar, Topbar, slot). `AppToast` luôn hiện.

SPA build bằng Vite, phục vụ qua Nginx. Mọi view được **import tĩnh** trong router, không lazy-load (tài liệu nhóm ghi Vite cảnh báo bundle > 500 kB).

Không dùng UI framework hay Pinia. CSS tự viết trong `assets/main.css` (1.857 dòng), token tiền tố `--cds-*`, kèm `<style>` riêng của từng view.

## 2. Router (`router/index.js`), 27 route

| Nhóm | Route chính |
|---|---|
| Khách | `/login`, `/register`, `/password-recovery`, `/reset-password` (`guestOnly`) |
| Lecturer | `/lecturer/dashboard`, `/lecturer/courses`, `/lecturer/courses/:id`, `.../:courseId/analytics`, `.../learning-objects`, `.../learning-objects/:objectId` (Quiz editor), `.../quizzes/:objectId/results`, `.../flashcards/:objectId`, `.../mindmaps/:objectId`, `.../slides/:objectId` |
| Student | `/student/dashboard`, `/student/progress`, `/student/courses/:courseId`, `.../quizzes/:objectId`, `.../flashcards/:objectId`, `.../mindmaps/:objectId`, `.../slides/:objectId` |
| Admin | `/admin/dashboard`, `/admin/users`, `/admin/audit-logs` |
| Khác | `/` (chuyển theo role), `/access-unavailable`, 404 |

`beforeEach`: `authStore.initialize()` → khách vào route `guestOnly` thì về trang chủ theo role; chưa đăng nhập thì về `/login?redirect=`; sai role thì về trang chủ của role. Đây **chỉ là điều hướng**.

## 3. Quản lý trạng thái (`stores/`)

| Store | Nội dung | Ghi chú |
|---|---|---|
| `auth.js` | `token`, `user`, `initialized`; `initialize`, `login`, `logout` | `reactive()` + `localStorage` (`flts_token`, `flts_user`); xác minh `/auth/me` **một lần** mỗi lần tải trang |
| `backgroundTasks.js` | Danh sách tác vụ, polling | 3,5 giây khi có active, 15 giây khi rảnh; dừng khi tab ẩn; chỉ Lecturer |
| `taskTransitions.js` | `isObservedTerminalTransition` | Chỉ báo toast khi trình duyệt thấy chuyển từ active sang kết thúc |
| `toast.js` | Thông báo tự ẩn sau 4,2 giây | |

Trạng thái còn lại nằm cục bộ trong từng view (`ref`, `reactive`).

## 4. API client (`services/`)

- `api.js`: `apiRequest`, `apiDownload`, lớp `ApiError(message, status, errors)`; gắn bearer; tự xử lý JSON và `FormData`; 413 có thông điệp riêng. `VITE_API_BASE_URL` mặc định `/api`. **Đã xác nhận bằng grep: chỉ file này gọi `fetch`.**
- **Không có xử lý 401 toàn cục** (grep `401` trong services, stores, router không có kết quả). Khi token bị thu hồi giữa phiên, các view hiện lỗi; chỉ tải lại trang mới về `/login`.
- 9 service nghiệp vụ: `adminService`, `analyticsService`, `authService`, `courseService`, `documentService`, `learningObjectService`, `ragService`, `studentProgressService`, `taskService`.

## 5. Các view

| View | Script | Trách nhiệm và quy tắc phía client |
|---|---|---|
| `LoginView` | ngắn | Nút điền tài khoản demo, mật khẩu ghi cứng (`:15`); chuyển theo role hoặc `redirect` |
| `RegisterView` | ngắn | Validate tối thiểu; ánh xạ lỗi 422 vào trường; mặc định role lecturer |
| `PasswordRecoveryView` | ngắn | 2 chế độ theo query `token`, `email` |
| `LecturerDashboardView` | ngắn | Gọi danh sách document và LO **cho từng khóa** (N+1 request) |
| `CourseManagementView` | ngắn | Tạo, xóa khóa học; nhập đúng mã để xóa |
| `CourseDetailView` | 360 dòng script, 1.473 dòng tổng | 4 tab Overview, Documents, Learning objects, Students; upload; **hộp thoại xử lý mặc định "demo" = `max_pages: 25`, nhãn "Khuyên dùng"** (`processOption`, `:236`); quản lý mã tham gia |
| `LearningObjectsView` | 395 dòng script, 944 dòng tổng | Form 4 loại; preset Tập trung, Cân bằng, Mở rộng; `previewFingerprint` buộc phải kiểm tra nguồn mới cho đúng cấu hình; poll 3,5 giây |
| `QuizEditorView`, `FlashcardEditorView`, `MindmapEditorView`, `SlideEditorView` | ngắn | Hydrate từ API, lưu thành version mới, publish, archive; dùng `LearningObjectVersionPanel` |
| `QuizResultsView` | ngắn | Báo cáo theo sinh viên, chi tiết bài làm |
| `CourseAnalyticsView` | | 4 tab; bộ lọc ngày; drill-down |
| `StudentDashboardView`, `StudentProgressView`, `StudentCourseView` | ngắn | Dựa trên `/student/progress`; lọc phía client; nhập mã tham gia |
| `QuizAttemptView` | 155 dòng script | Đồng hồ theo `server_time`; tự lưu sau 300 ms; tự nộp khi hết giờ; cảnh báo rời trang |
| `StudentFlashcardView` | 176 dòng script | 6 tab; chọn đáp án "Học" sinh **ở client** từ các thẻ khác; test có đồng hồ và tự lưu |
| `StudentMindmapView`, `StudentSlideView` | ngắn | Xem; nút đánh dấu hoàn thành |
| `AdminDashboardView`, `AdminUsersView`, `AdminAuditLogView` | ngắn | Thống kê, lọc, sửa role và trạng thái; chặn tự sửa ở cả client |

## 6. Component quan trọng

| Component | Vai trò |
|---|---|
| `MathText` | Sửa ký hiệu font (cùng regex với backend), tách `$...$`, `$$...$$`, render KaTeX, escape HTML còn lại |
| `MindmapViewer` | Tự dựng cây SVG; mở dần theo nhánh, tập trung nhánh, tìm kiếm, pan, zoom, toàn màn hình |
| `FlashcardPlayer` | Lật thẻ, phím tắt Space, ←→, H, S, R, F, 1–4 |
| `SlidePlayer` | Chuyển slide, tiến trình, ghi chú, toàn màn hình |
| `LearningObjectVersionPanel` | Lịch sử, khôi phục, tạo lại (chỉ gửi `topic`, `difficulty`) |
| `BackgroundTaskCenter` | Ngăn kéo tác vụ trên topbar |
| `FileDropzone` | Kiểm tra đuôi file và 10 MB ở client |
| `AppModal`, `AppState`, `AppToast`, `BaseButton`, `BaseInput`, `StatusBadge`, `CourseCard`, `AppSidebar`, `AppTopbar`, `MindmapNodeEditor` | Dùng chung |

## 7. Mẫu xử lý form và lỗi

- Mẫu lặp lại: `loading`, `error`, `try/catch/finally`; lỗi hiện qua `error` hoặc `toast`.
- Validate cơ bản ở client, backend là nguồn quyết định; lỗi 422 được gắn vào trường ở Register và Course.
- Idempotency: tạo `crypto.randomUUID()` cho `request_id` khi sinh học liệu, review, event.
- Xác nhận: `window.confirm` ở editor, `AppModal` ở các nơi khác.

## 8. Tích hợp với backend

Mọi màn hình đều gọi API thật (không thấy dữ liệu giả trong phần đã đọc). Bảng ánh xạ view → service → route xem `10-api-inventory.md`.

**Hành vi không khớp đã xác nhận từ code:**

| # | Hiện tượng | Bằng chứng |
|---|---|---|
| F1 | Nút "Thử lại" trong Task Center hiện cho Mindmap, Slide thất bại, nhưng `retryTask` chỉ gọi API cho document, quiz, flashcard; với hai loại kia **không gọi API mà vẫn báo "Đã gửi lại"** | `stores/backgroundTasks.js` (`retryTask`), `BackgroundTaskController` (`retryable`), `BackgroundTaskCenter.vue:148-153` |
| F2 | Job Quiz regenerate mất `time_limit`, `passing_score`, còn panel không gửi các trường này | `LearningObjectVersionPanel.vue`, xem R7 |
| F3 | Mặc định xử lý tài liệu chỉ 25 trang đầu, nên "toàn tài liệu" thực chất chỉ phủ phần đã xử lý nếu giảng viên giữ mặc định | `CourseDetailView.vue:236`, `ingestion.py` |
| F4 | Mindmap whole-document cho `depth` tối đa 5, topic theo preset tối đa 4; regenerate backend tối đa 4 | `LearningObjectsView.vue:122-124`, `LearningObjectController.php:215` |
| F5 | Nhiều thông báo backend tiếng Anh hiện trực tiếp trên giao diện tiếng Việt, ví dụ lỗi đăng nhập | `LoginView`, `AuthController::login` |

## 9. Không có

Test frontend (không có file test, Vitest, Cypress, Playwright, ESLint trong `git ls-files frontend`), i18n (chuỗi tiếng Việt ghi cứng), xử lý 401 toàn cục, lazy-loading route, `.dockerignore`.
