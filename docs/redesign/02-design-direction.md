# FLTS — Hướng thiết kế (Design direction)

> **Đây là luật cao nhất về thẩm mỹ** cho đợt redesign (luật 10 trong `CLAUDE.md`).
> `PRODUCT.md` là thông tin đầu vào; khi Impeccable hay bất kỳ gợi ý nào trái với file này → theo file này.
> Trạng thái: **ĐÃ DUYỆT toàn bộ** (2026-11-17). Muốn đổi điều gì trong file này phải được người dùng đồng ý.

## 1. Tinh thần chung ✅

| Khu vực | Tham chiếu | Nghĩa là |
|---|---|---|
| **Không gian giảng viên** | Linear | Gọn, chính xác, ít trang trí. Màu chỉ dùng khi có ý nghĩa. Danh sách dày thông tin nhưng dễ quét. |
| **Không gian sinh viên** | Quizlet, Khan Academy | Thân thiện, thoáng, vùng bấm lớn, tiến độ rõ ràng, phản hồi khích lệ. Học trên điện thoại là chính. |
| **Thống kê / analytics** | Stripe Dashboard | Số liệu là nhân vật chính: con số lớn rõ, nhãn ngắn, căn thẳng hàng, biểu đồ tiết chế. |

Ưu tiên khi xung đột: **giảng viên trước** (theo `PRODUCT.md`).
Bối cảnh đánh giá: demo trước hội đồng **trên máy chiếu** → ưu tiên độ tương phản và đường viền rõ hơn hiệu ứng tinh tế.

## 2. Kiểu khối & thẻ — phương án C "bo góc ngoài, chia ô trong" ✅

- **Khung chứa** (thẻ, khối nội dung, bảng, khối số liệu): bo góc, viền mảnh 1px `--color-border`, nền `--color-surface`. **Không đổ bóng.**
- **Nhóm số liệu liên quan** → gom vào **một khung**, chia ô bằng đường kẻ mảnh (không rải thành nhiều thẻ rời).
- **Danh sách & bảng** → một khung bo góc, các dòng ngăn bằng đường kẻ; không dùng mỗi dòng một thẻ.
- **Thẻ rời** chỉ dùng cho đối tượng độc lập có hành động riêng (ví dụ: thẻ khoá học trong danh sách khoá học).
- **Đổ bóng chỉ dành cho lớp nổi**: dropdown, popover, modal, toast.
- Bỏ phong cách A (góc vuông) ở mọi nơi.

## 3. Màu sắc

Logo cố định (teal `#0F766E`, mint `#5EEAD4`, ink `#141A2E`). Màu giao diện được phép đổi, nhưng phải hài hoà với logo. ✅

✅ **Bảng màu bám theo logo**
- **Màu chính (accent)**: teal của logo `#0F766E` — nút chính, liên kết, mục đang chọn. Tương phản với nền trắng ≈ 5,5:1 → đạt chuẩn chữ thường.
- **Mint `#5EEAD4`**: chỉ làm **nền nhạt / điểm nhấn** (mục đang chọn, highlight). **Không dùng làm màu chữ trên nền sáng** (tương phản quá thấp). Ở dark mode có thể dùng làm màu accent.
- **Trung tính**: dải xám ánh xanh lạnh, bắt nguồn từ ink `#141A2E` (chữ chính, nền dark mode).
- **Màu trạng thái**: success / warning / danger giữ như token hiện có, kiểm tra lại tương phản.
- **Quy tắc tiết chế** (tinh thần Linear): mỗi màn **chỉ 1 nút chính** màu teal; còn lại là nút viền/nút trơn. Màu trạng thái chỉ dùng khi thật sự là trạng thái.
- Không đổi màu chủ đạo sang hệ khác → tránh lệch với logo và tài liệu nộp ngày 05/12.

## 4. Chữ (typography)

✅ **Giữ Be Vietnam Pro cho toàn bộ giao diện** (dấu tiếng Việt đẹp, đã cài sẵn). Space Grotesk chỉ dùng trong logo.

✅ **Thang cỡ chữ cố định** (thay cho 62 cỡ chữ hiện có — xem `01-audit.md`), thêm token `--font-size-*`:

| Token | Cỡ | Dùng cho |
|---|---|---|
| `xs` | 12px | nhãn phụ, metadata |
| `sm` | 14px | bảng, danh sách dày (giảng viên), nhãn ô nhập |
| `base` | 16px | nội dung chính, màn sinh viên |
| `lg` | 18px | tiêu đề khối |
| `xl` | 22px | tiêu đề phụ của trang |
| `2xl` | 28px | tiêu đề trang (H1) |
| `3xl` | 36px | con số lớn trong thống kê, điểm quiz |

