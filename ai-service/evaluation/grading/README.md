# Chấm học liệu (S3a, bài 2)

Hai người chấm **cùng một bộ học liệu**, chấm **độc lập** theo barem `rubric.csv`, cho điểm từ 1 đến 5. Script chỉ tạo phiếu chấm và cộng điểm; script **không** dùng AI để chấm.

## Người chạy script làm (anh Nguyên hoặc Claude Code)

1. Tạo học liệu cần chấm trên web và ghi lại mã của chúng (ví dụ #112).
2. Xuất nội dung học liệu (chỉ đọc):
   ```bash
   docker compose exec -T api php artisan evaluation:export-learning-objects 112 113 114 115 > learning-objects.json
   ```
   Trên server thì dùng `deploy/prod.sh exec -T api php artisan ...`.
3. Tạo phiếu cho từng người chấm (chỉ cần Python, chạy trên máy nào cũng được):
   ```bash
   python ai-service/evaluation/grading_eval.py sheets learning-objects.json --graders Vuong Khoa
   ```
   Lệnh này tạo `grading/sheets/Vuong/` và `grading/sheets/Khoa/`, mỗi thư mục có tối đa 4 file: `quiz.csv`, `flashcard.csv`, `slide.csv`, `mindmap.csv`.
4. Gửi mỗi người **thư mục của chính họ**, kèm file PDF các giáo trình.
5. Nhận lại file, chép đè vào đúng thư mục (giữ nguyên tên file), rồi tổng hợp:
   ```bash
   python ai-service/evaluation/grading_eval.py summary ai-service/evaluation/grading/sheets
   ```

## Người chấm làm (Vương, Khoa)

Mỗi dòng trong phiếu là **một mục cần chấm**:
- **Quiz:** một câu hỏi (`Q1`, `Q2`…), kèm các phương án; đáp án đúng có dấu ✓.
- **Flashcard:** một thẻ (`C1`, `C2`…), gồm mặt trước và mặt sau.
- **Slide, mindmap:** cả bộ hoặc cả bản đồ trên một dòng (`all`).

| Cột | Ai điền |
|---|---|
| Mã học liệu, Chủ đề, Mục, Nội dung, Trang nguồn | Script điền sẵn, **không sửa** |
| Các cột tiêu chí (ví dụ "Đúng nguồn [grounded]") | **Người chấm gõ số 1–5** |
| Nhận xét | **Bắt buộc** khi có điểm dưới 3 |

Các bước:
1. Đọc `rubric.csv` để biết từng tiêu chí: cần kiểm tra gì, thế nào thì 1 điểm, thế nào thì 5 điểm (điểm 2–4 nằm giữa).
2. **Chấm thử chung 3–5 dòng rồi so điểm** để hiểu tiêu chí giống nhau. Các dòng thử này không tính.
3. Sau đó **chấm riêng, không bàn với nhau**. Nếu bàn, chỉ số "độ khớp giữa 2 người" sẽ mất ý nghĩa.
4. Với tiêu chí **Đúng nguồn**: mở PDF ở trang ghi trong cột "Trang nguồn" để đối chiếu. Học liệu dùng nhiều file PDF thì tên file đứng trước số trang.
5. Công thức toán hiện dưới dạng LaTeX, ví dụ `$|A|$` là ký hiệu |A|.
6. Lưu bằng **"CSV UTF-8 (Comma delimited)"**, không đổi tên file, không thêm hoặc xóa cột.

## Kết quả tổng hợp

- Điểm trung bình theo **từng loại học liệu × từng tiêu chí**, và theo từng người chấm.
- **Độ khớp giữa 2 người:** tỉ lệ ô chấm giống hệt nhau và tỉ lệ chênh nhau không quá 1 điểm.
- Danh sách điểm dưới 3, kèm nhận xét.
- Danh sách lỗi trong phiếu (thiếu điểm, điểm không phải 1–5, điểm thấp mà chưa có nhận xét) để người chấm sửa.
- Kết quả ghi vào `evaluation/results/grading_<ngày>.json`.
