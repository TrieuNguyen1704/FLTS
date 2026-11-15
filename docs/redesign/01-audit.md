# 01 — Audit giao diện frontend FLTS

> Giai đoạn 1 của đợt redesign. **Chỉ đọc code**, không sửa gì. Ngày audit: 2026-11-15, nhánh `redesign`.
> Phạm vi: `frontend/src/views` (27), `components` (23), `layouts/AppShell.vue`, `assets/main.css`.
> Đường dẫn trong báo cáo tính từ `frontend/src/` (trừ khi ghi khác).
>
> **Độ tin cậy:** Số liệu ở mục 2, 3, 6, 7 là **thống kê tự động** (script đếm theo từng khai báo CSS / thẻ template, có thể lệch vài đơn vị). Các phát hiện có ghi "✔" đã được **xác minh bằng đọc code**. Script và lệnh để chạy lại nằm ở Phụ lục.

---

## Tóm tắt nhanh

Nền tảng **khá tốt**: đã có bộ token màu đầy đủ cho light/dark, có `:focus-visible` toàn cục, `AppModal` có bẫy focus + Esc, `AppState` được dùng ở 23 file, backend đã dịch lỗi sang tiếng Việt. Vấn đề chính không phải "thiếu nền" mà là **dùng nền không đều**:

- Chỉ có token màu là được tuân thủ tốt. **Spacing, cỡ chữ, bo góc** gần như không theo token: 550 khai báo padding/margin/gap dùng px rời vs. 109 lần dùng `var(--space-*)`; **62 giá trị `font-size` khác nhau**.
- Một nhóm view viết CSS **nén một dòng** (vd. `CourseAnalyticsView.vue:409` dài 5.798 ký tự) — khó bảo trì, và chính các view này lệch phong cách (góc vuông, cỡ chữ riêng).
- Hai "ngôn ngữ thiết kế" song song: **thẻ bo góc** (main.css, CourseDetail, LearningObjects) và **khối góc vuông viền mảnh** (Analytics, QuizResults, AdminDashboard, FlashcardPlayer).

---

## 1. Màn hình theo vai trò & thứ tự ưu tiên

Nguồn: `router/index.js:31-58`, `docs/analysis/knowledge-base/12-business-flows.md`.

### 1.1 Danh sách

| Vai trò | Route | View | Luồng (KB 12) | Dòng code |
|---|---|---|---|---|
| **Chung / khách** | `/login` | LoginView | F1 | 127 |
| | `/register` | RegisterView | F1 | 68 |
| | `/password-recovery`, `/reset-password` | PasswordRecoveryView | F2 | 93 |
| | `/account` | AccountView | — | 94 |
| | `/access-unavailable`, `*` | AccessUnavailableView, NotFoundView | — | 22, 14 |
| | (khung) | AppShell + AppSidebar + AppTopbar + AppBreadcrumb + BackgroundTaskCenter | mọi luồng | 22+80+78+65+526 |
| **Sinh viên** | `/student/dashboard` | StudentDashboardView | F3 (tham gia lớp), F10 | 213 |
| | `/student/courses/:id` | StudentCourseView | F7–F9 (điểm vào) | 165 |
| | `…/quizzes/:id` | QuizAttemptView | F7 | 512 |
| | `…/flashcards/:id` | StudentFlashcardView (+FlashcardPlayer) | F8 | 251 (+109) |
| | `…/mindmaps/:id`, `…/slides/:id` | StudentMindmapView, StudentSlideView (+MindmapViewer, SlidePlayer) | F9 | 15+15 (+379, 54) |
| | `/student/progress` | StudentProgressView | F10 | 161 |
| **Giảng viên** | `/lecturer/dashboard` | LecturerDashboardView | — | 178 |
| | `/lecturer/courses` | CourseManagementView (+CourseCard) | F3, F12 | 140 |
| | `/lecturer/courses/:id` | CourseDetailView (+FileDropzone, ClassSectionManager, StatusBadge) | F3, F4 | **1482** |
| | `…/learning-objects` | LearningObjectsView (+LearningObjectVersionPanel) | F5, F6 | **1000** |
| | `…/learning-objects/:id` | QuizEditorView | F6 | 181 |
| | `…/flashcards/:id`, `…/mindmaps/:id`, `…/slides/:id` | FlashcardEditorView, MindmapEditorView (+MindmapNodeEditor), SlideEditorView | F6 | 220, 51, 48 |
| | `…/analytics` | CourseAnalyticsView | F10 | 412 |
| | `…/quizzes/:id/results` | QuizResultsView | F10 | 118 |
| **Admin** | `/admin/dashboard`, `/admin/users`, `/admin/audit-logs` | AdminDashboardView, AdminUsersView, AdminAuditLogView | F11 | 143, 164, 81 |

### 1.2 Đề xuất thứ tự redesign (GĐ4)

Tiêu chí: (a) tần suất dùng trong luồng chính, (b) số người dùng (sinh viên ≫ giảng viên ≫ admin), (c) mức độ vấn đề tìm thấy ở mục 2–8.

