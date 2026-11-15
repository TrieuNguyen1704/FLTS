# 33. Kế hoạch tạo và kiểm tra DOCX

> **Chưa thực hiện.** Chỉ làm sau khi đề cương (`31`) được duyệt.

## 1. Phương pháp

**Không sao chép XML từ `TemplateDocument.docx`.** Mẫu có dấu hiệu chuyển từ PDF: không có field, 333 section, header trong textbox, bảng cắt rời. Sao chép sẽ thừa hưởng những vấn đề này và mang theo nội dung, thông tin cá nhân của nhóm tham chiếu.

Thay vào đó: **dựng file Word sạch, mô phỏng hình thức của mẫu**, dùng tính năng thật của Word.

| Thành phần | Cách làm | So với mẫu |
|---|---|---|
| Heading | Style `Heading 1, 2, 3` gắn numbering đa cấp `1.`, `1.1.`, `1.1.1.`; Times New Roman 13 pt đậm | Mẫu dùng Heading5, Heading6 và gán tay; **nhìn giống, cấu trúc tốt hơn** |
| Thân bài | Style riêng, Times New Roman 13 pt, canh đều | Giống |
| Mục lục | Field TOC thật | Mẫu tĩnh |
| Danh sách hình, bảng | Field TOC theo caption | Mẫu tĩnh |
| Caption | Style Caption, field SEQ; "Figure n:" đậm, nội dung nghiêng, dưới hình | Hình thức như mẫu; đánh số tự động |
| Header, footer | Header, footer thật; field PAGE; phần đầu không đánh số, nội dung từ 1 | Mẫu dùng textbox |
| Bảng | Viền đen 0,5 pt; ô tiêu đề nền `ADAAAA`; hàng tiêu đề lặp lại; không cho hàng ngắt trang | Mẫu cắt thành nhiều bảng |
| Trang | A4; hướng ngang theo section cho hình rộng | Lề: chờ Q6, đề xuất giữ gần mẫu |
| Hình | PNG nhúng, có alt text | |

## 2. Công cụ

Máy hiện có Python 3 không có pip, python-docx, lxml; có Node 22; không có LibreOffice, Word.

Tại bước sản xuất:

1. Nạp skill `anthropic-skills:docx` để làm theo quy trình của nó.
2. Thư viện được skill khuyến nghị, cài trong thư mục tạm, không đưa vào dependency dự án.
3. Sinh diagram theo `32-diagram-plan.md`.
4. Lưu theo quy trình nhóm: `sample_document/C1SE32_ArchitectureDesign_FLTS_ver1.0.docx` (Q9). **Không commit** nếu chưa được yêu cầu.

File nguồn nội dung nên tách khỏi script để lần sau sửa dễ.

## 3. Kiểm tra sau khi xuất

**Tự động (làm được ngay)**

| Kiểm tra | Cách |
|---|---|
| File hợp lệ | Mở zip, parse XML; validator của skill nếu có |
| Không còn nội dung mẫu | Tìm `KaizenStream`, `C2SE.44`, tên, email của nhóm tham chiếu: **phải là 0** |
| Không lộ secret | Tìm mẫu API key, mật khẩu demo, `APP_KEY` |
| Không lộ dữ liệu cá nhân ngoài ý muốn | Tìm email, số điện thoại |
| Heading, numbering đúng style | Liệt kê từ XML |
| Mỗi hình, bảng có caption đúng thứ tự | Liệt kê |
| Tham chiếu chéo khớp | Mọi "Figure n", "Table n" trong văn bản đều tồn tại |
| Ảnh có độ phân giải đủ | Đọc kích thước |
| Field có mặt | Đếm TOC, SEQ, PAGE |

**Trực quan (bắt buộc)**

| Kiểm tra | Cách |
|---|---|
| Render sang PDF, ảnh từng trang | LibreOffice nếu cài được; nếu không, **người dùng mở bằng Word** |
| Ngắt trang, bảng tràn, hình méo, chữ trong hình đọc được | Xem từng trang |
| Mục lục đúng số trang | Trong Word: chọn tất cả, F9 |
| Header, footer từng section | Xem |

**Giới hạn cần báo trước:** LibreOffice render khác Word một chút. **Kiểm tra cuối phải làm trong Microsoft Word**, gồm cập nhật field. Field TOC chưa có số trang đúng cho tới khi Word cập nhật; có thể đặt cờ `updateFields` để Word hỏi khi mở.

**Nội dung**

| Kiểm tra | Cách |
|---|---|
| Mọi kết luận có nguồn | Đối chiếu KB |
| As-Is không lẫn To-Be | Soát nhãn |
| Code chưa đổi | So `git log 201e37e..HEAD`; nếu đổi, kiểm tra theo bảng ở README |
| Thông tin nhóm đúng | Nhóm soát |

## 4. Trình tự đề xuất

1. Người dùng duyệt đề cương và trả lời Q1–Q9.
2. (Nên có) chạy test để lấy số liệu mới.
3. Vẽ diagram, người dùng duyệt.
4. Viết nội dung.
5. Xuất DOCX, kiểm tra tự động, render.
6. Người dùng mở Word, cập nhật field, góp ý.
7. Hoàn thiện, nhóm phê duyệt theo quy trình.

## 5. Tái sử dụng

Script và style này dùng lại cho các tài liệu khác; thay nội dung và biểu mẫu theo `21-template-analysis.md` §6.
