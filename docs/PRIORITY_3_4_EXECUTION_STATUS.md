# Trạng thái triển khai Priority 3 và Priority 4

Ngày xác minh: **20/10/2026**
Nhánh triển khai: `codex/learning-object-versions-analytics`

Tài liệu này ghi nhận trạng thái mã nguồn và kiểm thử thực tế. Nó không tự động thay thế việc review Pull Request, nghiệm thu backlog hoặc tuyên bố toàn bộ dự án đã hoàn thành.

## 1. Priority 3 — Regenerate và lịch sử phiên bản

### Đã triển khai

- Hỗ trợ tạo lại bằng RAG cho cả bốn loại học liệu: Quiz, Flashcard, Mindmap và Slide.
- Endpoint regenerate chỉ dành cho Lecturer sở hữu khóa học; chống tạo trùng bằng UUID và từ chối khi đã có generation đang chạy.
- Regenerate tái sử dụng generation parameters của version gần nhất và cho phép đổi `topic`, `difficulty` cùng các giới hạn hợp lệ theo từng loại.
- Kết quả regenerate được ghi thành version mới; version đang published không bị thay thế khi job hoàn thành.
- `learning_objects.published_version_id` xác định chính xác version đang phục vụ cho Student.
- Metadata `title`, `description`, `change_type` được lưu theo từng version.
- Quiz published mới được materialize thành một record `quizzes` mới. Attempt của Quiz version cũ vẫn trỏ tới Quiz cũ và không bị xóa.
- Lecturer có thể xem lịch sử version và khôi phục một version cũ. Restore luôn tạo một version draft mới, không sửa snapshot lịch sử.
- Publish chuyển `published_version_id` theo transaction. Student chỉ nhận version published; Lecturer tiếp tục thấy version draft mới nhất.
- UI editor của bốn loại học liệu có khu vực tạo lại, lịch sử, nhãn version đang phát hành và thao tác khôi phục.

### API mới

- `POST /api/courses/{course}/learning-objects/{learningObject}/regenerate`
- `GET /api/courses/{course}/learning-objects/{learningObject}/versions`
- `POST /api/courses/{course}/learning-objects/{learningObject}/versions/{version}/restore`

### Migration

- `2026_10_20_000027_add_publishing_metadata_to_learning_object_versions.php`
  - thêm metadata version và `published_version_id`;
  - cho phép một Learning Object có nhiều Quiz materialized theo version;
  - backfill version đã published và Quiz hiện hữu, không reset dữ liệu.

## 2. Priority 4 — Learning events và analytics cơ bản

### Đã triển khai

- Bảng `learning_events` lưu `user`, `course`, `learning_object`, loại event, metadata và thời gian.
- Client event dùng UUID idempotency để reload/double-click không tạo bản ghi trùng.
- Student UI ghi nhận mở Quiz, Flashcard, Mindmap và Slide.
- Mindmap và Slide có thao tác đánh dấu hoàn thành rõ ràng.
- Backend tự ghi event khi Student nộp Quiz, hoàn thành phiên Flashcard hoặc hoàn thành Flashcard Test; client không được tự khai báo các event chấm điểm này.
- Endpoint analytics chỉ cho Lecturer sở hữu course và hỗ trợ lọc `from`, `to`, `learning_object_id`.
- Dashboard course hiển thị số Student ghi danh/hoạt động, lượt mở, lượt hoàn thành, lượt Quiz, điểm Quiz trung bình và bảng theo từng learning object.
- Course Detail có đường dẫn trực tiếp đến màn hình phân tích học tập.

### API mới

- `POST /api/courses/{course}/learning-objects/{learningObject}/events`
- `GET /api/courses/{course}/learning-analytics`
- `GET /api/courses/{course}/learning-analytics/students`
- `GET /api/courses/{course}/learning-analytics/students/{student}`
- `GET /api/courses/{course}/learning-analytics/learning-objects/{learningObject}`
- `GET /api/courses/{course}/learning-analytics/activity`

### Analytics drill-down đã bổ sung

- Dashboard được tổ chức thành bốn khu vực: Tổng quan, Sinh viên, Học liệu và Hoạt động gần đây.
- Tab Sinh viên hiển thị cả người đã có hoạt động và người chưa bắt đầu; hỗ trợ tìm kiếm, lọc trạng thái và phân trang.
- Chi tiết sinh viên cho biết học liệu nào chưa bắt đầu, đang học hoặc đã hoàn thành; Quiz hiển thị số lượt, điểm gần nhất và điểm cao nhất; Flashcard hiển thị số phiên học và bài kiểm tra.
- Tab Học liệu hiển thị số sinh viên đã mở, đã hoàn thành và tỷ lệ hoàn thành. Drill-down của từng học liệu liệt kê trạng thái của từng sinh viên.
- Nhật ký hoạt động có lọc theo sinh viên, loại event và khoảng ngày; event có điểm hiển thị điểm từ metadata do backend ghi.
- Dữ liệu không tự suy diễn thời gian học. Mindmap và Slide chỉ được tính hoàn thành khi Student chủ động đánh dấu hoàn thành.
- Tất cả endpoint drill-down áp dụng owner-only RBAC; Student và Lecturer không sở hữu course không được truy cập.

### Migration

- `2026_10_20_000028_create_learning_events_table.php`

## 3. Kiểm tra thực tế

- PHPUnit: **58 tests, 419 assertions — PASS**.
- Test riêng version/analytics: **4 tests, 47 assertions — PASS**.
- Pytest AI service: **39 passed — PASS**, còn một cảnh báo deprecation từ Starlette/AnyIO.
- Frontend production build: **108 modules — PASS**.
- Browser E2E trên `/lecturer/courses/8/analytics`: bốn tab, drill-down Student, drill-down Learning Object và activity log hoạt động; console không có lỗi.
- Migration MySQL `000027` và `000028`: **Ran**.
- Backfill: 6/6 Learning Object published có `published_version_id`; 3/3 Quiz hiện hữu có `learning_object_version_id`.
- Docker Compose: 8/8 service đang chạy; API, AI, MySQL, Chroma và Mailpit healthy.
- Chroma collection `flts_document_chunks`: **645 vectors**, không bị thay đổi bởi hai priority này.

## 4. Giới hạn còn lại

- Chưa có biểu đồ xu hướng theo ngày, phân phối điểm, export CSV/PDF hoặc cohort comparison.
- Chưa có event duration/heartbeat để đo thời gian đọc thực; hiện tại `opened` và `completed` là các mốc sự kiện.
- Chưa có diff nội dung trực quan giữa hai version; UI hiện hiển thị metadata và cho restore.
- Chưa chạy một lượt regenerate thật qua Gemini trong checkpoint này để tránh tiêu tốn quota ngoài ý muốn. Queue contract, persistence, RBAC và publish isolation đã có test tự động; nhóm vẫn nên thực hiện một E2E có chủ đích trước khi demo.