| Đợt | Màn hình | Lý do |
|---|---|---|
| **0 — Khung** | AppShell, AppSidebar, AppTopbar, AppBreadcrumb, BackgroundTaskCenter, LoginView | Ai cũng thấy mỗi phiên. BackgroundTaskCenter là component nặng thứ 3 về hard-code (60 lỗi, cỡ chữ px). Làm cùng GĐ3. |
| **1 — Học tập của sinh viên** (F7–F9) | StudentDashboard → StudentCourse → **QuizAttempt** → **StudentFlashcard + FlashcardPlayer** → StudentMindmap/Slide + MindmapViewer/SlidePlayer → StudentProgress | Luồng dùng nhiều nhất. QuizAttempt **không có media query nào**; StudentFlashcard có 14 dòng CSS/template nén; MindmapViewer có lỗi tương phản dark mode. |
| **2 — Biên soạn của giảng viên** (F3–F6) | **CourseDetailView** → **LearningObjectsView** → 4 editor + VersionPanel → CourseManagement, LecturerDashboard | Hai file lớn nhất, là "trung tâm" của F3–F6. Editor Mindmap/Slide viết nén một dòng. |
| **3 — Phân tích** (F10) | CourseAnalyticsView, QuizResultsView | Phong cách lệch nhất (góc vuông, CSS nén 5.8k ký tự, drawer tự viết không có Esc/bẫy focus). |
| **4 — Còn lại** | Register, PasswordRecovery, Account, NotFound, AccessUnavailable, Admin × 3 | Ít dùng; phần lớn đã khá sạch (0 hard-code ở Register/PasswordRecovery/NotFound). |

---

## 2. Design tokens — giá trị hard-code

### 2.1 Token đang có (`assets/main.css:7-89`)

Màu (`--color-*`, đầy đủ cho dark ở `:91-127` và `prefers-color-scheme` ở `:129`), `--radius-sm/md/lg/pill`, `--shadow-sm/md/overlay`, `--focus-ring`, `--space-1..7`, `--ease`, `--font-sans/mono`, `--sidebar-width`, `--topbar-height`.

**Thiếu hẳn:** thang cỡ chữ (`--font-size-*`), line-height, font-weight, z-index, breakpoint (CSS var không dùng được trong `@media`, nhưng nên chốt giá trị), token cho overlay của drawer, shadow "nổi" cho thanh sticky.

### 2.2 Thống kê theo file (đếm theo khai báo CSS, bỏ khối `:root`)

| File | Màu cứng | px spacing | px kích thước | font-size (không token) | radius cứng | shadow cứng | **Tổng** |
|---|---:|---:|---:|---:|---:|---:|---:|
| `assets/main.css` | 6 | 94 | 52 | 82 | 1 | 0 | **235** |
| `views/LearningObjectsView.vue` | 0 | 46 | 4 | 23 | 0 | 0 | **73** |
| `views/CourseAnalyticsView.vue` | 2 | 46 | 5 | 17 | 0 | 1 | **71** |
| `views/CourseDetailView.vue` | 0 | 41 | 4 | 20 | 0 | 0 | **65** |
| `components/BackgroundTaskCenter.vue` | 2 | 25 | 9 | 13 | 9 | 1 | **59** |
| `views/StudentFlashcardView.vue` | 1 | 38 | 11 | 4 | 0 | 1 | **55** |
| `components/MindmapViewer.vue` | 3 | 27 | 9 | 8 | 0 | 1 | **48** |
| `views/StudentCourseView.vue` | 0 | 22 | 4 | 11 | 1 | 0 | 38 |
| `views/StudentDashboardView.vue` | 0 | 20 | 1 | 14 | 0 | 0 | 35 |
| `views/QuizAttemptView.vue` | 1 | 23 | 1 | 9 | 0 | 1 | 35 |
| `components/FlashcardPlayer.vue` | 0 | 19 | 6 | 8 | 0 | 0 | 33 |
| `components/SlidePlayer.vue` | 1 | 16 | 9 | 5 | 0 | 1 | 32 |
| `views/FlashcardEditorView.vue` | 2 | 12 | 1 | 3 | 5 | 2 | 25 |
| … (còn 20 file, mỗi file ≤ 22) | | | | | | | |
| **Tổng toàn frontend** | **18** | **550** | **131** | **258** | **19** | **8** | **984** |

Sạch hoàn toàn (0): BaseButton, BaseInput, AppModal, AppSidebar, AppTopbar, StatusBadge, FileDropzone, AppShell, CourseManagementView, RegisterView, PasswordRecoveryView, NotFoundView, AccessUnavailableView (style nằm trong main.css).

### 2.3 Chi tiết theo loại

