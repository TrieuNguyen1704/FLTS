# Redesign FLTS — Bối cảnh & quy trình làm việc

> File này ghi lại các quyết định đã chốt cho đợt redesign. Mọi phiên Claude Code làm việc về redesign phải đọc file này trước.

## Mục tiêu

Redesign giao diện và tối ưu UX/UI cho toàn bộ frontend của FLTS. Các chức năng đã gần hoàn thiện.
**Chỉ thay đổi phần giao diện. Không thay đổi logic, API, state management hay luồng dữ liệu đang chạy.**

## Công cụ & môi trường

- Ubuntu (WSL) + VS Code + Claude Code CLI, chạy trong Herdr
- Gói Claude Pro → tiết kiệm hạn mức: Opus để suy nghĩ, Sonnet để code
- Tài liệu dự án có sẵn: `docs/analysis/PROJECT_ANALYSIS.md` và `docs/analysis/knowledge-base/01..13`

## Vai trò

| Ai | Model | Việc |
|---|---|---|
| Người dùng (chủ dự án) | — | Quyết định hướng thiết kế, duyệt plan, xem kết quả trên trình duyệt, commit |
| Tab 1 — phiên chính (trưởng nhóm) | Opus | Trao đổi với người dùng, lên plan, giao việc cho subagent, tổng hợp kết quả |
| Subagent `ui-builder` | Sonnet | Sửa code giao diện theo plan đã được duyệt |
| Subagent `ui-reviewer` | Sonnet | Kiểm tra code vừa sửa có đúng luật và design system không |
| Tab 2 — terminal | — | Chạy dev server để xem kết quả |

## Nguyên tắc bắt buộc

1. **Plan trước, code sau.** Mọi thay đổi đều phải có plan và được người dùng duyệt trước khi sửa.
2. **Chỉ đổi giao diện.** Không sửa logic, API, xử lý dữ liệu. Nếu thấy cần sửa logic → dừng lại và hỏi.
3. **Mỗi lần một việc.** Một màn hình hoặc một nhóm component cho mỗi lần giao việc.
4. **Commit nhỏ.** Xong mỗi màn hình hoặc component thì commit riêng.
5. **Không sửa file song song.** Không để hai agent cùng sửa một file.
6. **`docs/redesign/02-design-direction.md` là luật cao nhất về thẩm mỹ** (khi đã có). Mọi gợi ý từ skill hay plugin phải tuân theo file này.

## Vòng lặp cho mỗi việc

```
Người dùng giao việc
  ↓
Phiên chính lên plan          ⏸ người dùng duyệt
  ↓
ui-builder sửa → ui-reviewer kiểm tra (sai thì sửa lại)
  ↓
Người dùng xem trên trình duyệt  ⏸ ổn chưa?
  ↓
Commit → việc tiếp theo
```

## Quy trình 5 giai đoạn

| # | Giai đoạn | Kết quả | Ghi chú |
|---|---|---|---|
| 1 | Audit — tìm chỗ chưa ổn (chỉ đọc, không sửa) | `docs/redesign/01-audit.md` | Hard-code màu/kích thước, component trùng, thiếu trạng thái loading/error/empty, chỗ không nhất quán |
| 2 | Chốt hướng thiết kế | `docs/redesign/02-design-direction.md` | Người dùng quyết định: phong cách, tham chiếu, màu, font, dark mode |
| 3 | Xây design system — làm **tuần tự** | Tokens, component nền, trang `/styleguide` | Thứ tự: tokens → Button/Input/Select → Card/Modal/Table/Toast → Header/Sidebar/Layout → `/styleguide`. **Thu gọn:** chỉ làm phần Hạng 1 cần (xem `03-scope.md` mục 3). Danh sách task: mục *Giai đoạn 3 — danh sách task* |
| 4 | Redesign từng màn hình | Mỗi màn một commit | **Theo hạng và thứ tự trong `docs/redesign/03-scope.md`** (Hạng 1 = kịch bản demo) |
| 5 | Nghiệm thu & merge | Merge `redesign` → `main` | Responsive, bàn phím, so sánh trước/sau, rà hard-code còn sót. Rút gọn nếu thiếu thời gian (xem `03-scope.md` mục 4) |

