# Bộ học liệu chấm (S3a, bài 2), tạo ngày 07/12/2026

Học liệu được tạo bằng tài khoản `lan.nguyen@flts.test` trên máy dev. Ngày 08/12, khóa Triết học (25) chuyển sang `tuan.pham@flts.test`, khóa Kinh tế vi mô (26) chuyển sang `huong.le@flts.test`, và cả 8 học liệu của 2 khóa này được xuất bản cho sinh viên demo. Nội dung không đổi. Mỗi học liệu được chấm ở **phiên bản 1**, là bản AI sinh, chưa ai sửa tay.

## Cách chọn

- **Giáo trình:** 3 giáo trình đã có bộ câu hỏi đo tìm kiếm.
- **Chương:** luôn lấy **chương 2** của mỗi giáo trình.
- **Chủ đề:** Quiz, Flashcard và Slide mỗi loại lấy một chủ đề con trong chương 2. Mindmap lấy cả chương 2 (chế độ Toàn tài liệu, chọn chương).
- **Cấu hình:** phạm vi nguồn Cân bằng (Quiz `top_k` 8; các loại khác `top_k` 10, `max_pages` 5). Quiz 10 câu, Flashcard 10 thẻ, Slide 8, Mindmap độ sâu 4 với khoảng 30 nút. Độ khó trung bình.
- **Cách tạo:** bấm Kiểm tra nguồn rồi Tạo. Không tạo lại để chọn bản đẹp.

| Giáo trình (khóa, tài liệu) | Quiz | Flashcard | Slide | Mindmap |
|---|---|---|---|---|
| Toán rời rạc (khóa 24, doc 55) | 102 | 105 | 108 | 114 |
| Triết học (khóa 25, doc 56) | 120 | 121 | 122 | 123 |
| Kinh tế vi mô (khóa 26, doc 57) | 124 | 125 | 126 | 127 |

## Ghi chú cho báo cáo

- **Bộ Toán rời rạc:** 4 học liệu này có sẵn trên tài khoản demo (tạo từ 24/11 đến 28/11), cùng là chương 2. **Quiz 102 có độ khó "hard"**, khác 2 giáo trình còn lại (medium).
- **Quiz Triết học 120:** bước Kiểm tra nguồn đánh giá "nguồn hạn chế", tức chủ đề chỉ có một phần trong tài liệu. Hệ thống vẫn tạo đủ 10 câu.
- **Quiz 124 và Flashcard 125 (Kinh tế vi mô):** lần tạo đầu thất bại vì dự án Gemini chạm mức chi tiêu tối đa của tháng. Đây là lỗi hạ tầng, không phải lỗi chất lượng, nên đã thử lại đúng cấu hình cũ, và lần thử lại thành công.
- **Mục lục Kinh tế vi mô:** hệ thống chỉ nhận ra một phần mục lục của chương 2 (lỗi đã biết). Mindmap 127 dựng theo phần mục lục đó.
- **Chấm thử:** dùng Quiz 100 và Flashcard 104 (Toán rời rạc chương 1). Phần này không tính điểm.

## File

- Nội dung đã xuất: `grading/export/learning-objects.json`. Phần chấm thử: `grading/export/calibration.json`.
- Gói gửi người chấm: `grading/sheets/Phieu_cham_Vuong.zip`, `grading/sheets/Phieu_cham_Khoa.zip`.

## Kết quả chấm chính thức (08/12/2026)

Người chấm: Vương và Khoa, chấm độc lập theo `rubric.csv`. Có 516 ô điểm (258 ô mỗi người), không có ô lỗi. File kết quả: `results/grading_2026-12-08.json`.

| Loại | Điểm trung bình theo tiêu chí (1–5) |
|---|---|
| Quiz (30 câu × 2 người) | Đúng nguồn 5,0 · Một đáp án đúng 5,0 · Đúng chủ đề 5,0 · Rõ ràng 4,85 · Đáp án nhiễu tốt 4,4 |
| Flashcard (30 thẻ × 2 người) | Đúng nguồn 4,93 · Một ý mỗi thẻ 5,0 · Không trùng thẻ khác 4,87 |
| Slide (3 bộ × 2 người) | Thứ tự hợp lý 5,0 · Đúng nguồn 5,0 · Đúng chủ đề 5,0 |
| Mindmap (3 sơ đồ × 2 người) | **Đủ chương và mục chính 1,5** · Đúng cấu trúc 3,0 · Không bịa nút 3,0 |

- **Độ khớp giữa 2 người** (258 cặp ô): 85,7% giống hệt, 94,2% lệch không quá 1 điểm. Điểm trung bình: Vương 4,82, Khoa 4,78.
- **18 điểm dưới 3:**
  - 11 điểm ở Mindmap: cả 3 sơ đồ thiếu nhiều mục chính so với mục lục chương 2;
  - 5 điểm ở Quiz 102 và Quiz 120;
  - 2 điểm ở Flashcard: thẻ 105-C5 trích trang 21 trong khi định nghĩa nằm ở trang 20, thẻ 125-C9 trùng ý với thẻ 125-C6.

**Ghi chú khi báo cáo:**
- **Mindmap là điểm yếu chính.** Độ phủ chỉ 1,5/5. Nguyên nhân khớp với lỗi đã biết: hệ thống chỉ nhận ra một phần mục lục, và mindmap toàn tài liệu dựng theo phần mục lục đó.
- **Quiz 102 câu Q10 có 2 đáp án đúng.** Phương án C ($|A \cup B| = |A| + |B| - |A \cap B|$) cũng đúng khi A và B rời nhau. Vương ghi lỗi này ở tiêu chí "Đáp án nhiễu tốt" (1 điểm) và giữ "Một đáp án đúng" = 5. Nhóm quyết định giữ nguyên điểm người chấm, nên số 5,0 của "Một đáp án đúng" **chưa phản ánh lỗi này**. Khi báo cáo phải nêu rõ.
- **Sửa phiếu:** Khoa gõ nhầm "15" ở ô Đúng nguồn của thẻ 105-C6. Khoa xác nhận đúng ra là 5, và đã sửa.
- Phần chấm thử (Quiz 100, Flashcard 104) không tính điểm và không lưu kết quả.