**Màu cứng (18)** — ít, nhưng phần lớn là chỗ có rủi ro dark mode (xem mục 5):
- `components/MindmapViewer.vue:354` — `fill: white` ✔
- `components/BackgroundTaskCenter.vue:236` overlay `rgba(15,23,42,.35)`, `:250` shadow `rgba(0,0,0,.12)` ✔
- `views/CourseAnalyticsView.vue:409` — `.drawer-backdrop{background:rgba(16,28,52,.36)}`, `.detail-drawer{box-shadow:… rgba(16,28,52,.16)}` ✔
- `components/MindmapViewer.vue:338, 349`, `components/SlidePlayer.vue:44`, `views/QuizAttemptView.vue:361`, `views/StudentFlashcardView.vue:249`, `views/FlashcardEditorView.vue:175, 206` — shadow tự chế `rgba(15,23,42,…)` thay vì `--shadow-*` ✔
- `assets/main.css:511, 515, 1772, 1785, 1793, 1798` — `#ffffff`, `#c7d0dd`, `#aeb8c7` trên nền `--color-brand-ink` (trang login, logo sáng). Nền luôn tối nên không hỏng, nhưng nên thành token `--color-on-brand*` ✔

**Spacing px (550 vs 109 lần `var(--space-*)`)** — tỷ lệ dùng token ~17%. Các giá trị lẻ không nằm trên thang 4/8: 5, 6, 7, 9, 10, 11, 13, 14, 15, 18, 22px… ví dụ `CourseAnalyticsView.vue:409` (`padding:13px 16px`, `padding:13px 2px 11px`, `gap:18px`), `QuizAttemptView.vue:361` (`gap:18px`).

**Cỡ chữ — 62 giá trị khác nhau** cho 258 khai báo. Cùng một cỡ được viết nhiều cách: `0.8rem`/`.8rem`, `0.75rem`/`.75rem`/`12px`, `0.8125rem`/`.8125rem`/`13px`. Các giá trị gần nhau gần như không phân biệt bằng mắt: `.7, .72, .74, .75, .76, .78, .8, .82, .84, .85, .86, .88rem`. Đơn vị `px` cho chữ (không co giãn theo cài đặt trình duyệt): `BackgroundTaskCenter.vue:228, 273, 279, 297, 322, 361, 372, 377, 386, 420, 464, 485`; `MindmapViewer.vue:352, 354` ✔.

**Font-weight:** 6 mức `500, 600, 650, 700, 750, 800` — `650/750` không có ở Be Vietnam Pro tĩnh (bị làm tròn), nên thực tế không như ý định.

**Bo góc:** token dùng 57 lần; giá trị rời `2, 3, 4, 6, 8, 9, 10, 12px` ở `BackgroundTaskCenter.vue` (9 chỗ), `FlashcardEditorView.vue:175` (`12px`)… Ngoài ra nhiều view **không có bo góc nào** — xem mục 8.

**Kích thước cố định / style inline:** `CourseDetailView.vue:503, 508, 513` dùng `style="cursor: pointer;"` ✔; `QuizAttemptView.vue:361` và `StudentFlashcardView.vue:249` `top: 76px` hard-code thay vì `calc(var(--topbar-height) + var(--space-4))` ✔.

### 2.4 File nặng nhất (cần dọn kỹ khi redesign)

1. `assets/main.css` — 2.197 dòng, 82 font-size, 146 px spacing/size. Là nơi tập trung style dùng chung → sửa ở đây có hiệu ứng lan rộng.
2. `views/LearningObjectsView.vue`
3. `views/CourseAnalyticsView.vue` — toàn bộ CSS nằm trên 3 dòng (`:409-411`).
4. `views/CourseDetailView.vue`
5. `components/BackgroundTaskCenter.vue` — hệ thống cỡ chữ px + bo góc riêng.

**CSS / template viết nén một dòng (> 300 ký tự / dòng): 63 dòng ở 19 file**, nặng nhất `CourseAnalyticsView.vue:409` (5.798 ký tự), `StudentFlashcardView.vue:249` (3.508), `SlideEditorView.vue:39, 47` (~1.120), `StudentFlashcardView.vue:200, 240, 247` (~950), `LearningObjectVersionPanel.vue:81` (883).

---

## 3. Component — tự viết lại thay vì dùng component nền

### 3.1 Mức độ dùng component nền

| Component nền | Dùng | Phần tử thô tương ứng | Nhận xét |
|---|---:|---:|---|
| `BaseButton` | 75 (23 file) | `<button>` thô 84 (24 file) | Phần lớn `<button>` thô là hợp lý (tab, nút icon, ô lựa chọn đáp án). Đáng chú ý: `CourseDetailView` 10, `MindmapViewer` 12, `CourseAnalyticsView` 7 (phân trang `:409 .pagination button`, nút đóng `:359` dùng ký tự `×`), `FlashcardPlayer` 6, `StudentFlashcardView:200` (nút đánh giá 1–4). |
| `BaseInput` | 35 (13 file) | `<input>/<textarea>` 54, `<select>` 21 | **BaseInput chỉ hỗ trợ `<input>` và `modelValue` dạng String** → mọi `select`, `textarea`, `type="number"`, checkbox phải tự viết. Ví dụ `CourseManagementView.vue:132` tự dựng `<label class="field">…<textarea>` lặp lại markup của BaseInput. |
| `AppModal` | 15 (6 file) | — | Tốt: không có modal tự viết. Nhưng có **2 drawer tự viết** (mục 3.2). |
| `StatusBadge` | **1** (CourseDetailView) | 13 nơi dùng `.status-chip` thô | StatusBadge chỉ biết 4 trạng thái của **tài liệu** (`StatusBadge.vue:7-17`). Trạng thái học liệu/tài khoản/lớp được viết tay. |
| `AppState` | 61 (23 file) | 8 khối empty tự viết | Dùng tốt nhất. Xem mục 4. |