## Giai đoạn 3 — danh sách task

Nguồn: `03-scope.md` mục 3 ("Design system tối thiểu cho Hạng 1") và mục 6. Đường dẫn tính từ `frontend/src/`. Mỗi task theo vòng lặp plan → duyệt → `ui-builder` → `ui-reviewer`.

| # | Task | Phạm vi file | Component / token liên quan | Phụ thuộc | Ước lượng | Trạng thái |
|---|---|---|---|---|---|---|
| 3.1 | Design tokens | `assets/main.css` (khối token, `body`, bóng thẻ, panel thương hiệu) | `--font-size-*`, `--font-weight-*`, `--duration-*`, `--touch-target`, `--color-on-brand*`, viền, focus ring | — | Vừa | [x] Xong 2026-11-17 (`0282168`) |
| 3.2 | Khung trang + PageHeader | `layouts/AppShell.vue`, `components/AppSidebar.vue`, `AppTopbar.vue`, `AppBreadcrumb.vue`; **mới** `components/PageHeader.vue` (slot tiêu đề, mô tả 1 dòng, slot `actions` góc phải); phần sidebar/topbar/breadcrumb, `h1/h2/h3`, `.eyebrow`, `.page-heading` trong `main.css` | Mục đang chọn: nền mint + chữ `--color-text`; icon Phosphor regular 16/20px (§9); breadcrumb chứa mã khoá học thay eyebrow (`03-scope` 6.1 #1); nút theme/đăng xuất có `aria-label`; giữ nguyên logic drawer sidebar trên mobile. Tiêu đề: `--font-size-2xl` (H1), `-xl`, `-lg`; bỏ eyebrow (§7). PageHeader chỉ tạo component + style — **áp vào từng view ở GĐ4** | 3.1 | Vừa | [x] Xong 2026-11-17 (eyebrow ẩn chung, 8 màn giữ bằng `eyebrow--keep` — `03-scope` 6.1 #8; lỗi phát hiện thêm: #9, #10 → NL-03) |
| 3.3 | Nút & ô nhập | `BaseButton.vue`, `BaseInput.vue` (chỉ markup/class); **mới** `BaseSelect.vue`, `BaseTextarea.vue`; `.button*`, `.field*`, input/select/textarea trong `main.css` | 1 nút chính teal mỗi màn (§3); biến thể viền/trơn; `--radius-sm`; `--touch-target` cho màn SV; `--color-input-border`, focus ring; BaseTextarea cho modal tạo khoá học (`views/CourseManagementView.vue:132`) | 3.1 | Vừa | [x] Xong 2026-11-17 (biến thể ghost, button--small, NL-04) |
| 3.4 | Nhãn trạng thái | **Mới** `components/StatusChip.vue` (nhận `tone` + `label`); `.status-chip`, `.status-badge` trong `main.css`; `StatusBadge.vue` chỉ đổi sang style dùng chung | Một bộ badge thống nhất (§8); tag "AI" cạnh "Bản nháp" làm trong template (`03-scope` 6.1 #3); `--radius-pill`, màu status | 3.1 | Nhỏ | [x] Xong 2026-11-17 (tone thống nhất, draft viền đứt + chấm rỗng, tag AI; áp vào view ở GĐ4 — `03-scope` 6.1 #14–#16) |
| 3.5 | Khung chứa, số liệu, bảng + định dạng số/ngày (NL-02) | `main.css` (`.summary-card`, `.course-card`, wrapper bảng, danh sách); `components/AppState.vue` (style); `components/CourseCard.vue` (markup/style); `utils/formatters.js` (thêm hàm; dùng lại `formatDate`) | Phương án C (§2): khung bo góc `--radius-md`, viền, không bóng; nhóm số liệu chung một khung chia ô; class bảng/danh sách dùng chung (thay 7 tên wrapper, audit 3.3); `tabular-nums`; CourseCard không bóng khi hover. Định dạng `6,25 điểm`, `68%`, `30/10/2026` — hàm làm ở đây, áp vào view Hạng 1 ở GĐ4 | 3.1 | Vừa | [x] Xong 2026-11-17 (CSS chung, không tạo component: `.summary-*`=`.stat-group/.stat`, `.document-table*`=`.table-frame/.data-table`, mới `.panel`, `.list-frame`, `.num`; AppState viền liền + reduced-motion; hàm NL-02 chưa áp view — `03-scope` 6.1 #17–#21) |
| 3.6 | Lớp nổi: Modal, Toast, Drawer, Menu | `AppModal.vue`, `AppToast.vue` (style/markup); **mới** `AppDrawer.vue` (dựa trên focus trap + Esc của `AppModal.vue:36-73`), `AppMenu.vue` (menu "⋯", tự quản lý đóng/mở); phần modal/toast/overlay trong `main.css` | `--shadow-overlay`, `--shadow-md`, `--color-overlay`, `--radius-lg` (modal); xem lại viền trái 3px của `.toast` (Impeccable side-tab); hành động nguy hiểm vào AppMenu (`03-scope` 6.1 #6) | 3.1, 3.3 | Vừa | [ ] |
| 3.7 | Tabs | **Mới** `components/AppTabs.vue` (`role="tablist"`, `aria-selected`, phím mũi tên); style tab trong `main.css` | Thay 5 kiểu tab (audit 3.3). Áp vào CourseDetail/LearningObjects ở GĐ4 | 3.1 | Nhỏ | [ ] |
| 3.8 | Trung tâm tác vụ | `components/BackgroundTaskCenter.vue` (526 dòng): chuyển drawer tự viết sang `AppDrawer`, token hoá 59 giá trị cứng, 12 cỡ chữ px | Audit #4 (drawer không Esc/bẫy focus), overlay/shadow hỏng ở dark; nằm trên Topbar, xuất hiện ở bước 3–4 của demo | 3.2, 3.6 | Vừa | [ ] |
| 3.9 | Nghiệm thu GĐ3 | Không sửa file — chỉ `ui-reviewer` kiểm tra | Chụp đủ `/lecturer/dashboard`, `/lecturer/courses/1`, `/student/courses/1/quizzes/1` ở **1440 và 375, light và dark** (12 ảnh); đối chiếu `02-design-direction.md`; lỗi tìm thấy → sửa trong task tương ứng hoặc ghi sang GĐ4 | 3.2–3.8 | Nhỏ | [ ] |

`/styleguide` (trang trưng bày token + component, cần thêm route trong `router/`): **hoãn sau 03/12** — người dùng duyệt 2026-11-17.

- **Thứ tự làm:** 3.2 → 3.3 → 3.4 → 3.5 → 3.6 → 3.7 → 3.8 → 3.9. Khung + PageHeader (3.2) trước vì có ở mọi bước demo; 3.3 trước 3.6 vì modal/drawer dùng nút; 3.8 sau 3.6 vì cần `AppDrawer`; 3.9 cuối.
- **Tuần tự, mỗi task một commit.** Style khung, nút, ô nhập, modal nằm chủ yếu trong `main.css` (`AppSidebar`, `AppTopbar`, `AppShell`, `BaseButton`, `AppModal` không có `<style>` riêng) → không làm song song.
- **Luật 1:** không đổi props/emits của component có sẵn → cần thêm khả năng thì **tạo component mới** (`StatusChip`, `BaseSelect`, `BaseTextarea`…). Component mới được có `<script>` cho hành vi giao diện (focus trap, phím mũi tên, đóng/mở); không gọi API/store — `ui-reviewer` kiểm điểm này.
- **Kiểm tra trực quan mặc định** cho task 3.2–3.8: **chỉ các trang bị task đó ảnh hưởng**, ở **2 tổ hợp: 1440px light và 375px dark**. Phiên chính ghi rõ danh sách trang trong prompt giao `ui-reviewer` (vd. 3.3 → `/login` và modal tạo khoá học — chỉ mở xem, không bấm tạo). Kiểm tra đủ 4 tổ hợp để dành cho 3.9.
- **Đường cắt GĐ3 (23/11):** nếu chưa xong, 3.7 dời vào task GĐ4 của CourseDetail; 3.8 dời vào GĐ4 cùng màn LearningObjects; 3.9 vẫn làm (rút gọn) trước khi sang GĐ4.
- **Màn Hạng 1 cần task nào:** Login → 3.3 · LecturerDashboard → 3.2, 3.5 · CourseManagement → 3.3 (BaseTextarea), 3.5, 3.6 · CourseDetail → 3.4, 3.5, 3.6, 3.7 · LearningObjects → 3.3 (BaseSelect), 3.4, 3.7, 3.8 · QuizEditor → 3.4, 3.6 (AppMenu) · StudentDashboard / StudentCourse → 3.5, 3.6 · QuizAttempt / QuizResults → 3.5.

## Mốc thời gian (hạn chót)

Hạn cứng: **đóng băng giao diện 03/12/2026**, **nộp toàn bộ tài liệu 05/12/2026**. Phạm vi: `docs/redesign/03-scope.md`.

| Mốc | Ngày | Việc |
|---|---|---|
| M0 | 17–18/11 | Chốt phạm vi → `03-scope.md` |
| M1 | đến 19/11 | GĐ2: chốt `02-design-direction.md` |
| M2 | 20–23/11 | GĐ3 thu gọn: token + component nền cho Hạng 1 + khung trang |
| M3 | 24–30/11 | GĐ4 Hạng 1 theo thứ tự trong `03-scope.md` (**đường cắt 29/11**) |
| M4 | 01–02/12 | Hạng 2 + sửa lỗi mức Cao; NL-01 nếu kịp; chạy thử toàn kịch bản demo ở light/dark + điện thoại |
| **M5** | **03/12** | **Đóng băng giao diện**, merge `redesign` → `main` (GĐ5 rút gọn) |
| M6 | 03–05/12 | Chụp màn hình cho tài liệu, **nộp toàn bộ tài liệu 05/12** |

Sau 03/12 chỉ sửa lỗi chặn demo, không thêm thay đổi giao diện.

## Git

- Nhánh làm việc: `redesign` (tạo từ nhánh đã commit tài liệu phân tích)
- Nếu sau này làm song song nhiều màn: mỗi tab dùng một `git worktree` riêng

## Dự phòng — CHƯA ÁP DỤNG: dùng agent khác khi Claude gần hết hạn mức (Codex, Antigravity CLI)

> Chỉ áp dụng khi người dùng yêu cầu. Hiện tại chỉ dùng Claude Code.

- **Luật chung đặt trong `AGENTS.md`** (Codex và Antigravity CLI đều đọc file này). `CLAUDE.md` chỉ gồm dòng `@AGENTS.md` cộng phần riêng cho Claude.
- **Claude Opus vẫn là người lên plan.** Plan được ghi ra file `docs/redesign/tasks/NN-ten-viec.md` để agent nào cũng đọc được.
- **Agent dự phòng chỉ làm theo file task**, không tự đổi hướng thiết kế.
- **Chỉ đổi agent ở ranh giới giữa hai việc**: commit xong việc cũ rồi mới giao việc mới cho agent khác. Không để hai agent cùng sửa một lúc.
- **Bài review luôn do một agent khác với agent đã viết code**, và người dùng luôn xem lại trên trình duyệt.
- Subagent trong `.claude/agents/` và plugin Impeccable chỉ Claude dùng được; agent khác không thừa hưởng.

## Bộ công cụ

### Đã cài

- **Impeccable** 4.9.1 (plugin, **thay cho `frontend-design`**; không cài `frontend-design`)
  - Scope **local**: bật trong `.claude/settings.local.json` (file bị git ignore toàn cục → chỉ máy này có, không vào repo).
  - Engine tải về `~/.impeccable/bin/0.1.24/impeccable` (đã kiểm tra SHA-256 theo `engine-checksums.txt` của plugin).
  - **Telemetry đã tắt**: `impeccable telemetry off` (chạy bằng launcher của plugin, **không** dùng `npx impeccable` — gói npm đó là CLI 3.x cũ) + env `DO_NOT_TRACK=1`, `IMPECCABLE_NO_TELEMETRY=1` trong `.claude/settings.local.json`.
  - **Hook đang chạy** (cả ba gọi `scripts/impeccable hook`, chỉ quét và góp ý, không sửa file):
    - `SessionStart` — mỗi lần mở phiên (timeout 5s)
    - `PostToolUse`, matcher `Edit|Write` — sau mỗi lần sửa/ghi file, kể cả của `ui-builder` (timeout 5s)
    - `Stop` ("Design deep pass") — cuối mỗi lượt trả lời (timeout 30s)
  - **Cấm** live mode / Apply. `PRODUCT.md` (nếu Impeccable tạo) chỉ là đầu vào; `02-design-direction.md` thắng khi mâu thuẫn (luật 10 trong `CLAUDE.md`).
- **Chromium cho Playwright**: `npx playwright install --with-deps chromium` (đã chạy; không thêm package vào `frontend/`).
- **`ui-reviewer`**: `disallowedTools: Edit, Write, NotebookEdit, Agent`; Playwright MCP khai báo inline trong frontmatter.
- **Playwright MCP cho `ui-reviewer`** — **chạy được** (kiểm tra 2026-11-17: đăng nhập demo Giảng viên, chụp `/lecturer/dashboard` ở 1440px).
  - Chỉ `ui-reviewer` có tool `mcp__playwright__*`; phiên chính và `ui-builder` không có (không đăng ký ở scope nào khác).
  - Cú pháp đúng theo docs Claude Code (`code.claude.com/docs/en/sub-agents`): `mcpServers` là **danh sách** (`- playwright: {type, command, args}`). Lỗi trước đây (2026-11-15): viết dạng mapping → server không được nạp.
  - Ghim `@playwright/mcp@0.0.84`, tham số `--browser chromium --headless --isolated --viewport-size 1440x900`.
  - Trình duyệt: `@playwright/mcp@0.0.84` dùng Playwright `1.65.0-alpha-2026-10-30`, cần **Chromium revision 1252** (bản 1255 cài trước đó không khớp; mặc định MCP tìm Google Chrome). Đã cài: `npx -y playwright@1.65.0-alpha-2026-10-30 install chromium` (vào `~/.cache/ms-playwright`, không thêm package vào `frontend/`). **Đổi phiên bản `@playwright/mcp` → phải cài lại Chromium đúng revision.**
  - MCP ghi ảnh chụp, snapshot, log vào thư mục `.playwright-mcp/` ở gốc repo → **không commit** thư mục này.
  - Folder dự án phải được trust (từ CLI v2.1.238, server inline trong `.claude/agents/` chỉ nạp khi folder đã trust).

### Để Giai đoạn 5 (chưa cài)

- `@axe-core/playwright` — kiểm tra accessibility tự động
- `@playwright/test` — test giao diện tự động

## Trạng thái hiện tại

- [x] Có tài liệu phân tích dự án (knowledge base)
- [x] Commit tài liệu (nhánh `docs/project-analysis`), tạo nhánh `redesign`
- [x] Cài Impeccable (thay `frontend-design`), tắt telemetry — xem mục "Bộ công cụ"
- [x] Tạo `CLAUDE.md`, `.claude/agents/ui-builder.md`, `.claude/agents/ui-reviewer.md`
- [x] Playwright MCP cho `ui-reviewer` chạy được (trước Giai đoạn 3) — 2026-11-17, xem "Bộ công cụ"
- [x] Cấu hình proxy `/api` trong `frontend/vite.config.js` để dev server gọi được backend (chỉ ảnh hưởng môi trường dev)
- [x] Giai đoạn 1: Audit → `docs/redesign/01-audit.md`
- [x] Chốt phạm vi theo hạn chót → `docs/redesign/03-scope.md` (2026-11-17)
- [x] Giai đoạn 2: Chốt hướng thiết kế → `docs/redesign/02-design-direction.md` (duyệt 2026-11-17; đối chiếu khả thi ở `03-scope.md` mục 6)

## Ngoại lệ đã duyệt

Các trường hợp người dùng đã cho phép vượt luật "chỉ đổi giao diện". Ngoài danh sách này, luật trong `CLAUDE.md` giữ nguyên.

### NL-01 — Thông báo lỗi trong `services/api.js` (duyệt 2026-11-15)

- **Lý do:** Audit, mục 4.2 và vấn đề #2 trong `01-audit.md`. Khi mất mạng hoặc server lỗi, người dùng thấy chuỗi tiếng Anh của trình duyệt ("Failed to fetch") hoặc mã kỹ thuật ("Yêu cầu thất bại (500)").
- **Được phép:** chỉ đổi **nội dung thông báo lỗi hiển thị cho người dùng** trong `frontend/src/services/api.js` (thay chuỗi tiếng Anh hoặc mã HTTP thô bằng câu tiếng Việt dễ hiểu).
- **Không được:** đổi cách gọi API (URL, method, header, token, body), kiểu dữ liệu trả về, cấu trúc `ApiError` (`message`, `status`, `errors`), luồng xử lý 401/hết phiên. Không sửa file nào khác trong `services/`, `stores/`, `composables/`.
- **Thời điểm:** làm ở **Giai đoạn 4**, thành **một task riêng, một commit riêng**. Vẫn theo vòng lặp: plan → người dùng duyệt → `ui-builder` → `ui-reviewer`.
- **Trạng thái:** [ ] Chưa làm

### NL-02 — Định dạng số và ngày kiểu Việt Nam (duyệt 2026-11-17)

- **Lý do:** `02-design-direction.md` §4 yêu cầu định dạng `6,25 điểm`, `68%`, `30/10/2026`; hiện nhiều chỗ in số thô (vd. `QuizAttemptView.vue:189` → "6.25"). Xem `03-scope.md` mục 6.1 #4.
- **Được phép:**
  - Thêm hàm **định dạng hiển thị** số và ngày trong `frontend/src/utils/`. **Ưu tiên dùng lại hàm có sẵn**: `formatDate` trong `frontend/src/utils/formatters.js` (đã dùng `Intl.DateTimeFormat('vi-VN')`); hàm mới đặt cùng file này.
  - Trong các view/component **Hạng 1** (`03-scope.md` mục 2): thêm dòng `import` hàm định dạng trong `<script>` và gọi hàm đó trong biểu thức hiển thị của template.
- **Không được:** đổi dữ liệu, giá trị gửi/nhận API, giá trị dùng để tính toán, so sánh hay sắp xếp; sửa `services/`, `stores/`, `composables/`, `router/`; áp dụng cho màn Hạng 2–3.
- **Thời điểm:** trong Giai đoạn 3–4, cùng task của màn Hạng 1 tương ứng (hàm trong `utils/` có thể làm cùng task token/design system). Vẫn theo vòng lặp plan → duyệt → `ui-builder` → `ui-reviewer`.
- **Trạng thái:** [~] Đã có hàm `formatNumber`, `formatScore`, `formatPercent`, `formatDateOnly` trong `utils/formatters.js` (task 3.5, 2026-11-17); **chưa áp vào view** — áp trong task GĐ4 của từng màn Hạng 1

### NL-03 — Tô mục sidebar ở trang lồng (duyệt 2026-11-17)

- **Lý do:** `03-scope.md` mục 6.1 #10. Các route khai báo phẳng (`router/index.js:36-55`), nên `router-link-active` không tô mục cha khi ở trang lồng (vd. `/lecturer/courses/1`, `/student/courses/1`). Phần lớn kịch bản demo diễn ra ở các trang này.
- **Được phép:** chỉ sửa `frontend/src/components/AppSidebar.vue`, cả `<script>` lẫn `<template>`:
  - Một mục được tô khi `route.path` **bằng** hoặc **nằm dưới** (`startsWith(prefix + '/')`) đường dẫn của chính mục đó. Đường dẫn lấy bằng `router.resolve(item.to).path`.
  - Mục được có thêm danh sách **tiền tố phụ**. Hiện chỉ dùng cho mục SV "Khóa học của tôi" (`to` = `/student/dashboard`), thêm `'/student/courses'`. Người dùng đã duyệt 2026-11-17.
  - Dùng lại class `router-link-active` có sẵn trong `main.css` (bind thêm qua `:class`), nên không phải sửa CSS.
- **Không được:** sửa `router/`, `main.css` hay bất kỳ file nào khác; đổi nhãn, thứ tự, `to` của mục, props/emits; đổi logic drawer.
- **Thời điểm:** sau commit task 3.2, **một commit riêng**. Theo vòng lặp `ui-builder` → `ui-reviewer` (kiểm tra trực quan `/lecturer/courses/1` và `/student/courses/1`, 1440 light).
- **Trạng thái:** [x] Xong 2026-11-17 (`ui-reviewer` PASS; người dùng đã xem trên trình duyệt)

### NL-04 — `useId()` trong component form dùng chung (duyệt 2026-11-17)

- **Lý do:** task 3.3. `BaseInput` không nối dòng lỗi với ô nhập; `BaseSelect`, `BaseTextarea` mới cần nối nhãn, gợi ý và lỗi cho trình đọc màn hình.
- **Được phép:** trong `BaseInput.vue`, `BaseSelect.vue`, `BaseTextarea.vue`, thêm `useId()` vào `<script>` **chỉ để** tạo id nối nhãn, gợi ý và dòng lỗi (`id` / `for` / `aria-describedby`).
- **Không được:** đổi props, emits, v-model hay logic khác; gọi API/store.
- **Thời điểm:** trong task 3.3.
- **Trạng thái:** [x] Áp dụng trong task 3.3, 2026-11-17

## Cách chạy môi trường dev

1. Docker Desktop đang chạy (đã bật WSL integration cho Ubuntu).
2. Thư mục gốc: `docker compose up -d api` (kéo theo mysql + mailpit). Kiểm tra: `docker compose ps` → `api` healthy.
3. Thư mục `frontend/`: `npm run dev` → mở http://localhost:5173 (tài khoản demo có nút sẵn ở trang đăng nhập).
4. **Sau mỗi lần `git pull` / merge `main` có thay đổi backend**: `docker compose up -d --build api` (và `docker compose exec api php artisan migrate` nếu có migration mới). Nếu không, backend chạy code cũ → lỗi kiểu "route ... could not be found".
5. Dừng: `docker compose stop` (không dùng `down -v` — xoá dữ liệu).

## Ghi chú kỹ thuật đã xác minh

- Frontend: Vue 3.5 + Vite 5, JavaScript, CSS tự viết, tokens `--color-*` trong `frontend/src/assets/main.css`, đã có dark mode.
- KB `06-frontend-architecture.md` ghi tiền tố token `--cds-*` là **đã cũ** — lấy code làm chuẩn.
- Chi tiết stack và luật redesign: xem `CLAUDE.md`.