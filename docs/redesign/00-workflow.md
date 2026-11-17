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
| 3 | Xây design system — làm **tuần tự** | Tokens, component nền, trang `/styleguide` | Thứ tự: tokens → Button/Input/Select → Card/Modal/Table/Toast → Header/Sidebar/Layout → `/styleguide`. **Thu gọn:** chỉ làm phần Hạng 1 cần (xem `03-scope.md` mục 3) |
| 4 | Redesign từng màn hình | Mỗi màn một commit | **Theo hạng và thứ tự trong `docs/redesign/03-scope.md`** (Hạng 1 = kịch bản demo) |
| 5 | Nghiệm thu & merge | Merge `redesign` → `main` | Responsive, bàn phím, so sánh trước/sau, rà hard-code còn sót. Rút gọn nếu thiếu thời gian (xem `03-scope.md` mục 4) |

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
- **Trạng thái:** [ ] Chưa làm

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