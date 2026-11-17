# 03 — Phạm vi redesign theo hạn chót

> Ngày lập: 2026-11-17, nhánh `redesign`. Nguồn: `frontend/src/router/index.js`, `frontend/src/views/`, `docs/redesign/01-audit.md`.
> Đường dẫn tính từ `frontend/src/` (trừ khi ghi khác). Số `#n` là số thứ tự vấn đề trong mục 9 của `01-audit.md`.

## Hạn chót

| Mốc | Ngày |
|---|---|
| **Đóng băng giao diện** | **03/12/2026** |
| **Nộp toàn bộ tài liệu** | **05/12/2026** |

Từ 17/11 còn khoảng 16 ngày cho GĐ2–GĐ5, nên không thể redesign kỹ cả 26 view. Phạm vi được khoanh theo **kịch bản demo trước hội đồng**. Lịch chi tiết: mục "Mốc thời gian" trong `00-workflow.md`.

> **Về số lượng view:** thư mục `views/` có **26 file** `.vue`. Audit và yêu cầu ghi "27" có lẽ vì đếm route `/reset-password` thành màn riêng; thực tế route này dùng chung `PasswordRecoveryView`. Tài liệu này phân hạng theo 26 file.

---

## 1. Kịch bản demo → route / view / component / vấn đề audit

Kịch bản: giảng viên đăng nhập → tạo khoá học → tải tài liệu → AI sinh quiz → duyệt và xuất bản → sinh viên vào lớp → làm quiz → xem kết quả (**cả sinh viên và giảng viên**).

