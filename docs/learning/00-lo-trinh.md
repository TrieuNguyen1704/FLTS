# 00 — Lộ trình học frontend FLTS

> **Dành cho ai:** người biết JavaScript cơ bản, **chưa từng viết Vue**.
> **Mục tiêu kép:** (1) **trả lời được câu hỏi của hội đồng** về kiến trúc frontend; (2) **đủ hiểu để duyệt và sửa code redesign** (đọc diff `.vue`, biết cái gì được/không được đụng).
> **Mốc thời gian dự án** (theo `docs/redesign/00-workflow.md`): đóng băng giao diện **03/12/2026**, nộp toàn bộ tài liệu **05/12/2026**.
> **Tình trạng tài liệu:** viết dựa trên code ngày **17/11/2026** (nhánh `redesign`, đã merge `main`, có đủ Lịch, Xếp hạng, Hồ sơ). Số dòng `file:dòng` là **ảnh chụp** tại thời điểm đó — nếu file nguồn được sửa thì dòng có thể lệch vài chỗ; khi cần, tìm lại bằng tên hàm/biến (ví dụ `grep -n "apiRequest" frontend/src/services/api.js`).

---

## 1. Bộ tài liệu gồm những gì

| File | Nội dung | Dùng để | Thời lượng gợi ý |
|---|---|---|---|
| `00-lo-trinh.md` | File này: thứ tự đọc, thời lượng, thuật ngữ | Định hướng | 20 phút |
| `01-javascript-can-biet.md` | JS dự án dùng: `import/export`, arrow function, destructuring, `async/await`, `fetch`… | Đọc hiểu code | ~2 giờ |
| `02-vue-co-ban.md` | Vue từ con số 0: SFC, `v-if/v-for`, `ref/computed/watch`, props/emit, slot, composable | **Duyệt/sửa redesign** | ~4 giờ |
| `03-kien-truc-frontend.md` | Frontend trong hệ thống, thư mục, các lớp, store, CSS/token, dark mode | **Hội đồng** + redesign | ~3 giờ |
| `04-luong-he-thong.md` | Sơ đồ tuần tự: đăng nhập/guard, request API/401, kịch bản demo, tác vụ nền | **Hội đồng** | ~3 giờ |
| `05-doc-so-do.md` | Cách đọc 5 loại sơ đồ + bài tập | Hội đồng (trình bày) | ~1,5 giờ |
| `06-cau-hoi-hoi-dong.md` | 20 câu hỏi + gợi ý trả lời + điểm yếu thừa nhận | **Hội đồng** | ~2–3 giờ |

**Tổng:** khoảng **15–17 giờ**, chia được thành **7 buổi** (mục 3).

---

## 2. Thứ tự đọc

```mermaid
flowchart TD
    A([Bắt đầu: đọc 00]) --> B["01 JavaScript cần biết"]
    B --> C["02 Vue cơ bản"]
    C --> D["03 Kiến trúc frontend"]
    D --> E["04 Luồng hệ thống"]
    E --> F["05 Đọc sơ đồ"]
    F --> G["06 Câu hỏi hội đồng"]
    G --> H([Xong: ôn lại mục Tự kiểm tra])

    C -. "đường tắt: chỉ duyệt redesign" .-> R["02 mục 2, 3, 13<br/>+ 03 mục 2, 5, 6"]
    D -. "đường tắt: chỉ còn ít ngày" .-> S["03 mục 1, 3, 4<br/>+ 04 mục 1, 2<br/>+ 06"]
```

**Cách đọc sơ đồ này:** đường **liền** từ `00` đến `06` là thứ tự đầy đủ — mỗi file dựa vào file trước. Hai đường **nét đứt** là đường tắt: nhánh từ `02` dành cho người **chỉ cần duyệt/sửa redesign** (không cần biết hệ thống đằng sau); nhánh từ `03` dành cho người **gấp thời gian** và chỉ cần trả lời hội đồng. Mũi tên đi tới hộp chữ nhật bo góc ghi rõ **mục** nên đọc trong các file đó.

---

## 3. Kế hoạch 7 buổi (mỗi buổi ≈ 2–2,5 giờ)

| Buổi | Đọc | Làm thêm (xem mục 4) | Kết quả mong đợi |
|---|---|---|---|
| 1 | `01` (cả file) | Thí nghiệm A | Đọc hiểu `services/api.js` từng dòng |
| 2 | `02` mục 1–5 | Thí nghiệm B | Phân biệt `ref`/`reactive`/`computed`/`watch` |
| 3 | `02` mục 6–13 | Thí nghiệm C | Đọc hiểu `LoginView.vue` + biết 8 binding phải giữ |
| 4 | `03` mục 1–4 | — | Vẽ lại được sơ đồ kiến trúc từ trí nhớ |
| 5 | `03` mục 5–8 + `05` | Thí nghiệm D | Hiểu token, dark mode, cây component |
| 6 | `04` | Thí nghiệm E | Kể được luồng demo + luồng 401 |
| 7 | `06` | Tập trả lời thành tiếng | Trả lời trơn 20 câu, nói được điểm yếu |