### 3.2 Chỗ tự viết lại cụ thể

- **Drawer tự viết (2):** `views/CourseAnalyticsView.vue:355-400` (`.drawer-backdrop` + `.detail-drawer`) và `components/BackgroundTaskCenter.vue:59-160` (`.task-drawer-overlay` + `.task-drawer`). Không có `role="dialog"`, không Esc, không bẫy focus, không trả focus ✔ (so với `AppModal.vue:36-73` đã làm đủ).
- **Nhãn trạng thái viết tay:** `.status-chip` ở `CourseDetailView.vue:696, 765, 837`, `LearningObjectsView.vue:628`, `QuizEditorView.vue:110`, `FlashcardEditorView.vue:110`, `MindmapEditorView.vue:37`, `SlideEditorView.vue:34`, `AdminUsersView.vue:98`; biến thể khác tên: `.status--*` (`CourseAnalyticsView.vue:316`, style riêng ở `:409`), `.engagement-status` (`StudentCourseView.vue:115`). Bảng nhãn tiếng Việt lặp lại: `statusLabel` ở `MindmapEditorView.vue:28` = `SlideEditorView.vue:25`; `typeLabels` ở `CourseAnalyticsView.vue:44`, `StudentCourseView.vue:17`, `StudentProgressView.vue:15`, `CourseDetailView.vue:94` (logic — **ghi nhận, không sửa** trong redesign).
- **Thẻ thống kê bấm được làm bằng `<article @click>`:** `CourseDetailView.vue:503, 508, 513` ✔.

### 3.3 Mẫu UI lặp lại — đề xuất gom thành component (chỉ đề xuất)

| Mẫu | Xuất hiện ở | Đề xuất |
|---|---|---|
| Tiêu đề trang: `eyebrow` + `h1` + mô tả + nút hành động | 22/27 view, ít nhất 5 kiểu wrapper (`.page-heading`, `.course-hero`, `.student-course-header`, `.login-page__intro`, khối không class) | `PageHeader` (slot `actions`) |
| Tabs | `CourseDetailView.vue:458` `.course-tabs`, `CourseAnalyticsView.vue:212` `.analytics-tabs`, `StudentFlashcardView.vue:185` `.study-tabs`, `LearningObjectsView.vue:447` `.learning-tabs`, `CourseDetailView.vue:657` `.lo-filter-pills` — 5 cách, chỉ 2 chỗ có `role="tablist"` | `AppTabs` |
| Thẻ chỉ số (metric/summary) | `.summary-card` (Lecturer/CourseDetail), `.metric-grid` (Analytics), `.student-summary`, `.progress-summary`, `.results-summary`, `.study-summary`, `.admin-metrics` | `StatCard` / `StatGrid` |
| Bảng + wrapper cuộn + phân trang | 7 tên wrapper khác nhau: `document-table-wrap`, `table-wrap`, `result-table-wrap`, `progress-table-wrap`, `version-table-wrap`… | `DataTable` (hoặc chuẩn hoá class dùng chung) |
| Thanh lọc (search + select) | `audit-filters`, `account-filters`, `catalog-filters`, `progress-filters`, `filter-bar`/`toolbar` (Analytics) | `FilterBar` |
| Drawer bên phải | 2 chỗ ở 3.2 | `AppDrawer` (dựa trên logic focus của AppModal) |
| Nhãn trạng thái | 3.2 | Mở rộng `StatusBadge` nhận `tone` + `label` (hoặc `StatusChip` mới) |
| Select / Textarea có label | xem 3.1 | `BaseSelect`, `BaseTextarea` |

---

## 4. Trạng thái loading / empty / error

### 4.1 Ma trận (đếm `AppState` theo `type`, cộng kiểm tra bằng mắt)

| View | Loading | Empty | Error | Ghi chú |
|---|:-:|:-:|:-:|---|
| StudentDashboard | ✔ | ✔ | ✔ | Empty phụ tự viết `.empty-copy` `:157` |
| StudentCourse | ✔ | ✔ | ✔ | |
| QuizAttempt | ✔ | — | ✔ | |
| StudentFlashcard | ✔ | ~ | ✔ | Empty viết tay `.mode-empty` `:194, 199` |
| StudentMindmap / Slide | ✔ | — | ✔ | |
| StudentProgress | ✔ | ✔ | ✔ | |
| LecturerDashboard | skeleton | ✔ | ✔ | Skeleton `:59-60`, không `aria-busy` |
| CourseManagement | skeleton | ✔ | ✔ | Skeleton `:115` |
| CourseDetail | ✔ | ~ | ✔ | Tải phụ (tài liệu, SV) lỗi chỉ báo **toast** `:159, 168` — danh sách trống không giải thích |
| LearningObjects | ✔ | ~ | ✔ | Lỗi tạo học liệu hiện `object.generation.error_message` `:630` |
| Quiz/Flashcard/Mindmap/Slide editor | ✔ | n/a | ✔ | |
| CourseAnalytics | ✔ ×4 | ~ | ✔ | Empty viết tay `.empty-cell` `:261, 295`, `.empty-activity` `:345` |
| QuizResults | ✔ | ✔ | ✔ | |
| AdminDashboard | ✔ | ~ | ✔ | `.admin-empty` `:112` |
| AdminUsers, AdminAuditLog | ✔ | ✔ | ✔ | |
| Account, Login, Register, PasswordRecovery | n/a | n/a | toast / lỗi field | Hợp lý |

