# Student Progress Experience — Package A

**Ngày kiểm chứng:** 20/10/2026
**Nhánh triển khai:** `feat/student-progress-experience`

Tài liệu này ghi nhận code và kiểm thử thực tế của gói cải thiện trải nghiệm Student. Đây không phải tuyên bố toàn bộ Product Backlog hoặc MVP đã hoàn thành.

## Phạm vi đã triển khai

### 1. API tiến độ có RBAC

| Method | Endpoint | Quyền | Kết quả |
|---|---|---|---|
| `GET` | `/api/student/progress` | Student đã xác thực | Tổng quan tất cả Course được ghi danh, học liệu published, mục tiếp tục và hoạt động gần đây |
| `GET` | `/api/student/courses/{course}/progress` | Student đã ghi danh đúng Course | Tiến độ và kết quả của từng Learning Object trong Course |

Backend là authority. Route dùng `auth.token` và `role:student`; endpoint Course còn kiểm tra enrollment. Draft/archived Learning Object không được đưa vào kết quả Student.

### 2. Nguồn dữ liệu thật

- `learning_events`: lần mở và sự kiện hoàn thành Learning Object.
- `quiz_attempts`: số lượt, điểm mới nhất, điểm cao nhất và trạng thái đạt.
- `flashcard_study_sessions`: phiên ôn/học đã bắt đầu hoặc hoàn thành.
- `flashcard_test_attempts`: lịch sử kiểm tra và điểm Flashcard.
- `flashcard_progress`: trạng thái FSRS và số thẻ đến hạn.

Hệ thống không bịa deadline, thời lượng học hoặc tỷ lệ theo số phút. Tỷ lệ Course là số Learning Object có bằng chứng hoàn thành chia cho tổng Learning Object published.

### 3. Giao diện Student

- `/student/dashboard`: tổng quan số Course, học liệu hoàn thành, Flashcard đến hạn, điểm Quiz cao nhất, mục “Tiếp tục học”, danh sách Course và hoạt động gần đây.
- `/student/progress`: bảng kết quả toàn bộ học liệu; tìm theo tên; lọc theo Course, loại và trạng thái.
- `/student/courses/{courseId}`: thư viện hợp nhất Quiz, Flashcard, Mindmap và Slide; hiển thị trạng thái, kết quả thực tế, bộ lọc và hành động bắt đầu/mở lại.
- Sidebar Student có mục **Tiến độ học tập**. Vue Router guard vẫn hỗ trợ điều hướng, nhưng không thay thế authorization của Laravel.

## File chính

- `backend/app/Http/Controllers/StudentProgressController.php`
- `backend/routes/api.php`
- `backend/tests/Feature/StudentProgressApiTest.php`
- `frontend/src/services/studentProgressService.js`
- `frontend/src/views/StudentDashboardView.vue`
- `frontend/src/views/StudentProgressView.vue`
- `frontend/src/views/StudentCourseView.vue`
- `frontend/src/components/AppSidebar.vue`
- `frontend/src/router/index.js`

## Bằng chứng kiểm thử

| Kiểm tra | Kết quả |
|---|---|
| `docker compose build api web` | Pass; API image và Web production bundle được build lại |
| `docker compose exec -T api php vendor/bin/phpunit --testdox` | **61 tests, 445 assertions — PASS** |
| `docker compose exec -T ai pytest -q` | **39 tests — PASS**; còn một dependency deprecation warning |
| `npm run build` trong `frontend` | **111 modules transformed — PASS**; còn warning chunk >500 kB đã tồn tại, không làm build thất bại |
| `docker compose ps` | Đủ 8 service Up; API/AI/Chroma/MySQL/Mailpit healthy |
| Browser E2E | Login Demo Student; Dashboard; `/student/progress`; Course 5 đều tải dữ liệu thật; console không có error/warning |

Khi chạy PHPUnit trực tiếp bằng PHP Windows, năm test cũ có thao tác file thất bại vì host không có quyền ghi `backend/storage`. Cùng bộ test chạy trong container chính thức pass toàn bộ; ba test mới của Student Progress cũng pass riêng trên host.

## Chưa triển khai trong gói này

- Mục tiêu học cá nhân, streak, huy hiệu hoặc leaderboard.
- Lịch học, deadline, reminder hoặc notification nhắc ôn.
- Ước lượng thời gian học và session duration đáng tin cậy.
- Đồng bộ offline hoặc giải quyết xung đột nhiều thiết bị.

Các mục trên chỉ là hướng phát triển tiếp theo, không được tính là chức năng đã hoàn thành.