- Hai độ đậm chính: thường (400) và đậm vừa (600). Hạn chế 700.
- **Con số** trong bảng/thống kê dùng `font-variant-numeric: tabular-nums` để thẳng cột.
- Định dạng số kiểu Việt Nam: `6,25 điểm`, `68%`, ngày `30/10/2026`.

## 5. Khoảng cách, bo góc, viền

✅
- Khoảng cách: chỉ dùng token `--space-1..7` (lưới 4px). Không dùng px rời (audit: hiện mới 17% dùng token).
- Bo góc: `--radius-sm` 6px (nút, ô nhập, badge) · `--radius-md` 10px (thẻ, khung) · `--radius-lg` 14px (modal) · pill cho chip/tag.
- Viền: 1px, màu `--color-border`; viền đậm hơn chỉ cho trạng thái focus/đang chọn.

## 6. Mật độ theo khu vực

✅
- **Giảng viên — gọn**: chữ nội dung 14–16px, dòng bảng ~44px, khoảng cách giữa khối vừa phải. Tối ưu cho màn hình ≥ 1280px, vẫn dùng được ở 768px.
- **Sinh viên — thoáng**: chữ 16px, vùng bấm ≥ 44×44px, thiết kế cho **375px trước** rồi mở rộng.

## 7. Bố cục trang

✅
- **Tiêu đề trang**: H1 = **tên trang hoặc tên đối tượng đang xem**. Trang lồng nhau có **breadcrumb** phía trên. Bỏ nhãn nhỏ viết hoa phía trên tiêu đề (trùng với breadcrumb và menu).
- **Mô tả trang**: tối đa 1 dòng, hoặc bỏ nếu tiêu đề đã đủ nghĩa.
- **Nút chính** của trang: góc phải, ngang hàng tiêu đề.
- **Hành động nguy hiểm** (Xoá…): không đặt cạnh hành động chính; đưa vào menu "⋯" hoặc trang chỉnh sửa, luôn có hộp xác nhận.
- Giảm số tầng trước khi tới nội dung chính (ví dụ trang chi tiết khoá học: tiêu đề → bộ chọn lớp → tab → nội dung).

## 8. Thành phần đặc thù FLTS

✅
- **Bản nháp do AI tạo trông rõ là bản nháp** (nguyên tắc trong `PRODUCT.md`): badge "Bản nháp AI" + phân biệt rõ với "Đã xuất bản". Trạng thái học liệu dùng một bộ badge thống nhất.
- **Màn học của sinh viên** (Quiz, Flashcard) — tinh thần Quizlet/Khan: chế độ tập trung, ít thành phần phụ, **thanh tiến độ** rõ, nút lớn, phản hồi đúng/sai ngay, lời khích lệ ngắn.
- **Màn kết quả**: điểm là con số lớn nhất màn hình; sau đó là đúng/sai từng câu.
- **Thống kê** — tinh thần Stripe: khối số liệu gom một khung (mục 2); số "0" vì **chưa có dữ liệu** phải hiển thị khác số 0 thật (ví dụ "Chưa có dữ liệu").
- **Trạng thái trống / đang tải / lỗi**: dùng `AppState` thống nhất; thông báo **tiếng Việt, ngắn, nói rõ cần làm gì** — không hiện chữ kỹ thuật tiếng Anh.

## 9. Icon & chuyển động

✅
- Icon: Phosphor, **một kiểu nét** (regular), cỡ 16px (trong chữ) và 20px (nút, menu).
- Chuyển động: tối thiểu, 150–200ms, chỉ cho hover/mở-đóng. Tôn trọng `prefers-reduced-motion`.

## 10. Dark mode ✅

Giữ dark mode. Mọi thay đổi phải đạt mục tiêu tương phản ở **cả light và dark** (mục 11).

## 11. Accessibility ✅

Theo `PRODUCT.md`: luật 7 trong `CLAUDE.md` + tương phản WCAG 2.1 AA bắt buộc: chữ ≥ 4,5:1; chữ lớn và thành phần giao diện ≥ 3:1; cả light và dark.

## 12. Không làm trong đợt này

- Không thêm UI framework / thư viện CSS.
- Không đổi logo.
- Không redesign kỹ các màn Hạng 2–3 (xem `03-scope.md`) — chỉ hưởng thay đổi từ token và component chung.
