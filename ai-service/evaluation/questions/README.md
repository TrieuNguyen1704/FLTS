# Bộ câu hỏi đánh giá tìm kiếm (S3a)

Mỗi file là bộ câu hỏi của một môn, kèm trang chứa đáp án (ground truth). Các script đánh giá đọc những file này; người duyệt mở bằng Excel hoặc Google Sheets.

| File | Tài liệu (doc) | Khóa (course) | Câu có đáp án | Câu lạc đề |
|---|---|---|---|---|
| `toan-roi-rac.csv` | Toán rời rạc (17) | 5 | 30 | 10 |
| `triet-hoc.csv` | Triết học Mác - Lênin (21) | 8 | 30 | 10 |
| `kinh-te-vi-mo.csv` | Kinh tế vi mô (22) | 9 | 30 | 10 |

Ngày 09/12/2026 đã gỡ 2 bộ `lap-trinh-php.csv` và `vat-ly-thien-van.csv`, vì production (`https://flts.me`) không có 2 giáo trình này. Số đo chính thức ngày 04/12 (104 câu) có 15 câu PHP. Muốn đo lại đúng bộ đó thì lấy file từ lịch sử Git: `git show 049e507:ai-service/evaluation/questions/lap-trinh-php.csv > ai-service/evaluation/questions/lap-trinh-php.csv`.

**Lưu bằng Excel:** chọn **"CSV UTF-8 (Comma delimited)"**. Kiểu "CSV" thường làm hỏng dấu tiếng Việt. File được lưu kèm dấu BOM để Excel nhận đúng UTF-8.

## Các cột

- `course_id`, `document_id`: ID trên máy phát triển, chỉ để người đọc tham khảo. Script **không** dùng hai cột này.
- `document_file`: một đoạn trong **tên file PDF đã tải lên** (ví dụ `Triết Học Mác Lênin`). Script tìm tài liệu theo cột này, nên bộ câu hỏi vẫn dùng được trên server sau khi deploy, nơi ID đã khác. Câu lạc đề để trống và được hỏi trong khóa học của các câu khác cùng file. Một đoạn tên khớp với 2 tài liệu thì script dừng và báo lỗi.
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

## Chạy đo tìm kiếm

Chạy từ thư mục gốc repo khi hệ thống đang chạy. Trên máy phát triển:

```bash
docker run --rm --network flts_default --env-file .env -e CHROMA_HOST=chroma -e CHROMA_PORT=8000 \
  -v "$(pwd)/ai-service:/app" -w /app flts-ai python -m evaluation.retrieval_eval
```

Trên server production, chạy trong container `ai` đang chạy. Kết quả nằm trong container, chép ra bằng `./deploy/prod.sh cp ai:/app/evaluation/results/<file> ~/`:

```bash
./deploy/prod.sh exec -T ai python -m evaluation.retrieval_eval --verified-only
```

- Mỗi câu hỏi được đưa vào chức năng tìm kiếm thật của khóa học, lấy 10 đoạn đầu.
- **Trúng** khi một đoạn thuộc đúng tài liệu và có trang nằm trong `answer_pages`. Từ hạng của đoạn trúng đầu tiên, script tính Hit@1/3/5/10 và MRR@10, tách theo file, `type` và `difficulty`.
- Mỗi câu cũng được đưa qua TopicGuard: câu lạc đề phải bị chặn, câu có đáp án không được bị chặn nhầm. Thêm `--no-guard` để bỏ bước này (không gọi Gemini để phán xét).
- `--verified-only` chỉ chạy các câu đã có dấu `x` ở cột `verified`; nên dùng khi lấy số liệu để báo cáo.
- Kết quả ghi vào `evaluation/results/retrieval_<ngày>.json`, kèm danh sách câu trượt để xem lại.

## Chấm học liệu (phần B)

Xem `../grading/README.md`: barem `rubric.csv`, cách xuất phiếu chấm cho từng người bằng `grading_eval.py sheets`, và cách tổng hợp điểm bằng `grading_eval.py summary`.