> Nếu chỉ cần **duyệt redesign**: buổi 1–3 + `03` mục 2, 5, 6 là đủ để bắt đầu (khoảng 8 giờ).
> Nếu chỉ còn **1 ngày**: đọc `03` mục 1, 3, 4; `04` mục 1–2; rồi `06` (khoảng 6 giờ).

---

## 4. Cách học hiệu quả

### 4.1. Mở code song song
1. Mở thư mục `frontend/src` trong VS Code (có thể chia đôi màn hình: tài liệu | code).
2. Mỗi lần gặp `file:dòng`, **bấm vào đó** để xem code thật — đừng chỉ đọc đoạn trích.
3. Muốn xem app chạy (để quan sát, không cần sửa gì): theo mục "Cách chạy môi trường dev" ở `docs/redesign/00-workflow.md` (`docker compose up -d api`, rồi `cd frontend && npm run dev`, mở `http://localhost:5173`). Tài khoản demo có nút sẵn ở trang đăng nhập.

### 4.2. Công cụ của trình duyệt (F12)
- Thẻ **Network** → lọc `Fetch/XHR`: thấy từng lời gọi `/api/...` (bấm vào để xem header `Authorization`, phản hồi JSON).
- Thẻ **Application → Local Storage**: thấy ba khoá `flts_token`, `flts_user`, `flts_theme`.
- Thẻ **Elements**: nhìn thẻ `<html>`, thuộc tính `data-theme` đổi khi bấm nút sáng/tối.
- (Tuỳ chọn) tiện ích **Vue DevTools** của trình duyệt cho phép xem cây component và giá trị `ref`/`reactive` lúc chạy.

