# FLTS — Hướng dẫn cho Claude Code

Dự án đang trong đợt **redesign UX/UI frontend**, làm trên nhánh `redesign`.
Bối cảnh, vai trò và quy trình của đợt redesign:

@docs/redesign/00-workflow.md

## Stack frontend (code là chuẩn — knowledge base có chỗ đã cũ)

- Vue 3.5 + Vite 5 + Vue Router 4, **JavaScript** (không TypeScript). Store tự viết bằng `reactive()` (không Pinia).
- **CSS tự viết**, không UI framework, không Tailwind — **không thêm** framework/thư viện CSS.
  - CSS chung + design tokens: `frontend/src/assets/main.css`
  - Mỗi view có `<style>` riêng.
- **Design tokens** ở khối `:root` trong `main.css`: `--color-*`, `--radius-*`, `--shadow-*`, `--space-1..7`, `--font-sans`, `--font-mono`, `--sidebar-width`, `--topbar-height`.
  - KB `06-frontend-architecture.md` ghi tiền tố `--cds-*` — **đã cũ, bỏ qua**.
- **Dark mode**: `:root[data-theme='dark']`, logic ở `src/utils/theme.js` (localStorage `flts_theme`).
- Icon: `@phosphor-icons/vue`. Font: Be Vietnam Pro (`@fontsource/be-vietnam-pro`). Công thức: KaTeX.
- Cấu trúc `frontend/src/`:
  - `views/` — 27 màn hình (đóng vai trò pages)
  - `components/` — 23 component, phẳng. Component nền có sẵn: `BaseButton`, `BaseInput`, `AppModal`, `AppToast`, `AppState`, `StatusBadge`, `AppSidebar`, `AppTopbar`
  - `layouts/AppShell.vue` — Sidebar + Topbar + nội dung
  - `composables/`, `stores/`, `services/`, `router/`, `utils/` — **logic, không thuộc phạm vi redesign**
- Chạy dev: `cd frontend && npm run dev` (cổng 5173).

## Luật redesign — bắt buộc

1. **Chỉ đổi giao diện.** Được sửa: markup trong `<template>`, CSS, class, token.
   **Không được sửa**: logic trong `<script>`, props/emits, `services/`, `stores/`, `router/`, `composables/`, gọi API, xử lý dữ liệu.
   Khi sửa template phải **giữ nguyên mọi binding**: `v-if`, `v-for`, `v-model`, `@event`, `:prop`, `ref`.
   Nếu thấy buộc phải đổi logic → **dừng lại, giải thích, hỏi người dùng**.
2. **Dùng token, không hard-code.** Màu, khoảng cách, bo góc, đổ bóng, font phải dùng biến CSS. Không thêm mã màu hex/rgb hay giá trị px rời rạc mới.
   Cần token mới → thêm vào `:root` trong `main.css`, **kèm giá trị cho dark mode**.
3. **Light và dark đều phải ổn** sau mỗi thay đổi.
4. **Tái sử dụng trước, tạo mới sau.** Ưu tiên dùng/mở rộng component nền có sẵn. Không tái cấu trúc thư mục khi chưa được duyệt.
5. **Không thêm package npm** khi chưa được duyệt.
6. **Giữ nguyên nội dung chữ tiếng Việt**, trừ khi task yêu cầu đổi.
7. **Accessibility cơ bản**: độ tương phản đủ đọc, có `:focus-visible`, input có label, ảnh/icon mang nghĩa có mô tả, điều khiển được bằng bàn phím.
8. **Không đọc file `.env`**, không ghi secret vào bất kỳ đâu.
9. **Không tự commit, không push.** Khi xong, đề xuất commit message để người dùng tự commit.
10. **PRODUCT.md (do Impeccable tạo) là thông tin đầu vào; `docs/redesign/02-design-direction.md` là luật cao nhất về thẩm mỹ.** Khi Impeccable gợi ý trái với `02-design-direction.md` thì theo `02-design-direction.md`. Không dùng live mode / Apply của Impeccable.

## Cách làm mỗi task

1. Lên plan (plan mode), chờ người dùng duyệt.
   - Mặc định **không** nạp skill Impeccable khi lên plan; dựa vào `docs/redesign/02-design-direction.md`, `docs/redesign/03-scope.md` và góp ý của hook Impeccable sẵn có.
   - **Ngoại lệ:** CourseDetailView, LearningObjectsView, QuizAttemptView được tham khảo Impeccable khi lên plan — chỉ đọc (nạp skill, đọc playbook phù hợp như `critique-rubric`, `layout`), không chạy critique đầy đủ với sub-agent, không live mode / Apply.
2. Giao subagent `ui-builder` thực hiện theo plan đã duyệt.
3. Giao subagent `ui-reviewer` kiểm tra. Có lỗi → `ui-builder` sửa → kiểm tra lại.
   - Prompt giao `ui-reviewer` ghi rõ **"Góp ý thiết kế: có/không"**. Chỉ bật "có" cho màn **Hạng 1** (`03-scope.md` mục 2) và **component dùng chung lớn** (GĐ3: task 3.2 khung trang + PageHeader, 3.3 nút & ô nhập, 3.5 khung chứa/số liệu/bảng, 3.6 lớp nổi, 3.8 trung tâm tác vụ).
   - Góp ý "Làm ngay" của reviewer không tự động là lỗi; phiên chính quyết định có đưa vào vòng sửa hay không.
4. Báo cáo cho người dùng: đã đổi gì, file nào, và **cách kiểm tra trên trình duyệt** (mở trang nào, thao tác gì, nhớ xem cả dark mode).
5. Đề xuất commit message.

**Impeccable — dùng tiết kiệm:** không dùng (cả khi lên plan lẫn khi review) cho task thuần tài liệu hoặc thuần token (vd. GĐ3 task 3.1), và cho task nghiệm thu chỉ kiểm tra (GĐ3 task 3.9). `02-design-direction.md` luôn thắng khi Impeccable gợi ý ngược lại.
