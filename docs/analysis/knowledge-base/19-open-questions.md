# 19. Câu hỏi còn mở

## A. Cần trả lời trước khi tạo báo cáo kiến trúc

| # | Câu hỏi | Vì sao cần | Người trả lời |
|---|---|---|---|
| Q1 | Đề cương ở `31-report-outline.md` có được duyệt? Giữ khung 7 mục của mẫu và thêm phần mở rộng? | Điều kiện để xuất DOCX | Người dùng |
| Q2 | Báo cáo viết tiếng Anh hay tiếng Việt? Mẫu và tài liệu tham chiếu đang tiếng Anh | Toàn bộ nội dung | Nhóm |
| Q3 | Số đo mục tiêu cho Quality Attribute? Mẫu yêu cầu `Response Measure`, tài liệu chưa có | Không tự đặt số | Nhóm, mentor |
| Q4 | Kiến trúc To-Be: có triển khai thật không, ở đâu? (`PROJECT_CONTEXT` §21: TBD) | Phân biệt To-Be | Nhóm |
| Q5 | SRS, SAD, DB Design có tồn tại ngoài repo? | Tránh trùng và mâu thuẫn | Nhóm |
| Q6 | Lề, header "Capstone project 1 - ..." có quy định bắt buộc không? | Định dạng | Mentor |
| Q7 | Người duyệt và danh sách ký tên? Tên mentor đang ghi "pending official confirmation" trong AI Disclosure | Trang Approval | Nhóm |
| Q8 | Rủi ro ghi vào báo cáo: giữ nguyên hiện trạng hay sửa lỗi trước? (R7, R29, R31…) | Nội dung mục Risks | Nhóm |
| Q9 | Lưu DOCX ở `sample_document/` theo quy trình? | Vị trí | Nhóm |

## B. Về yêu cầu và phạm vi

| # | Câu hỏi |
|---|---|
| Q10 | Trạng thái `approved` (US-25) có cần tách khỏi publish? Hiện publish gộp cả hai |
| Q11 | Administrator có được tự đăng ký (US-05)? Code không cho |
| Q12 | Ngôn ngữ đầu ra của học liệu: luôn tiếng Việt hay theo tài liệu? (R43) |
| Q13 | Re-ranking (PB22) sẽ làm, hay chấp nhận tối ưu context hiện tại? |
| Q14 | Bài tự chốt có tính là hoàn thành? Thống nhất định nghĩa analytics (R32) |
| Q15 | Nhãn "Demo" và mặc định 25 trang có giữ khi nộp sản phẩm? (R33) |
| Q16 | Các tính năng ngoài backlog có đưa vào Product Backlog? |

## C. Về trạng thái thực tế

| # | Câu hỏi | Cách xác minh |
|---|---|---|
| Q17 | Toàn bộ test có đạt tại `201e37e`? | Chạy `phpunit`, `pytest` trong container |
| Q18 | Migration chạy đúng trên MySQL? | `artisan migrate:status` |
| Q19 | Có worker kẹt `processing`? | Kiểm tra `teaching_documents`, `jobs` |
| Q20 | Regenerate và toàn tài liệu với Gemini thật | E2E có kiểm soát quota |
| Q21 | Key Gemini từng lộ đã thu hồi chưa? | Hỏi project lead |
| Q22 | GitHub ruleset, kết quả CI gần đây | Xem GitHub |
| Q23 | Mức độ ảnh hưởng thật của R29 trên dữ liệu hiện có | Truy vấn chunk chứa `⊆`, `⊂` trong văn bản tiếng Việt |
| Q24 | Trạng thái Midterm | Hỏi nhóm |
| Q25 | Nhà cung cấp SMTP đang dùng | Hỏi nhóm; không đọc `.env` |
| Q26 | `Actual` trong workbook Sprint đã cập nhật chưa | Đọc đầy đủ workbook |

## D. Về nghiên cứu (đang TBD theo `PROJECT_CONTEXT` §8, §21)

Bộ tài liệu DTU và quyền sử dụng; kích thước dataset; quy trình ground truth; baseline; phương pháp đề xuất (Proposal nhắc "fixed-size versus semantic-chunking" trong AI Disclosure, chưa xác nhận); metric và ngưỡng.