### 4.2b. Xem sơ đồ Mermaid
- **GitHub** tự vẽ khối ```` ```mermaid ````.
- **VS Code**: dùng xem trước Markdown có hỗ trợ Mermaid (hoặc cài tiện ích hỗ trợ Mermaid). Nếu chỉ thấy chữ thô thì mở file trên GitHub.

### 4.3. Các "thí nghiệm" quan sát (không sửa code)

| # | Làm gì | Quan sát | Học được ở |
|---|---|---|---|
| A | Đăng nhập với Network mở; bấm vào request `login` | Request body, response có `token` và `user`; các request sau có header `Authorization: Bearer …` | `01` mục 9, `04` mục 1 |
| B | Ở Application → Local Storage, xoá `flts_token` rồi bấm chuyển một trang | Bị đưa về `/login`? Có dòng giải thích hết phiên? | `04` mục 2 |
| C | Gõ thẳng `/lecturer/dashboard` khi đang đăng nhập bằng tài khoản **sinh viên** | Bị chuyển về dashboard sinh viên | `04` mục 1.3 |
| D | Bấm nút sáng/tối; nhìn `data-theme` ở thẻ `<html>` và `flts_theme` ở Local Storage; F5 | Chế độ được nhớ, không nháy trắng | `03` mục 6 |
| E | Đăng nhập giảng viên, mở trang một khoá học, nhìn Network khi có tác vụ nền (nếu có) | Request `background-tasks` lặp lại mỗi vài giây; ẩn tab thì dừng | `04` mục 4 |

> Các thí nghiệm chỉ **quan sát**. Đừng bấm nút tạo/xoá/xuất bản trên dữ liệu demo quan trọng.

---

## 5. Bảng thuật ngữ nhanh

| Thuật ngữ | Nghĩa ngắn | Giải thích kỹ ở |
|---|---|---|
| **SPA** (Single Page Application) | Tải trang một lần, đổi nội dung bằng JS | `02` mục 1, `06` câu 2 |
| **Component** | Mảnh giao diện tái dùng, như khối Lego | `02` mục 1 |
| **SFC** (Single-File Component) | File `.vue` gói template + script + style | `02` mục 2 |
| **Reactive / phản ứng** | Dữ liệu đổi → giao diện tự cập nhật | `02` mục 4 |
| **ref / reactive / computed / watch** | Hộp giá trị / hộp object / giá trị tự tính / "khi X đổi thì làm Y" | `02` mục 4 |
| **Props / Emit** | Cha truyền xuống / con báo lên | `02` mục 6 |
| **v-model** | Ràng buộc hai chiều (= prop + emit) | `02` mục 7 |
| **Slot** | Khe để cha nhét nội dung vào con | `02` mục 8 |
| **Composable** | Hàm `use…` gói logic dùng lại | `02` mục 10 |
| **Router / Route guard** | Chuyển trang / người gác cổng | `02` mục 11, `04` mục 1 |
| **Store** | "Tờ giấy dán sảnh" — dữ liệu dùng chung | `03` mục 4 |
| **Service** | Nhóm hàm gọi API | `03` mục 3 |
| **Token (Bearer)** | Chuỗi "thẻ ra vào" gửi kèm mỗi request | `04` mục 1–2 |
| **401 / 403 / 422 / 202** | Chưa đăng nhập hoặc hết phiên / sai quyền / dữ liệu sai / đã nhận việc | `04` mục 2–3 |
| **Polling** | Hỏi định kỳ "xong chưa?" | `04` mục 4 |
| **Queue / Worker** | Hộp việc cần làm / người làm nền | `03` mục 1, `04` mục 3 |
| **RAG** | Tìm đoạn tài liệu liên quan rồi mới cho AI viết | `03` mục 1 |
| **Design token** | Biến CSS có tên (màu, khoảng cách…) | `03` mục 5 |
| **Dark mode** | Đổi giá trị token khi `data-theme="dark"` | `03` mục 6 |
| **XSS** | Chèn mã độc vào trang; Vue escape `{{ }}` để chống | `06` câu 11 |
| **a11y** (accessibility) | Khả năng tiếp cận (bàn phím, trình đọc màn hình) | `06` câu 14 |

---

## 6. Hai quy tắc vàng khi đọc/duyệt code

1. **Trước khi tin một con số hay dòng code trong tài liệu, mở file kiểm tra lại.** Code là chuẩn; tài liệu (kể cả knowledge base cũ của dự án) có thể đã lỗi thời. Các chỗ đã biết lệch được ghi ở: `03` (số views/components, tiền tố `--cds-*`), `04` (xử lý 401), `06` (các điểm yếu thừa nhận).
2. **Khi duyệt diff của redesign, tự hỏi: "dòng này thuộc `<template>`/CSS hay `<script>`?"** Chỉ `<template>` và CSS được sửa; `<script>`, props/emits, `services/`, `stores/`, `router/`, `composables/` thì **không** (ngoại lệ NL-01…NL-04 đã duyệt, xem `docs/redesign/00-workflow.md`). Checklist 8 binding ở `02` mục 13.2.

---

## Tự kiểm tra (định hướng)

**Câu 1.** Hệ thống FLTS gồm những dịch vụ nào, và trình duyệt chỉ nói chuyện trực tiếp với dịch vụ nào?

**Câu 2.** Nếu bạn chỉ có **một ngày** để chuẩn bị cho hội đồng, bạn đọc những phần nào?

**Câu 3.** Khi duyệt redesign, bạn được sửa phần nào của file `.vue` và **không** được sửa phần nào?

**Câu 4.** Ba khoá `localStorage` mà frontend dùng là gì và mỗi khoá lưu gì?

**Câu 5.** Vì sao không nên tin tuyệt đối số dòng `file:dòng` trong tài liệu? Bạn làm gì khi dòng bị lệch?

<details>
<summary>Đáp án</summary>

1. `web` (nginx + Vue), `api` (Laravel), `queue-worker` và `generation-worker`, `ai` (FastAPI), `chroma` (vector), `mysql`, `mailpit`. Trình duyệt chỉ chạm tới `nginx` rồi qua `/api` tới **Laravel**; không gọi AI trực tiếp (`03` mục 1).
2. `03` mục 1, 3, 4 (kiến trúc, lớp, store) + `04` mục 1, 2 (đăng nhập/guard, request/401) + `06` (20 câu và các điểm yếu thừa nhận). (Khoảng 6 giờ.)
3. Được sửa: `<template>` (giữ nguyên mọi binding), `<style>`, token trong `main.css`. Không sửa: `<script>`, `defineProps/defineEmits`, `services/`, `stores/`, `router/`, `composables/`.
4. `flts_token` (token đăng nhập), `flts_user` (thông tin người dùng đã lưu), `flts_theme` (lựa chọn sáng/tối). Ngoài ra `useClassSections` lưu lớp học phần đang chọn theo khoá `flts.classSection.<id>`.
5. Vì file nguồn có thể được sửa sau ngày viết nên dòng lệch. Khi lệch, tìm lại bằng tên hàm/biến (`grep -n`), và coi **code là nguồn đúng**.
</details>
