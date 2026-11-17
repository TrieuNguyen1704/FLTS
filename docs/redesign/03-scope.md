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
| 5 | Duyệt & xuất bản | `/lecturer/courses/:courseId/learning-objects/:objectId` | QuizEditorView | LearningObjectVersionPanel, MathText, BaseButton "Phê duyệt và xuất bản" | Tiêu đề trang không nhất quán với các editor khác (`:108`) — theo `02-design-direction.md` §7 sẽ **bỏ eyebrow ở mọi màn**, thông tin như mã khoá học chuyển sang breadcrumb; không có media query; `.status-chip` (`:110`); VersionPanel CSS nén 883 ký tự + bảng `min-width: 680px` (`LearningObjectVersionPanel.vue:81`). Hộp xác nhận dùng `window.confirm` (`:64`) — **logic, giữ nguyên** |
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
| 1 | LoginView | Nhỏ | 127 dòng, style nằm ở `main.css`; chỉ token hoá panel thương hiệu + kiểm tra mobile. **Từ 3.3:** token hoá `.form-alert`/`.form-error` trong `main.css` (6.1 #13) |
| 2 | LecturerDashboardView | Nhỏ | 178 dòng, skeleton + summary-card |
| 3 | CourseManagementView (+ CourseCard) | Nhỏ | 140 dòng, 0 hard-code; thêm BaseTextarea cho modal tạo khoá học (6.1 #11). **Ghi chú:** kiểm tra CourseCard không còn đổ bóng khi hover (`02-design-direction.md` §2) — task 3.1 đã bỏ bóng `.course-card:hover` trong `main.css`, cần xác nhận trên trình duyệt và trong style riêng của `CourseCard.vue` |
| 4 | CourseDetailView (+ FileDropzone, ClassSectionManager/Picker, StatusBadge) | **Lớn** | 1482 dòng, nhiều tab, 7 modal, lỗi bàn phím ở thẻ tổng quan, lỗi tải phụ. **Từ 3.3:** nút đầu trang xuống dòng lệch ở 375px (6.1 #12); áp BaseTextarea/BaseSelect (6.1 #11) |
| 5 | LearningObjectsView | **Lớn** | 1000 dòng, form sinh AI nhiều trạng thái và tuỳ chọn phạm vi tài liệu. **Từ 3.3:** thay 4 select độ khó bằng BaseSelect (6.1 #11) |
| 6 | QuizEditorView (+ LearningObjectVersionPanel) | Vừa | View chỉ 181 dòng, nhưng VersionPanel CSS nén + bảng rộng, có MathText. **Từ 3.3:** thay textarea/select bằng BaseTextarea/BaseSelect (6.1 #11) |
| 7 | StudentDashboardView | Vừa | 213 dòng, 35 hard-code, modal nhập mã lớp, empty tự viết |
| 8 | StudentCourseView | Nhỏ | 165 dòng, chuẩn hoá nhãn trạng thái + lưới filter. **Từ 3.3:** 2 select lọc → BaseSelect `hide-label` (6.1 #11) |
| 9 | QuizAttemptView | **Lớn** | 512 dòng, dựng responsive từ đầu, nhiều trạng thái (đang làm / hết giờ / kết quả), thanh sticky |
| 10 | QuizResultsView | Vừa | 118 dòng nhưng đổi hẳn phong cách khối + thêm label cho ô lọc |

Tổng: 4 nhỏ, 4 vừa, 3 lớn.

**Đường cắt dự phòng:** nếu đến hết **29/11** chưa xong Hạng 1, các màn còn lại chỉ nhận xử lý mức Hạng 2 + sửa lỗi Cao. Ngoại lệ: **QuizAttemptView luôn phải responsive** trước khi đóng băng (#1).

### Design system tối thiểu cho Hạng 1 (GĐ3 thu gọn)

Chỉ làm những gì Hạng 1 cần:

- **Token:** `--font-size-*`, `--font-weight-*` (#6); dùng chung `--color-overlay` cho drawer; `--color-on-brand*` cho panel thương hiệu. Mọi token mới có giá trị dark. Thanh sticky (QuizAttempt, Flashcard test) tách nền bằng **viền dưới**, không dùng bóng (`02-design-direction.md` §2: bóng chỉ cho lớp nổi). Danh sách token đầy đủ: mục 6.
- **Component:** `PageHeader`, `StatusChip` (hoặc mở rộng `StatusBadge`), `AppTabs`, `AppDrawer` (dựa trên logic focus của `AppModal`), `BaseSelect`, `BaseTextarea`, `AppMenu` (menu "⋯" cho hành động nguy hiểm, tự quản lý trạng thái đóng/mở — mục 6.1 #6).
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
| R2 | **Số liệu Analytics mâu thuẫn — lỗi logic ghi nhận sự kiện** (chi tiết: mục 5.1) | Học liệu "kiểm tra 15 phút": *Đã mở 0/1* nhưng *Đã hoàn thành 1/1 (100%)*; "Lượt mở học liệu" = 0 dù có 4 lượt làm quiz. DB: **0** sự kiện `learning_object_opened` trên toàn hệ thống; 4 lượt làm nhưng chỉ 3 `quiz_completed`. Không phải do seed. **Cập nhật 2026-11-17:** sự kiện "mở" **đang được ghi đúng với code hiện tại** (DB có các dòng `learning_object_opened` mới hôm nay); số liệu lệch là do **dữ liệu cũ ngày 30/10** | (1) **Sửa 2 lỗi logic ở mục 5.1 (vẫn còn) trên một nhánh riêng tạo từ `main`, KHÔNG làm trên nhánh `redesign`.** (2) Làm lại dữ liệu demo sạch (gộp với R1) để xoá số liệu lệch cũ. Màn CourseAnalyticsView là Hạng 2, không có trong kịch bản demo, nhưng hội đồng có thể hỏi | [x] Đã xác minh (2026-11-17) — còn 2 lỗi logic chờ sửa trên nhánh riêng |
| R3 | **Hộp xác nhận `window.confirm` không theo design system** | QuizEditorView (`:64, 72` — xuất bản, lưu trữ) và QuizAttemptView (`:150` — rời trang khi đang làm bài) dùng hộp thoại mặc định của trình duyệt | **Chấp nhận giữ nguyên cho demo.** Chỉ khi còn dư thời gian sau 29/11 mới xem xét thay bằng `AppModal` — việc này đụng `<script>` nên **cần duyệt ngoại lệ** (ghi vào mục "Ngoại lệ đã duyệt" của `00-workflow.md`) trước khi làm | Giữ nguyên |

### 5.1 Chi tiết xác minh R2 (2026-11-17, chỉ đọc)

Cách xác minh: đọc code frontend + backend; đọc DB bằng lệnh `SELECT` trong container MySQL (không ghi).

**Dữ liệu thực tế**

| Bảng | Kết quả |
|---|---|
| `learning_objects` | id 1 "kiểm tra 15 phút", quiz, `published`, lớp (section) 1 |
| `quiz_attempts` | 4 lượt của SV id 2, đều `completed`, ngày 30/10/2026. Lượt 1 bắt đầu và nộp cùng giây (13:53:46); lượt 3 kéo dài 22:21 → 23:33 (quá 15 phút → tự nộp khi hết giờ) |
| `learning_events` | Toàn hệ thống chỉ có **3** dòng, đều `quiz_completed` (ứng với lượt 1, 2, 4). **0** dòng `learning_object_opened` |

**Sự kiện "mở học liệu" được ghi ở đâu**

- Frontend tự gửi khi tải trang: `frontend/src/views/QuizAttemptView.vue:45` (Flashcard `StudentFlashcardView.vue:46`, Mindmap/Slide `StudentMindmapView.vue:10`, `StudentSlideView.vue:10`) → `learningObjectService.trackEvent` → `POST /courses/{course}/learning-objects/{lo}/events`. Lỗi bị nuốt bằng `.catch(() => {})`.
- Backend: `backend/app/Http/Controllers/LearningEventController.php@store` → `App\Services\LearningEventRecorder::record`.
- Ngược lại, **"hoàn thành" do server tự ghi** khi nộp bài: `backend/app/Http/Controllers/QuizAttemptController.php:97`.
- Analytics (`LearningAnalyticsController.php:57, 200, 319`) đếm "mở" và "hoàn thành" cùng một cách (cùng bảng, cùng bộ lọc lớp/ngày) → phần đếm không gây lệch.

**Kết luận**

| | |
|---|---|
| Do seed? | **Không.** `backend/database/seeders/DatabaseSeeder.php` không tạo quiz, lượt làm hay sự kiện. Dữ liệu sinh từ thao tác thật ngày 30/10. |
| Lỗi logic 1 — đã xác nhận | "Mở" phụ thuộc hoàn toàn vào request phía trình duyệt (lỗi bị nuốt), còn "hoàn thành" do server ghi → hai số có thể mâu thuẫn. Analytics không coi "đã hoàn thành" là "đã mở". |
| Lỗi logic 2 — đã xác nhận | Lượt làm hết giờ được tự nộp ở `QuizAttemptController.php:25, 59, 119` nhưng **không ghi `quiz_completed`** → 4 lượt nhưng 3 sự kiện; số "hoàn thành" và "lượt làm" cũng có thể lệch nhau. |
| Sự kiện "mở" với code hiện tại | **Ghi đúng.** Đọc lại DB ngày 2026-11-17: có 4 dòng `learning_object_opened` mới (13:04, 13:23 ×2, 14:57) sinh khi SV mở quiz, cùng lượt làm 5 có `quiz_completed`. → Số liệu lệch trên Analytics là do **dữ liệu cũ ngày 30/10** (lúc đó request "mở" không được ghi, nguyên nhân không còn tái hiện được). Không cần kiểm tra Network nữa. |
| Còn lại | **2 lỗi logic ở trên vẫn còn** và có thể tạo lại số liệu lệch trong tương lai (vd. một lượt hết giờ tự nộp). |

**Đề xuất sửa — chưa sửa; làm trên nhánh riêng tạo từ `main`, KHÔNG làm trên `redesign`:**
1. Backend tự ghi `learning_object_opened` (chống trùng) khi SV bắt đầu lượt làm; hoặc trong analytics coi tập "đã mở" gồm cả những SV đã hoàn thành.
2. Ghi `quiz_completed` ở cả 3 đường tự nộp khi hết giờ (`QuizAttemptController.php:25, 59, 119`).
3. Frontend không nuốt lỗi im lặng khi gửi sự kiện (ít nhất ghi log).
4. Làm lại dữ liệu demo sạch (gộp với R1).

---

## 6. Đối chiếu khả thi với `02-design-direction.md`

> Kiểm tra ngày 2026-11-17, chỉ đọc. Là đầu vào cho Giai đoạn 3. `02-design-direction.md` vẫn là luật cao nhất; mục này chỉ ghi cách áp dụng vào code hiện có.

### 6.1 Điểm mâu thuẫn / khó làm

Không có mâu thuẫn với `PRODUCT.md`.

| # | Điểm trong 02 | Vấn đề với code / tài liệu hiện có | Quyết định |
|---|---|---|---|
| 1 | §7 bỏ eyebrow (nhãn nhỏ viết hoa trên tiêu đề) | `03-scope.md` từng ghi QuizEditor "thiếu eyebrow" là lỗi | **Đã sửa** mục 1 bước 5: bỏ eyebrow ở mọi màn; mã khoá học (vd. `LearningObjectsView.vue:443`) chuyển sang breadcrumb |
| 2 | §2 bóng chỉ cho lớp nổi | `03-scope.md` từng dự kiến token bóng cho thanh sticky | **Đã sửa** mục 3: thanh sticky dùng viền dưới |
| 3 | §8 badge "Bản nháp AI" | Chuỗi nhãn trạng thái sinh trong `<script>` (`LearningObjectsView.vue:235`, `QuizEditorView.vue:94`, `CourseDetailView.vue:697`…) → đổi chữ là đổi logic | Giữ chuỗi "Bản nháp"; thêm tag/icon "AI" **trong template** cạnh badge. Muốn đổi chữ trong script → cần duyệt ngoại lệ |
| 4 | §4 định dạng số kiểu Việt Nam (`6,25 điểm`, `30/10/2026`) | Điểm đang in thô, vd. `QuizAttemptView.vue:189` `{{ history.latest_score }}` → "6.25"; định dạng cần thêm hàm | **Đã duyệt ngoại lệ NL-02** (xem `00-workflow.md`). Dùng lại `formatDate` trong `frontend/src/utils/formatters.js` (đã dùng `Intl.DateTimeFormat('vi-VN')`); thêm hàm định dạng số cùng file. Chỉ cho màn Hạng 1 |
| 5 | §8 số "0 vì chưa có dữ liệu" hiển thị khác số 0 thật | API analytics trả `0`, không trả `null` → template không phân biệt được; CourseAnalytics là Hạng 2 | **Hoãn** sau 03/12 |
| 6 | §7 hành động nguy hiểm vào menu "⋯" | Cần component menu mới | Làm được nếu trạng thái đóng/mở nằm **trong component** (không thêm state vào view). Thêm `AppMenu` vào danh sách component GĐ3 |
| 7 | §4 hai độ đậm 400 / 600 | Code đang dùng 500, 600, 650, 700, 750, 800; font đã nạp 400/500/600/700 (`main.js:2-5`) | Làm được: gom về token; 650/750/800 không có file font → bỏ |
| 8 | §7 bỏ eyebrow trên tiêu đề trang | Eyebrow nằm trong `.page-heading` ở nhiều view; một số mang thông tin chưa có ở H1/breadcrumb | Từ 3.2 eyebrow trong `.page-heading` bị ẩn chung bằng CSS. 8 màn giữ tạm bằng class `eyebrow--keep`: LearningObjects (mã khoá học · BIÊN SOẠN HỌC LIỆU; mã không có ở nơi khác), StudentFlashcard (loại · số thẻ), QuizAttempt, StudentMindmap, MindmapEditor, FlashcardEditor, SlideEditor, StudentSlide (loại học liệu; H1 và breadcrumb chỉ hiện tên). GĐ4: khi redesign màn nào thì gỡ `eyebrow--keep`, đưa thông tin vào H1, mô tả, breadcrumb hoặc chip |
| 9 | §6 GV dùng được ở màn hẹp; §11 không vỡ bố cục | Phát hiện khi review 3.2 (2026-11-17): `/lecturer/courses/:courseId/learning-objects` ở 375px rộng 384px (tràn 9px). Form "Tạo Quiz mới" (`.generation-form`, các `.field`/input trong `LearningObjectsView.vue`) bị cắt mép phải. Lỗi có từ trước, không do 3.2: diff của view này chỉ có 1 dòng `eyebrow--keep`, padding ngang `.page-content` ở ≤640px vẫn là 16px | **GĐ4, cùng task LearningObjects.** Sửa CSS (vd. `min-width: 0` cho item của grid `.generation-form`), kiểm tra lại ở 375px |
| 10 | §7 điều hướng rõ (người dùng biết mình đang ở đâu) | Phát hiện khi review 3.2 (2026-11-17): ở trang lồng, sidebar không tô mục cha. GV ở `/lecturer/courses/:id`, `/learning-objects`, `/learning-objects/:objectId`, `/quizzes/:objectId/results` không thấy "Khóa học & Học liệu" được tô; SV ở `/student/courses/:courseId…` cũng không thấy "Khóa học của tôi" được tô. **Nguyên nhân là logic router:** các route khai báo phẳng (`router/index.js:37-41`), không lồng dưới `course-management`, nên `router-link-active` của `AppSidebar` không khớp. **Không sửa được chỉ bằng CSS.** Muốn sửa thì phải lồng route, hoặc thêm `:class` theo `route.path` trong `AppSidebar.vue` (thêm logic `<script>`) | **✅ Đã xử lý 2026-11-17 bằng NL-03** (`00-workflow.md`): chỉ sửa `AppSidebar.vue`, so tiền tố `route.path`; mục SV "Khóa học của tôi" có thêm tiền tố phụ `/student/courses`. *Đánh giá ban đầu:* **Cần duyệt ngoại lệ (NL) nếu muốn sửa.** Ảnh hưởng tới demo: **Trung bình**. Các bước 3–5, 8b và bước 6–7 của SV đều diễn ra ở trang lồng, nên sidebar không có mục nào được chọn suốt phần lớn kịch bản. Hội đồng có thể thấy điều hướng thiếu nhất quán (ở dashboard có tô, vào khoá học thì mất). Breadcrumb ("Khóa học › tên khoá học › …") đã giảm nhẹ vấn đề vì vẫn cho biết vị trí, nên không chặn demo. Đề xuất: nếu duyệt thì làm một NL nhỏ (chỉ `AppSidebar.vue`, so tiền tố `route.path` với `/lecturer/courses` và `/student/courses`), một commit riêng ở GĐ4 hoặc M4 |
| 11 | §3, §11 ô nhập thống nhất, có nhãn | Task 3.3 (2026-11-17) tạo `BaseSelect`, `BaseTextarea` nhưng chưa thay vào view (đúng phạm vi task). Các chỗ Hạng 1 còn tự dựng `<label class="field"><select\|textarea>`: `CourseManagementView.vue:132` (textarea mô tả), `CourseDetailView.vue:939` (textarea), `LearningObjectsView.vue:460-481` (4 select độ khó, có `field__hint`), `QuizEditorView.vue:119-133` (3 textarea, 1 select `v-model.number`), `components/LearningObjectVersionPanel.vue:61` (select), `StudentCourseView.vue:99-103` (2 select lọc chỉ có `aria-label` → dùng `hide-label`) | **GĐ4, trong task của từng màn.** Thay 1:1, giữ nguyên `v-model` (kể cả modifier), `:disabled`, `maxlength`, `placeholder`, `@change`. Reviewer 3.3 đã xác nhận bằng đọc code là thay 1:1 được cho `QuizEditorView.vue:132` và `CourseManagementView.vue:132`. Khi dùng `hide-label`, kiểm tra không thừa khoảng trống phía trên ô |
| 12 | §6 GV dùng được ở màn hẹp; §7 bố cục | Phát hiện khi review 3.3 (2026-11-17): `/lecturer/courses/1` ở 375px, các nút đầu trang ("Chỉnh sửa", "Phân tích học tập", "Thư viện học liệu") xuống dòng lệch hàng | **GĐ4, cùng task CourseDetail.** Xếp lại khi áp `PageHeader` (slot `actions`); kiểm tra lại ở 375px |
| 13 | §5 chỉ dùng token | Phát hiện khi review 3.3 (2026-11-17): `.form-alert`, `.form-error` trong `main.css` vẫn dùng `margin: 6px 0 0` và `font-size: 0.8125rem`. Task 3.3 tách `.field__error` ra, không đụng hai class này. Dùng ở LoginView, LearningObjects, QuizEditor, QuizAttempt, QuizResults, StudentFlashcard, các editor, PasswordRecovery, LearningObjectVersionPanel | **GĐ4, cùng task LoginView** (màn Hạng 1 đầu tiên dùng). Token hoá trong `main.css` (`--space-*`, `--font-size-sm`); vì là style dùng chung nên kiểm tra lại ở Login và LearningObjects |
| 14 | §8 một bộ badge thống nhất | Phát hiện khi lên plan 3.4 (2026-11-17): `LearningObjectsView.vue:628` lấy class chip theo `object.status` nhưng chữ theo `generationLabel` → "Tạo học liệu thất bại" / "Đang chờ xử lý" / "Đang tạo …" hiện style **draft** (vàng, viền đứt) | **GĐ4, cùng task LearningObjects.** Chọn tone theo `object.generation?.status` ngay trong template (failed → danger, queued/generating → info), không đổi script; có thể dùng `StatusChip` |
| 15 | §8 badge "Bản nháp AI" | Task 3.4 tạo `StatusChip` có prop `ai` (tag "AI" cạnh nhãn) nhưng chưa áp vào view. Chưa rõ điều kiện "học liệu do AI tạo" (vd. có `object.generation`) | **GĐ4**, các màn LearningObjects (`:628`), CourseDetail (`:696`), QuizEditor (`:110`): thay chip viết tay bằng `<StatusChip>`, giữ nguyên chuỗi nhãn từ script; chốt điều kiện hiện "AI" khi lên plan màn đầu tiên |
| 16 | §5 chỉ dùng token | `CourseDetailView.vue:1400` có `.status-chip--inactive` cục bộ trùng `main.css` | **GĐ4, cùng task CourseDetail.** Gỡ luật cục bộ |
| 17 | §3 màu chỉ dùng khi có ý nghĩa; §8 thống kê kiểu Stripe | Phát hiện ở task 3.5 (2026-11-17): ô icon nền accent trong khối số liệu `LecturerDashboardView.vue` (`.summary-card__icon-box`, scoped) không mang nghĩa, cạnh tranh với con số 36px | **GĐ4, cùng task LecturerDashboard.** Bỏ hoặc làm nhạt (icon `--color-text-3`, không nền) |
| 18 | §2 không bóng | `.overview-box` (`CourseDetailView.vue:1120`) dùng `--shadow-sm` | **GĐ4, cùng task CourseDetail.** Đổi sang class `.panel` (có từ 3.5) |
| 19 | §11 bàn phím | Ô số liệu tab Tổng quan (`CourseDetailView.vue:503-517`) bấm bằng `@click` trên `<article>`, không focus được, không có hover | **GĐ4, cùng task CourseDetail.** Đổi sang `<button>` giữ nguyên `@click`, thêm hover/`:focus-visible` |
| 20 | §4 định dạng số, cột số thẳng hàng | Hàm NL-02 và class `.data-table .num` đã có (3.5) nhưng chưa áp | **GĐ4, từng màn Hạng 1:** áp `formatScore`/`formatPercent`/`formatDateOnly` (vd. `QuizAttemptView.vue:189`), thêm `.num` cho cột số (vd. Dung lượng ở bảng Tài liệu) |
| 21 | §2 khung chung | `CourseAnalyticsView` (Hạng 2) có `.metric-grid`/`.table-wrap`/`.activity-list` riêng, chưa bo góc, `th` viết hoa `.72rem` | **Hạng 2.** Đổi sang `.stat-group`/`.table-frame`/`.list-frame`; tên wrapper bảng khác (`result-table-wrap`, `progress-table-wrap`, `version-table-wrap`) đổi sang `.table-frame` khi làm màn tương ứng |

### 6.2 Token — so với `frontend/src/assets/main.css:7-147`

**Giữ nguyên:** toàn bộ tên `--color-*`; `--space-1..7` (4/8/12/16/24/32/48 — đúng lưới 4px); `--radius-sm/md/lg/pill` (6/10/14/999px — **trùng khớp** §5); `--font-sans`, `--font-mono`; `--sidebar-width`, `--topbar-height`, `--ease`; `--shadow-md`, `--shadow-overlay` (cho dropdown/popover/modal/toast).

**Thêm mới** (token màu phải có giá trị dark):

| Token | Giá trị | Ghi chú |
|---|---|---|
| `--font-size-xs/sm/base/lg/xl/2xl/3xl` | `0.75rem / 0.875rem / 1rem / 1.125rem / 1.375rem / 1.75rem / 2.25rem` | = 12/14/16/18/22/28/36px của §4, viết bằng rem để phóng theo cài đặt trình duyệt |
| `--font-weight-regular`, `--font-weight-semibold` | `400`, `600` | Có thể thêm `--font-weight-bold: 700` cho chỗ hạn chế |
| `--color-on-brand`, `--color-on-brand-muted` | thay `#ffffff`, `#c7d0dd`, `#aeb8c7` ở `main.css:511, 515, 1772-1798` | Panel thương hiệu trang đăng nhập |
| `--duration-fast`, `--duration-base` | `150ms`, `200ms` | §9 |
| `--touch-target` (tuỳ chọn) | `44px` | §6, vùng bấm của SV |
| Breakpoint (chỉ ghi trong tài liệu, CSS var không dùng được trong `@media`) | `640px / 900px / 1200px` | Thay 11 mốc hiện có |
| `AppMenu` (component, không phải token) | — | Mục 6.1 #6 |

**Đổi giá trị / cách dùng:**

| Token / chỗ | Hiện tại | Đề xuất | Lý do |
|---|---|---|---|
| `--color-input-border` | light `#b3bac5`, dark `#4a5361` | light `#848d9a` (≥ 3,0 trên surface/surface-2/bg), dark `#6b7685` (3,79 / 3,47) | Viền ô nhập là thành phần điều khiển → cần ≥ 3:1 |
| `--color-text-3` (light) | `#6b7280` | `#636a77` (5,44 trên surface; 4,90 trên surface-2) | Đang 4,35 trên surface-2 |
| `--focus-ring` (dùng ở `.button:focus-visible` `main.css:297` và ô nhập `:1024`) | bóng accent 28% alpha | Viền đặc 2px `--color-accent` (giống `:focus-visible` toàn cục `main.css:187`) | 28% alpha chỉ đạt 1,50 (light) / 2,07 (dark); tăng lên 60% vẫn chỉ 2,56 ở light |
| **`--color-border`, `--color-border-strong` — viền khung** | light 1,25 / 1,57; dark 1,31 / 1,72 trên surface | **Cần tăng độ đậm ở Giai đoạn 3** — chọn giá trị khi làm token, kiểm tra trên máy chiếu | WCAG không bắt buộc với viền trang trí, nhưng demo trên máy chiếu và **phương án C dựa vào viền** để tách khung |
| `body` font-size | `0.9375rem` (15px, `main.css:164`) | `--font-size-base` (SV) / `--font-size-sm` (bảng GV) | Không nằm trong thang §4 |
| `.card` | có `--shadow-sm` | bỏ bóng, chỉ viền | §2 |
| Khối `@media (prefers-color-scheme: dark)` (`main.css:129-147`) | thiếu token trạng thái, overlay, shadow, `accent-hover`… | Bổ sung đủ khi thêm token | Ít ảnh hưởng: `theme.js` luôn đặt `data-theme`; chỉ phòng trường hợp không có JS |

### 6.3 Độ tương phản (công thức WCAG 2.1, giá trị token hiện tại)

**Chưa đạt:**

| Chế độ | Cặp màu | Tỉ lệ | Mục tiêu | Xử lý |
|---|---|---:|---:|---|
| Light | `--color-text-3` trên `--color-surface-2` | 4,35 | 4,5 | Đổi `--color-text-3` (6.2) |
| Light | teal `#0f766e` trên mint `#5eead4` | 3,70 | 4,5 | Không đặt chữ teal trên nền mint; mint chỉ làm nền khi chữ là `--color-text` (11,92) |
| Light + dark | chữ trắng trên mint | 1,48 | 4,5 | Lỗi `MindmapViewer.vue:353-354` (audit #5) → dùng `--color-on-accent` |
| Dark | `--color-text` trên mint | 1,23 | 4,5 | Ở dark, chữ trên nền mint/accent phải dùng `--color-on-accent` (9,78) |
| Light / dark | `--color-input-border` trên surface | 1,95 / 2,25 | 3 | Đổi giá trị (6.2) |
| Light / dark | `--focus-ring` trên surface | 1,50 / 2,07 | 3 | Đổi sang viền đặc (6.2) |
| Light / dark | `--color-border` / `--color-border-strong` trên surface | 1,25–1,72 | (không bắt buộc) | **Tăng độ đậm ở GĐ3** (6.2) |

**Đã đạt** (chọn lọc):

| Cặp | Light | Dark |
|---|---:|---:|
| `--color-text` trên `--color-bg` / `--color-surface` | 16,45 / 17,63 | 15,56 / 14,47 |
| `--color-text-2` trên surface / bg / surface-2 | 7,56 / 7,05 / 6,80 | 8,16 / 8,77 / 7,46 |
| `--color-text-3` trên surface / bg | 4,83 / 4,51 (sát ngưỡng) | 5,68 / 6,11 |
| Chữ `--color-on-accent` trên nút chính (`--color-accent`) | **5,47** (trắng trên teal) | **9,78** (`#042f2e` trên mint) |
| `--color-on-accent` trên `--color-accent-hover` | 7,58 | 11,48 |
| `--color-accent` (liên kết) trên surface / bg | 5,47 / 5,11 | 11,80 / 12,69 |
| `--color-accent` trên `--color-accent-soft` / `-subtle` (mục đang chọn) | 4,86 / 5,25 | 9,71 / 11,02 |
| `--color-text` trên `--color-accent-soft` / mint (light) | 15,65 / 11,92 | 11,91 / — |
| success / warning / danger trên nền `-bg` của chúng | 5,48 / 5,79 / 5,75 | 8,31 / 8,27 / 7,21 |
| success / warning / danger trên surface | 6,15 / 6,33 / 6,57 | 9,38 / 9,46 / 7,70 |
| `--color-cat-flashcard` trên `-bg` | 7,07 | 8,02 |

Script tính lại: công thức độ sáng tương đối WCAG 2.1, `(L1 + 0,05) / (L2 + 0,05)`, áp cho giá trị hex trong `:root` / `:root[data-theme='dark']`. Bóng/viền có alpha được trộn với `--color-surface` trước khi tính.