**Kết luận:** độ phủ trạng thái **tốt** — không có view nào thiếu hẳn loading hoặc error. Vấn đề là **không nhất quán**: 2 kiểu loading (spinner `AppState` vs skeleton), 8 khối empty viết tay mỗi chỗ một kiểu, lỗi tải phụ chỉ hiện toast rồi biến mất.

### 4.2 Lỗi kỹ thuật thô có thể lọt tới người dùng

Cách xử lý chung (✔ đã đọc `services/api.js:23-50`): mọi lỗi đi qua `ApiError(data.message || fallback)`; view hiển thị `requestError.message || 'Thông báo tiếng Việt'`. Backend đặt `locale = vi` và **đã chặn các thông báo mặc định tiếng Anh** của Laravel (`backend/bootstrap/app.php:45-59`). Còn lại các lỗ hổng:

1. **Lỗi mạng / server tắt → chuỗi tiếng Anh của trình duyệt.** `fetch()` ném `TypeError` với message `"Failed to fetch"` (Chrome) / `"NetworkError when attempting to fetch resource."` (Firefox). `api.js:33` không bắt lỗi này, nên mọi chỗ `requestError.message || '…'` (≈ 50 chỗ, vd. `CourseDetailView.vue:148`, `LearningObjectsView.vue:255`, `AdminUsersView.vue:30`) sẽ **hiện nguyên chuỗi tiếng Anh** vì message không rỗng. ✔ (suy ra từ code; cần thử thật bằng cách tắt API). → Sửa đúng chỗ là **logic** (`services/api.js`), **ngoài phạm vi redesign — cần người dùng quyết định**.
2. **Mã HTTP thô:** fallback `Yêu cầu thất bại (${status})` (`api.js:46`), `Tải xuống thất bại (${status})` (`api.js:66`) — người dùng thấy "Yêu cầu thất bại (500)". Cũng là logic.
3. **`response.json()` lỗi** (backend trả HTML, vd. 502 từ proxy) → `data = {}` → rơi vào (2). OK về ngôn ngữ, nhưng vẫn là mã kỹ thuật.
4. **Lỗi xử lý tài liệu trong Trung tâm tác vụ:** `BackgroundTaskCenter.vue:142` hiện `task.error_message`, lấy từ `error_detail['message']` (`backend/app/Http/Controllers/BackgroundTaskController.php:60`) — nguồn từ pipeline tài liệu/AI service, **chưa xác minh** là đã dịch. Lỗi sinh học liệu (`LearningObjectsView.vue:630`) thì đã là tiếng Việt (`backend/app/Jobs/Generate*LearningObject.php` `markFailed`). ✔

Về **giao diện** (trong phạm vi): lỗi hiện bằng ít nhất 4 kiểu — `AppState type="error"`, toast, `.form-error`, `.inline-error` (`CourseAnalyticsView.vue:409`), `.field__error`. Nên chốt quy ước: lỗi tải trang → AppState; lỗi thao tác → toast; lỗi field → `field__error`.

---

## 5. Dark mode

Cơ chế tốt: token dark đầy đủ cho mọi màu (`main.css:91-127`), có fallback `prefers-color-scheme` (`:129-160`), có `color-scheme: dark`, không view nào tự override `[data-theme]`. Các token không định nghĩa lại ở dark (radius, space, font, `--color-cat-quiz/mindmap/slide` trỏ về token màu khác) là **đúng chủ ý**. Rủi ro còn lại:

| Mức | Vị trí | Vấn đề |
|---|---|---|
| **Cao** | `components/MindmapViewer.vue:353-354` ✔ | Nút gập/mở nhánh: chữ `fill: white` trên `fill: var(--color-accent)`. Ở dark, accent = `#5eead4` (xanh bạc hà sáng) → **chữ trắng trên nền sáng, tương phản ~1,5:1, gần như không đọc được**. Nên dùng `--color-on-accent`. |
| TB | `BackgroundTaskCenter.vue:236`, `CourseAnalyticsView.vue:409` (`.drawer-backdrop`) ✔ | Lớp phủ dùng rgba xanh-xám cố định (0.35/0.36) thay vì `--color-overlay` (dark = `rgba(0,0,0,.62)`) → ở dark, lớp phủ quá nhạt, drawer không tách khỏi nền. |
| TB | `SlidePlayer.vue:44`, `MindmapViewer.vue:338, 349`, `QuizAttemptView.vue:361`, `StudentFlashcardView.vue:249`, `FlashcardEditorView.vue:175, 206`, `BackgroundTaskCenter.vue:250`, `CourseAnalyticsView.vue:409` (`.detail-drawer`) ✔ | Đổ bóng tự chế màu slate độ mờ 0.06–0.16 → **mất hẳn trên nền tối** (token `--shadow-*` ở dark đã tăng lên 0.4–0.6). Thanh sticky của Quiz/Flashcard test sẽ không còn tách lớp khi cuộn. |
| Thấp | `FlashcardEditorView.vue:175` ✔ | Dùng `--color-surface-3` làm **màu viền** — ở dark (`#262c36`) gần trùng nền thẻ, viền gần như biến mất. Dùng `--color-border`. |
| Thấp | `CourseAnalyticsView.vue:409` (`.pagination button`, `.activity-list>button`, `.close-button`) | `<button>` thô không đặt `color` → lấy màu mặc định của trình duyệt (`buttontext`), chỉ ổn nhờ `color-scheme`. Nên đặt `color: var(--color-text)` tường minh (hoặc reset `button { color: inherit }` trong main.css `:174-180`). |
| Thấp | `main.css:511, 515, 1772-1798` | Màu chữ trên panel thương hiệu hard-code; không hỏng (nền luôn tối) nhưng không theo token. |

**Cần kiểm tra trên trình duyệt ở GĐ4** (không thể kết luận bằng đọc code): biểu đồ/heatmap trong Analytics, KaTeX trong `MathText`, nội dung SVG của Mindmap.

---

## 6. Accessibility

Điểm tốt: `:focus-visible` toàn cục (`main.css:187-190`), input có `box-shadow: var(--focus-ring)` (`:1022-1024`), AppModal đúng chuẩn dialog, các hàng bảng bấm được trong Analytics có `tabindex="0"` + phím (`CourseAnalyticsView.vue:252, 286, 314`), nút đóng có `aria-label`, không có `<img>` thiếu `alt`.

| Mức | Vị trí | Vấn đề |
|---|---|---|
| **Cao** | `CourseAnalyticsView.vue:355-400`, `BackgroundTaskCenter.vue:59-160` | Drawer: không Esc, không bẫy focus, không `role="dialog"`/`aria-modal`; focus vẫn nằm ở trang phía sau. |
| **Cao** | `CourseDetailView.vue:503, 508, 513` ✔ | `<article @click>` chuyển tab: không `tabindex`, không `role="button"`, không xử lý phím → **không dùng được bằng bàn phím**. |
| TB | `CourseAnalyticsView.vue:395` | `<article class="student-entry" @click>` trong drawer — cùng vấn đề. |
| TB | `CourseAnalyticsView.vue:270, 271, 331, 332`; `QuizResultsView.vue:68` ✔ | Ô tìm kiếm / `select` chỉ có `placeholder`, **không có label** hay `aria-label`. |
| TB | `CourseAnalyticsView.vue:409` (`.clickable-row:focus{outline:none}`) | Gỡ outline, chỉ đổi nền `--color-accent-subtle` — chỉ báo focus yếu (đặc biệt ở dark). |
| TB | `CourseAnalyticsView.vue:232` | Hàng bảng bấm được nhưng thiếu `role` (đọc màn hình không biết là điều khiển). |
| TB | Tabs ở mục 3.3 | Chỉ `LearningObjectsView.vue:447` và `CourseDetailView.vue:657` có `role="tablist"`; 3 bộ tab còn lại là `<nav>` + nút, không `aria-selected`/`aria-current`. |
| Thấp | `LecturerDashboardView.vue:59-60`, `CourseManagementView.vue:115` | Skeleton không có `aria-busy` / chữ ẩn "Đang tải" (AppState thì có). |
| Thấp | `BackgroundTaskCenter.vue` (12 chỗ), `MindmapViewer.vue:352, 354` | Cỡ chữ `px` 11–12px → không phóng theo cài đặt cỡ chữ trình duyệt; 11px quá nhỏ cho nội dung đọc. |
| Thấp | `SlidePlayer.vue:41` | `.slide-player{outline:none}` trên vùng nhận phím → mất chỉ báo focus. |
| Thấp | `main.css:296` | `.button:focus-visible{outline:none; box-shadow: var(--focus-ring)}` — ổn, nhưng `--focus-ring` là accent 28% alpha: cần kiểm tra tương phản ≥ 3:1 trên nút primary (nền accent). |

---

## 7. Responsive

Breakpoint chính trong `main.css`: `900px` (`:1962`) và `640px` (`:2020`). Sidebar co thành drawer trên mobile (AppShell). Mọi `<table>` đều nằm trong wrapper `overflow-x: auto` ✔ — trừ `StudentFlashcardView.vue:240` (`.history-table`, không có wrapper).

