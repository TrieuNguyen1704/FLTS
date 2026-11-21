# Bộ câu hỏi đánh giá tìm kiếm (S3a)

Mỗi file là bộ câu hỏi của một môn, kèm trang chứa đáp án (ground truth). Các script đánh giá đọc những file này; người duyệt mở bằng Excel hoặc Google Sheets.

| File | Tài liệu (doc) | Khóa (course) | Câu có đáp án | Câu lạc đề |
|---|---|---|---|---|
| `toan-roi-rac.csv` | Toán rời rạc (17) | 5 | 30 | 10 |
| `triet-hoc.csv` | Triết học Mác - Lênin (21) | 8 | 30 | 10 |
| `kinh-te-vi-mo.csv` | Kinh tế vi mô (22) | 9 | 30 | 10 |
| `lap-trinh-php.csv` | Slide lập trình PHP (49) | 21 | 15 | 0 |
| `vat-ly-thien-van.csv` | 4 file slide Vật lý thiên văn (50–53) | 22 | 15 | 0 |

**Lưu bằng Excel:** chọn **"CSV UTF-8 (Comma delimited)"**. Kiểu "CSV" thường làm hỏng dấu tiếng Việt. File được lưu kèm dấu BOM để Excel nhận đúng UTF-8.

## Các cột

- `answer_pages`: **số trang của file PDF** (trang trình đọc PDF hiển thị), không phải số in ở chân trang. Nhiều trang cách nhau bằng `;`. Tìm trúng một trong các trang là đúng.
  - Kinh tế vi mô: trang PDF = số in ở chân trang + 2.
  - Toán rời rạc: trang PDF trùng số in ở chân trang.
- `quote`: một đoạn chép nguyên văn từ trang đáp án. Đoạn này dùng để kiểm tra số trang, không phải đáp án đầy đủ.
- `type`:
  - `definition`: hỏi định nghĩa.
  - `fact`: hỏi sự kiện hoặc con số.
  - `paraphrase`: hỏi bằng từ ngữ khác sách.
  - `concept`: hỏi giải thích hoặc so sánh.
  - `multi_page`: đáp án nằm trên nhiều trang.
  - `off_topic`: câu tài liệu không có, phải bị chặn.
- `difficulty`: `easy`, `medium` hoặc `hard`.
- `expect_blocked`: `yes` cho câu lạc đề.
- `verified`: người duyệt ghi `x` khi thấy câu hỏi hợp lý.
- `note`: ghi chú thêm.

## Nguồn gốc và cách duyệt

- Bộ này do Claude Code soạn nháp ngày 21/11/2026. Câu hỏi được đặt từ chữ đọc ra của file PDF gốc, không dùng chức năng tìm kiếm của hệ thống.
- Mỗi câu trích được kiểm tra tự động để chắc nó có thật trên đúng trang đã ghi.
- **Người duyệt chỉ cần đọc câu hỏi**, xem có tự nhiên và hỏi đúng ý của trang không, rồi ghi `x` vào cột `verified`. Không cần dò lại số trang.
- Nên tự viết thêm vài câu, nhất là câu hỏi bằng từ ngữ của sinh viên. Khi báo cáo, ghi rõ: "bộ câu hỏi do AI soạn nháp, thành viên duyệt".

## Chấm học liệu (phần B)

Xem thư mục `../grading/`:
- `rubric.csv`: các tiêu chí cho từng loại học liệu, thang 1–5.
- `grading_sheet.csv`: phiếu chấm trống. Mỗi dòng là một người chấm × một mục × một tiêu chí.