| # | Bước | Route | View | Component chính | Vấn đề audit liên quan |
|---|---|---|---|---|---|
| 1 | GV đăng nhập | `/login` → `/lecturer/dashboard` | LoginView, LecturerDashboardView | BaseInput, BaseButton, BrandLogo; khung AppShell / AppSidebar / AppTopbar | Màu hard-code trên panel thương hiệu (`assets/main.css:511, 515, 1772-1798`); LoginView không có media riêng; skeleton dashboard thiếu `aria-busy` (`LecturerDashboardView.vue:59-60`) |
| 2 | Tạo khoá học | `/lecturer/courses` (nút "Tạo khóa học" từ dashboard dẫn tới đây) | CourseManagementView | AppModal "Tạo khóa học", CourseCard, BaseInput + `<textarea>` tự dựng (`:132`) | Thiếu BaseTextarea (audit 3.1); skeleton thiếu `aria-busy` (`:115`); CourseCard không có media query |
| 3 | Tải tài liệu | `/lecturer/courses/:id` | CourseDetailView (1482 dòng) | FileDropzone, StatusBadge, ClassSectionManager, ClassSectionPicker, AppModal ×7, AppBreadcrumb; **BackgroundTaskCenter** (theo dõi xử lý tài liệu, nằm trong AppTopbar) | `<article @click>` không dùng được bằng bàn phím + `style="cursor: pointer;"` inline (`:503-513`, #4); `.status-chip` viết tay (`:696, 765, 837`); lỗi tải phụ chỉ báo toast (`:159, 168`, #9); 65 giá trị hard-code. BackgroundTaskCenter: drawer không Esc / bẫy focus / `role="dialog"` (#4), overlay và shadow rgba hỏng ở dark (`:236, 250`), 12 font-size px (#6) |
| 4 | AI sinh quiz | `/lecturer/courses/:courseId/learning-objects` | LearningObjectsView (1000 dòng) | Form sinh học liệu, BaseInput ×8, ClassSectionPicker, AppModal; BackgroundTaskCenter | 73 hard-code (nặng thứ 2); tabs tự viết `.learning-tabs` (`:447`); `.status-chip` (`:628`); hiển thị `generation.error_message` (`:630`) |
| 5 | Duyệt & xuất bản | `/lecturer/courses/:courseId/learning-objects/:objectId` | QuizEditorView | LearningObjectVersionPanel, MathText, BaseButton "Phê duyệt và xuất bản" | Thiếu `eyebrow` so với các editor khác (`:108`); không có media query; `.status-chip` (`:110`); VersionPanel CSS nén 883 ký tự + bảng `min-width: 680px` (`LearningObjectVersionPanel.vue:81`). Hộp xác nhận dùng `window.confirm` (`:64`) — **logic, giữ nguyên** |
| 6 | SV vào lớp | `/login` → `/student/dashboard` (nhập mã lớp) → `/student/courses/:courseId` | StudentDashboardView, StudentCourseView | AppModal nhập mã tham gia, BaseInput, AppState, AppBreadcrumb | StudentDashboard: 35 hard-code, empty tự viết `.empty-copy` (`:157`). StudentCourse: `.engagement-status` riêng (`:115`), lưới filter cột cố định (`:147`), đổi margin h1 (`:131`) |
| 7 | Làm quiz | `/student/courses/:courseId/quizzes/:objectId` | QuizAttemptView (512 dòng) | MathText, BaseButton, AppBreadcrumb | **#1: không có `@media` nào**; sticky `top: 76px` cứng (`:361`); `min-width: 300px` (`:381`); shadow rgba tự chế mất ở dark (`:361`, #10) |
| 8a | SV xem kết quả | (cùng route bước 7) | QuizAttemptView — khối kết quả hiện ngay sau khi nộp | `.question-result-badge`, đáp án đúng/sai, điểm gần nhất / cao nhất | Như bước 7 |
| 8b | GV xem kết quả | `/lecturer/courses/:courseId/quizzes/:objectId/results` (mở từ tab Học liệu của CourseDetail, `:717`) | QuizResultsView | AppState, MathText, AppBreadcrumb | Phong cách góc vuông viền mảnh lệch phần còn lại (#3, 10 border / 0 radius); ô lọc chỉ có placeholder, thiếu label (`:68`, #10) |

**Khung chung** (AppShell, AppSidebar, AppTopbar, AppBreadcrumb, BackgroundTaskCenter) xuất hiện ở mọi bước sau đăng nhập → làm **trước tiên**.

---

## 2. Phân hạng 26 view

| Hạng | Cách xử lý | Số view | View |
|---|---|---:|---|
| **1** | Redesign kỹ: bố cục, phân cấp, trạng thái, responsive, a11y, light/dark | 10 | LoginView, LecturerDashboardView, CourseManagementView, CourseDetailView, LearningObjectsView, QuizEditorView, StudentDashboardView, StudentCourseView, QuizAttemptView, QuizResultsView |
| **2** | Chỉ áp design system chung | 11 | StudentFlashcardView, StudentMindmapView, StudentSlideView, StudentProgressView, CourseAnalyticsView, FlashcardEditorView, MindmapEditorView, SlideEditorView, RegisterView, PasswordRecoveryView, AccountView |
| **3** | Để nguyên, chỉ hưởng thay đổi từ token / `main.css` | 5 | AdminDashboardView, AdminUsersView, AdminAuditLogView, NotFoundView, AccessUnavailableView |
| | | **26** | |

### Hạng 1 — nằm trong kịch bản demo

Hội đồng sẽ nhìn trực tiếp các màn này. Kèm theo là khung và các component con xuất hiện trong demo: AppShell, AppSidebar, AppTopbar, AppBreadcrumb, BackgroundTaskCenter, CourseCard, FileDropzone, StatusBadge, ClassSectionManager, ClassSectionPicker, LearningObjectVersionPanel, MathText (chỉ phần hiển thị).

### Hạng 2 — người dùng thường gặp, không có trong demo

Học liệu khác của sinh viên (Flashcard, Mindmap, Slide, Tiến độ), editor khác của giảng viên, Phân tích khoá học, và các màn tài khoản. Phạm vi xử lý:

- Thay giá trị cứng bằng token (màu, spacing, cỡ chữ, bo góc, shadow).
- Dùng component nền và khung trang chung (PageHeader, StatusChip, AppTabs… khi đã có).
- Sửa lỗi a11y / dark mode **mức Cao** trong audit: MindmapViewer `:353-354` (chữ trắng trên accent ở dark, #5); drawer CourseAnalytics `:355-400` (Esc, bẫy focus — dùng AppDrawer).
- **Không** đổi bố cục, không thêm tính năng hiển thị mới.

### Hạng 3 — admin và màn hiếm gặp

Admin chỉ một nhóm nhỏ dùng; NotFound / AccessUnavailable chỉ gặp khi lỗi điều hướng. Không sửa file; trước khi đóng băng chỉ mở thử ở light/dark để chắc không vỡ do thay đổi token.

---

## 3. Thứ tự làm Hạng 1 và độ khó

Đi theo **thứ tự kịch bản**: component dựng ở màn trước được dùng lại cho màn sau, và lúc nào cũng có một đoạn demo chạy liền mạch.

| Thứ tự | Màn | Độ khó | Lý do ước lượng |
|---:|---|---|---|
| 0 | Khung: AppShell, AppSidebar, AppTopbar, AppBreadcrumb + BackgroundTaskCenter | Vừa | BackgroundTaskCenter 526 dòng, 59 hard-code, cần AppDrawer; 4 file khung còn lại đã sạch |
| 1 | LoginView | Nhỏ | 127 dòng, style nằm ở `main.css`; chỉ token hoá panel thương hiệu + kiểm tra mobile |
| 2 | LecturerDashboardView | Nhỏ | 178 dòng, skeleton + summary-card |
| 3 | CourseManagementView (+ CourseCard) | Nhỏ | 140 dòng, 0 hard-code; thêm BaseTextarea cho modal tạo khoá học |
| 4 | CourseDetailView (+ FileDropzone, ClassSectionManager/Picker, StatusBadge) | **Lớn** | 1482 dòng, nhiều tab, 7 modal, lỗi bàn phím ở thẻ tổng quan, lỗi tải phụ |
| 5 | LearningObjectsView | **Lớn** | 1000 dòng, form sinh AI nhiều trạng thái và tuỳ chọn phạm vi tài liệu |
| 6 | QuizEditorView (+ LearningObjectVersionPanel) | Vừa | View chỉ 181 dòng, nhưng VersionPanel CSS nén + bảng rộng, có MathText |
| 7 | StudentDashboardView | Vừa | 213 dòng, 35 hard-code, modal nhập mã lớp, empty tự viết |
| 8 | StudentCourseView | Nhỏ | 165 dòng, chuẩn hoá nhãn trạng thái + lưới filter |
| 9 | QuizAttemptView | **Lớn** | 512 dòng, dựng responsive từ đầu, nhiều trạng thái (đang làm / hết giờ / kết quả), thanh sticky |
| 10 | QuizResultsView | Vừa | 118 dòng nhưng đổi hẳn phong cách khối + thêm label cho ô lọc |

Tổng: 4 nhỏ, 4 vừa, 3 lớn.

**Đường cắt dự phòng:** nếu đến hết **29/11** chưa xong Hạng 1, các màn còn lại chỉ nhận xử lý mức Hạng 2 + sửa lỗi Cao. Ngoại lệ: **QuizAttemptView luôn phải responsive** trước khi đóng băng (#1).

### Design system tối thiểu cho Hạng 1 (GĐ3 thu gọn)

Chỉ làm những gì Hạng 1 cần:

- **Token:** `--font-size-*`, `--font-weight-*` (#6); shadow cho thanh sticky; dùng chung `--color-overlay` cho drawer; `--color-on-brand*` cho panel thương hiệu. Mọi token mới có giá trị dark.
- **Component:** `PageHeader`, `StatusChip` (hoặc mở rộng `StatusBadge`), `AppTabs`, `AppDrawer` (dựa trên logic focus của `AppModal`), `BaseSelect`, `BaseTextarea`.
- **`/styleguide`:** bản thu nhỏ, hoặc hoãn sau 03/12.
- Khi thay markup bằng component mới phải **giữ nguyên mọi binding**. Chỗ nào buộc phải đổi `<script>` → dừng lại, hỏi người dùng.

---

## 4. Ngoài phạm vi và rủi ro

- `window.confirm` ở QuizEditorView (`:64, 72`) và QuizAttemptView (`:150`) là logic → giữ nguyên, dù giao diện hộp thoại là của trình duyệt (xem R3, mục 5).
- **NL-01** (thông báo lỗi trong `services/api.js`): task riêng, làm cùng đợt Hạng 2 nếu kịp; không chặn demo.
- Ghi nhận trong audit về bảng nhãn `statusLabel` / `typeLabels` lặp ở nhiều `<script>` — không sửa.
- **Chuẩn bị demo** (không thuộc redesign): tài khoản GV/SV demo, tài liệu mẫu nhỏ để AI sinh quiz nhanh, kiểm tra backend + AI service chạy ổn trước buổi bảo vệ (xem R1, mục 5).
- Trang `/styleguide` và GĐ5 đầy đủ (axe, test giao diện tự động) có thể không kịp trước 03/12 → GĐ5 rút gọn thành kiểm tra tay toàn kịch bản demo ở light/dark + điện thoại.

---

## 5. Rủi ro demo ngoài phạm vi giao diện

> Chỉ ghi nhận, **không sửa** trong đợt redesign. Mỗi mục cần người dùng quyết định cách xử lý riêng.

| # | Rủi ro | Hiện trạng | Việc cần làm | Trạng thái |
|---|---|---|---|---|
| R1 | **Dữ liệu demo chưa chỉn chu** | Khoá học mẫu FLIP-101 có mô tả tiếng Anh: *"Demo course seeded for Sprint 1. Document processing is not implemented."* | Chuẩn bị bộ dữ liệu demo tiếng Việt chỉn chu (khoá học, tài liệu, học liệu, tài khoản GV/SV) **trước 03/12** | [ ] Chưa làm |
| R2 | **Số liệu Analytics mâu thuẫn — nghi lỗi ghi nhận sự kiện mở học liệu** | Học liệu "kiểm tra 15 phút": *Đã mở 0/1* nhưng *Đã hoàn thành 1/1 (100%)*; chỉ số "Lượt mở học liệu" = 0 dù đã có 4 lượt làm quiz | Xác minh nguyên nhân bằng **đọc code, không sửa** (sự kiện "mở" có được gửi khi vào QuizAttempt không, và backend tính chỉ số này thế nào). Nếu là lỗi logic → báo lại để quyết định, ngoài phạm vi redesign. Màn này (CourseAnalyticsView) là Hạng 2, không nằm trong kịch bản demo, nhưng hội đồng có thể hỏi | [ ] Chưa xác minh |
| R3 | **Hộp xác nhận `window.confirm` không theo design system** | QuizEditorView (`:64, 72` — xuất bản, lưu trữ) và QuizAttemptView (`:150` — rời trang khi đang làm bài) dùng hộp thoại mặc định của trình duyệt | **Chấp nhận giữ nguyên cho demo.** Chỉ khi còn dư thời gian sau 29/11 mới xem xét thay bằng `AppModal` — việc này đụng `<script>` nên **cần duyệt ngoại lệ** (ghi vào mục "Ngoại lệ đã duyệt" của `00-workflow.md`) trước khi làm | Giữ nguyên |