| Mức | Vị trí | Vấn đề |
|---|---|---|
| **Cao** | `views/QuizAttemptView.vue` (512 dòng) ✔ | **Không có `@media` nào** — màn hình sinh viên làm bài, rất có thể dùng trên điện thoại. Có `min-width: 300px` (`:381`) và thanh sticky `top: 76px` cứng (`:361`). Cũng không có media: `QuizEditorView`, `CourseCard`, `LoginView` (dựa vào main.css), `AccountView`. |
| TB | **11 breakpoint khác nhau**: 560, 620, 640, 650, 700, 720, 760, 768, 820, 900, 960px | Mỗi view tự chọn mốc → bố cục "gãy" ở các chiều rộng khác nhau. Nên chốt 3 mốc (vd. 640 / 900 / 1200). |
| TB | Bảng có `min-width` lớn: `AdminUsersView.vue:148` (900px), `StudentProgressView.vue:146` (920px), `main.css:1318` `.document-table` (760px), `LearningObjectVersionPanel.vue:81` (680px) | Không tràn trang (có wrapper) nhưng trên điện thoại phải cuộn ngang nhiều; StudentProgress là màn sinh viên → nên có dạng thẻ ở màn hẹp. |
| TB | `CourseAnalyticsView.vue:409` | `.activity-list>button{grid-template-columns:145px 1fr 260px}`, `.toolbar input{min-width:280px}` — có media ở `:410-411` nhưng chỉ bù một phần. |
| Thấp | `StudentCourseView.vue:147` `grid-template-columns: minmax(220px,1fr) 190px 190px`; `AdminUsersView.vue:134`, `AdminAuditLogView.vue:68` | Lưới filter cột cố định (đã có media xử lý ở 560–900px). |
| Thấp | `SlidePlayer.vue:41` `min-height: 600px`; `MindmapViewer.vue:356` `max-height: 620px` | Chiều cao cố định lớn trên màn thấp/ngang. |

---

## 8. Không nhất quán giữa các view

1. **Hai phong cách khối nội dung song song** (đếm khai báo `border` vs `border-radius` trong `<style>`):
   - *Góc vuông, viền mảnh* — `CourseAnalyticsView` (37 border / **0** radius), `QuizResultsView` (10/0), `AdminDashboardView` (9/0), `FlashcardPlayer` (8/0), `SlideEditorView` (5/0), `AdminUsersView` (10/1), `StudentProgressView` (11/1), `MindmapViewer` (15/1).
   - *Thẻ bo góc + bóng* — `main.css` (`.card`, `.course-card`, `.summary-card`), `CourseDetailView` (9 radius), `LearningObjectsView` (7), `BackgroundTaskCenter` (11, giá trị riêng).
   → Người dùng đi từ CourseDetail sang Analytics thấy như hai ứng dụng khác nhau.
2. **Tiêu đề trang:** `h1` toàn cục là `clamp(1.5rem, 2.4vw, 1.75rem)` (`main.css:206-213`) nhưng `CourseAnalyticsView.vue:409` ép `2rem` và đổi margin; `StudentCourseView.vue:131` đổi margin; LoginView có hệ riêng. Wrapper tiêu đề có ≥ 5 kiểu (mục 3.3); `QuizEditorView.vue:108` thiếu `eyebrow` trong khi các editor khác có; `StudentMindmapView`/`StudentSlideView` dùng breadcrumb làm tiêu đề phụ, view khác thì không.
3. **Cỡ chữ:** 62 giá trị; chữ phụ (meta, nhãn bảng) dao động `.68–.88rem` tuỳ view. Tiêu đề bảng: `th` `.72rem` uppercase ở Analytics, kiểu khác ở `document-table`.
4. **Khoảng cách:** ~17% dùng token; khoảng cách giữa các section dao động 14 / 16 / 18 / 22 / 24px.
5. **Tabs:** 5 cách cài đặt (mục 3.3) — gạch chân 3px (Analytics, StudentFlashcard), pill (CourseDetail filter), kiểu khác (`course-tabs`, `learning-tabs`).
6. **Trạng thái rỗng / lỗi:** xem mục 4 (AppState vs 8 khối tự viết; 5 kiểu hiển thị lỗi).
7. **Nhãn trạng thái:** `.status-chip` (main.css), `.status--*` (Analytics), `.engagement-status`, `.status-badge` (tài liệu) — 4 bộ màu/kích thước.
8. **Phong cách code:** nửa số view viết CSS nhiều dòng, nửa viết nén một dòng (mục 2.4) — hệ quả trực tiếp là các view nén lệch token nhiều hơn.

---

## 9. Tổng kết — 10 vấn đề quan trọng nhất

Xếp theo **mức ảnh hưởng tới người dùng** (không theo số lượng lỗi trong code).

| # | Vấn đề | Ảnh hưởng | Phạm vi / bằng chứng | Hướng xử lý (giai đoạn) |
|---|---|---|---|---|
| 1 | **Màn làm Quiz không responsive** | Sinh viên làm bài trên điện thoại — luồng F7 cốt lõi | `QuizAttemptView.vue` 0 `@media`, `:361` sticky `top:76px`, `:381` `min-width:300px` | GĐ4 đợt 1 |
| 2 | **Lỗi mạng hiện tiếng Anh / mã HTTP thô** | Mọi màn hình khi mất kết nối hoặc server lỗi | `services/api.js:33, 46, 66`; ≈ 50 chỗ `requestError.message \|\| …` | **Logic — cần bạn quyết định** có cho phép sửa `api.js` không |
| 3 | **Hai phong cách thiết kế song song** (góc vuông vs thẻ bo góc) | Cảm giác thiếu chuyên nghiệp, khó học cách dùng | Mục 8.1 — Analytics, QuizResults, AdminDashboard, FlashcardPlayer… | GĐ2 chốt một hướng, GĐ4 áp dụng |
| 4 | **Không dùng được bằng bàn phím ở vài điều khiển chính** | Người dùng bàn phím / trình đọc màn hình bị chặn | `CourseDetailView.vue:503-513` (thẻ tổng quan), 2 drawer không Esc/bẫy focus (`CourseAnalyticsView.vue:355`, `BackgroundTaskCenter.vue:59`) | GĐ3: `AppDrawer`; GĐ4 sửa markup |
| 5 | **Lỗi tương phản dark mode ở Mindmap** | Sinh viên/giảng viên không đọc được nút gập nhánh khi bật dark | `MindmapViewer.vue:353-354` | Sửa nhanh ở GĐ3/GĐ4 đợt 1 |
| 6 | **Không có thang cỡ chữ — 62 giá trị font-size** | Phân cấp thông tin mờ; chữ 11px khó đọc; px không phóng theo cài đặt | Mục 2.3; `BackgroundTaskCenter.vue` 12 chỗ px | GĐ3: thêm `--font-size-*`, `--font-weight-*` |
| 7 | **Spacing không theo token (17%) và 11 breakpoint** | Nhịp bố cục lệch giữa các màn, gãy ở chiều rộng khác nhau | 550 px spacing; mục 7 | GĐ3 chốt quy ước; GĐ4 dọn theo từng màn |
| 8 | **Thiếu component cho mẫu lặp** (PageHeader, Tabs, StatCard, DataTable, FilterBar, Drawer, Select/Textarea, StatusChip) | Gián tiếp: mỗi màn một kiểu, sửa một chỗ không lan ra | Mục 3.3 | GĐ3 |
| 9 | **Trạng thái empty/lỗi không thống nhất; lỗi tải phụ chỉ là toast** | Danh sách trống không giải thích được vì sao (CourseDetail) | Mục 4.1; `CourseDetailView.vue:159, 168` | GĐ4: dùng AppState inline cho tải phụ |
| 10 | **Đổ bóng/overlay tự chế mất tác dụng ở dark; input thiếu label ở Analytics/QuizResults** | Lớp phủ, thanh sticky không tách nền khi dark; đọc màn hình không biết ô nhập là gì | Mục 5 (8 chỗ shadow, 2 overlay); mục 6 (5 ô input) | GĐ3 thêm token shadow/overlay; GĐ4 thêm label |

**Ghi nhận thêm (không thuộc phạm vi redesign, chỉ báo cáo):** bảng nhãn `statusLabel`/`typeLabels` bị lặp ở 6 file `<script>` (mục 3.2) — nếu sau này cần đổi chữ, phải đổi ở nhiều nơi.

---

## Phụ lục — cách chạy lại (để nghiệm thu GĐ5)

Script dùng trong audit (chạy từ `frontend/src`, chỉ đọc):

```bash
# Các phần tử dùng component nền vs phần tử thô
for p in '<button' '<BaseButton' '<input' '<select' '<textarea' '<BaseInput' '<AppModal' '<StatusBadge' '<AppState'; do
  printf "%-14s %s\n" "$p" "$(grep -ro -- "$p" views components layouts | wc -l)"; done

# Tỷ lệ dùng token spacing
grep -roh "var(--space-[0-9])" --include=*.vue --include=*.css . | wc -l

# Màu cứng ngoài khối :root (trong <style> và main.css)
grep -nE "#[0-9a-fA-F]{3,8}\b|rgba?\(|\bwhite\b|\bblack\b" views/*.vue components/*.vue assets/main.css | grep -v "^assets/main.css:\([0-9]\|[0-9][0-9]\|1[0-5][0-9]\):"

# Breakpoint
grep -rhoE "@media *\([^)]*\)" --include=*.vue --include=*.css . | sort | uniq -c | sort -rn

# Cỡ chữ px
grep -noE "font-size: *[0-9]+px" views/*.vue components/*.vue assets/main.css

# Dòng nén > 300 ký tự
awk 'length($0)>300 {print FILENAME":"FNR}' views/*.vue components/*.vue

# Nút / phần tử bấm được không phải button
grep -nE "<(div|span|article|tr|li)[^>]*@click" views/*.vue components/*.vue
```

Bảng ở mục 2.2 tạo bằng một script Python nhỏ tách `<style>` thành từng khai báo `thuộc-tính: giá-trị` (để đếm đúng cả CSS viết nén một dòng) và phân loại theo: màu (hex/rgb/hsl/white/black ngoài `var()`), px ≠ 0 trong padding/margin/gap/inset, px trong width/height, mọi `font-size`, `border-radius` không dùng `--radius-*` (trừ `50%`/`0`), `box-shadow` có màu cứng. Kết quả sau mỗi đợt redesign nên giảm dần về 0 cho cột màu/radius/shadow.
