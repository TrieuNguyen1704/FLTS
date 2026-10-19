# Trạng thái Quiz Results, Timed Quiz và Flashcard Learning — 17/10/2026

Tài liệu này ghi lại code và bằng chứng đã chạy trên nhánh `codex/quiz-results-timed-flashcard-study`. Nó không tuyên bố toàn bộ Sprint 4 hoặc MVP đã hoàn thành.

## 1. Ba phạm vi được triển khai

### 1.1. Giảng viên xem kết quả Quiz

- Từ thẻ Quiz trong Course Detail, giảng viên chọn **Xem kết quả**.
- Trang báo cáo hiển thị số sinh viên đã tham gia/tổng ghi danh, tổng lượt làm, điểm trung bình, điểm cao nhất và tỷ lệ đạt.
- Mỗi sinh viên có điểm lần mới nhất, điểm cao nhất và toàn bộ lịch sử attempt.
- Chọn một attempt để xem từng câu, phương án sinh viên chọn, đáp án đúng, giải thích và citation đã lưu.
- Backend kiểm tra Lecturer là chủ course; Student và Lecturer khác không thể lấy answer key qua API.

Entry points: `LecturerQuizResultController.php`, `QuizResultsView.vue`, `learningObjectService.js`, route `quiz-results` trong `backend/routes/api.php`.

### 1.2. Quiz có countdown và deadline thật

- `QuizAttemptController@start` tạo `expires_at` từ `quizzes.time_limit_minutes` và trả `server_time`.
- Vue tính countdown theo độ lệch với server, không chỉ dựa vào đồng hồ máy; câu trả lời được autosave sau thay đổi.
- Reload/resume nhận lại `draft_answers` và cùng deadline cũ. Rời trang có cảnh báo rằng thời gian vẫn tiếp tục.
- Khi hết giờ, browser tự nộp. Quan trọng hơn, Laravel cũng kiểm tra deadline: request muộn chỉ được chấm từ draft đã lưu trước hạn, không nhận đáp án mới trong payload muộn.
- `auto_submitted` phân biệt bài tự nộp; Lecturer report cũng hiển thị dữ liệu attempt thật.

Migration: `2026_10_17_000024_add_timing_to_quiz_attempts_table.php`.

### 1.3. Hệ thống học Flashcard có FSRS

- Sáu khu vực Student: Tổng quan, Flashcards, Ôn tập, Học, Kiểm tra, Tiến độ.
- Player có lật thẻ, chuyển trước/sau, xáo trộn, đảo mặt, gợi ý, đánh dấu sao, fullscreen, nguồn citation và KaTeX.
- Phím tắt: `Space` lật; `←/→` chuyển; `H` gợi ý; `S` đánh dấu; `R` đảo mặt; `F` fullscreen; `1–4` đánh giá Quên/Khó/Nhớ/Dễ sau khi lật.
- Chế độ Ôn tập chọn thẻ mới/đến hạn; chế độ Học tạo câu hỏi lựa chọn từ bộ thẻ; chế độ Kiểm tra có multiple choice, true/false, tùy chọn đảo chiều, giới hạn thời gian và lịch sử điểm.
- Rating gọi FSRS server-side và lưu due/state/stability/difficulty/retrievability/reps/lapses. Request UUID chống ghi review hai lần.
- Bài Test Flashcard không thay đổi lịch FSRS; chỉ rating trong Ôn tập/Học mới cập nhật lịch.

Migrations: `2026_10_17_000025_create_flashcard_learning_tables.php` và `2026_10_17_000026_add_drafts_to_flashcard_test_attempts_table.php`. Package: `fsrs==6.3.2`. FSRS không gọi Gemini, không dùng Chroma và không tiêu tốn Gemini quota.

## 2. API mới

| Method | Route | Role | Mục đích |
|---|---|---|---|
| `GET` | `/api/courses/{course}/learning-objects/{object}/quiz-results` | Lecturer owner | Summary và kết quả theo sinh viên |
| `GET` | `/api/courses/{course}/learning-objects/{object}/quiz-results/attempts/{attempt}` | Lecturer owner | Chi tiết câu trả lời |
| `PATCH` | `/api/courses/{course}/learning-objects/{object}/quiz-attempts/{attempt}` | Enrolled Student | Lưu draft có kiểm tra deadline |
| `GET` | `/api/courses/{course}/learning-objects/{object}/flashcard-study` | Enrolled Student | Dashboard và tiến độ |
| `POST` | `.../flashcard-study/sessions` | Enrolled Student | Bắt đầu browse/review/learn |
| `POST` | `.../flashcard-study/reviews` | Enrolled Student | Rating FSRS idempotent |
| `PATCH` | `.../flashcard-study/cards/{uuid}/star` | Enrolled Student | Bật/tắt đánh dấu |
| `POST` | `.../flashcard-tests` | Enrolled Student | Tạo test snapshot |
| `PATCH` | `.../flashcard-tests/{attempt}` | Attempt owner | Autosave draft và xử lý deadline |
| `POST` | `.../flashcard-tests/{attempt}/submit` | Attempt owner | Chấm và lưu test |
| `GET` | `.../flashcard-tests` | Enrolled Student | Lịch sử test |
| `POST` | `/internal/v1/fsrs/schedule` | `AI_SERVICE_TOKEN` | Tính lịch FSRS, không dùng LLM |

## 3. Database

- `quiz_attempts`: thêm `expires_at`, `draft_answers`, `auto_submitted`.
- `flashcard_progress`: một dòng cho mỗi Student/Learning Object/card UUID.
- `flashcard_study_sessions`: tổng số thẻ và số đã hoàn thành trong một phiên.
- `flashcard_review_logs`: rating, state trước/sau, thời lượng và request UUID.
- `flashcard_test_attempts`: cấu hình, snapshot đề, draft autosave, answer/result, score, thời gian và cờ auto-submit.

`card_uuid` được gắn khi sinh Flashcard mới và được giữ khi Lecturer edit. Payload cũ không có UUID dùng legacy ID xác định, nên không cần sửa/xóa dữ liệu cũ.

## 4. Bằng chứng đã chạy

- `docker compose build api ai web --no-cache`: thành công.
- `docker compose up --build -d`: thành công, migration `000024`–`000026` ran.
- `docker compose ps`: 8 service Up; `api`, `ai`, `mysql`, `chroma`, `mailpit` healthy.
- `docker compose exec -T api php vendor/bin/phpunit --testdox`: 51/51 tests pass, 359 assertions.
- `docker compose exec -T ai pytest -q`: 36/36 tests pass; một warning deprecation Starlette không chặn.
- Frontend Vite production build: pass.
- Chroma collection `flts_document_chunks`: 645 vectors trước và sau thay đổi.
- Browser: Lecturer Course 4/Object 3 mở được summary và chi tiết attempt của Demo Student.
- Browser: Student Course 5/Object 10 dùng `Space`, sau đó phím `3`; thẻ chuyển sang thẻ 2 và review được lưu qua FSRS thật, vẫn tồn tại sau reload.

## 5. Giới hạn còn lại

- Chưa có export CSV/PDF, biểu đồ phân phối điểm nâng cao hoặc báo cáo tổng hợp nhiều Quiz.
- Chưa có leaderboard/streak/calendar heatmap và chưa tối ưu tham số FSRS từ dữ liệu người học của FLTS.
- Flashcard Test hiện có multiple choice và true/false; chưa có matching, typed answer, audio/image hoặc speech.

## 6. Bảo trì giao diện và tải tài liệu — 19/10/2026

- Sửa kiểu trả về của `DocumentController::download()` từ `BinaryFileResponse` sang `StreamedResponse`, đúng với response thực tế của `Storage::download()`. PHPUnit kiểm tra cả quyền truy cập và tên file tải xuống.
- Tối ưu Flashcard Test: cô lập radio khỏi CSS input toàn cục, hiển thị lựa chọn A/B/C/D, trạng thái chọn/đúng/sai, nội dung dài và KaTeX responsive.
- Số câu mặc định được giới hạn theo số thẻ thực tế; bộ dưới 3 thẻ không thể khởi tạo bài kiểm tra và có thông báo rõ ràng.
- Đã kiểm tra trực tiếp trên Course 5: tài liệu `/api/courses/5/documents/2/download` trả thành công, UI hiện thông báo bắt đầu tải; bài Test của Flashcard 9 hiển thị đúng 5 câu và không còn radio bị kéo giãn.
- Không có đồng bộ offline/multi-device conflict resolution; tiến độ cần kết nối server.
- Automated test đã chứng minh deadline backend; bộ dữ liệu live hiện tại không có Quiz published đặt time limit để quay browser evidence countdown mà không sửa dữ liệu demo.
- PB32 Regenerate, restore learning-object version và export Mindmap/Slide vẫn chưa triển khai.

## 7. Ưu tiên 1 — đơn giản hóa cấu hình sinh học liệu — 19/10/2026

- Nhánh triển khai: `codex/learning-object-generation-ux`, tách sau khi nhánh `codex/quiz-results-timed-flashcard-study` được push tại commit `f18465c` để hai PR không bị trộn phạm vi.
- Form Quiz, Flashcard, Mindmap và Slide dùng ba preset phạm vi nguồn: Tập trung, Cân bằng và Mở rộng. `top_k`/`max_pages` vẫn tương thích backend nhưng được đưa vào phần nâng cao.
- `difficulty` có diễn giải riêng theo mục tiêu sư phạm của từng loại học liệu; giá trị wire-format không đổi.
- Số lượng đầu ra có giới hạn động theo preset. Tóm tắt trước khi tạo hiển thị loại học liệu, số lượng, chủ đề, mức độ, phạm vi và số tài liệu nguồn.
- Production build `web` pass (101 modules), PHPUnit **51 tests / 359 assertions**, Pytest **36 passed**, container web được recreate thành công và 8 service vẫn Up. Browser đã xác minh Course 5: Quiz mặc định Cân bằng tối đa 12 câu, chuyển Tập trung còn tối đa 6 câu và `Top K=5`; Flashcard hiển thị đúng mức độ ghi nhớ và giới hạn 12 thẻ ở preset Cân bằng.
- Chưa thay đổi prompt, retrieval algorithm, Gemini quota, Laravel validation hoặc FastAPI contract trong hạng mục này.

## 8. Ưu tiên 2 — kiểm tra nguồn RAG trước khi tạo — 19/10/2026

- Thêm preflight dùng chung cho Quiz, Flashcard, Mindmap và Slide. Nút Tạo chỉ mở khi cấu hình hiện tại có một preview mới và kết quả không phải `insufficient`.
- Laravel endpoint owner-only xác thực selected documents thuộc course và đã `processed`, sau đó gọi FastAPI qua Docker internal network. Provider/internal diagnostics không được trả cho browser.
- FastAPI chỉ tạo embedding cho topic và tìm Chroma; không gọi `gemini-2.5-flash` để sinh nội dung. Kết quả áp dụng cùng giới hạn trang/locator với generation và trả excerpt tối đa 700 ký tự.
- UI hiển thị trạng thái đủ/hạn chế/chưa đủ, khối lượng đề xuất, thống kê nguồn và từng đoạn với document/locator/relevance. Mọi thay đổi ảnh hưởng retrieval đều vô hiệu hóa preview cũ.
- Browser E2E Course 5/topic `quan hệ và hàm`: 10 đoạn, 10 đoạn đủ liên quan, 1 tài liệu, `sufficient`; nút Tạo được mở. Đổi số thẻ 8 thành 9 làm preview biến mất và nút Tạo bị khóa.
- Automated regression: PHPUnit **54/54, 372 assertions**; Pytest **39/39**; Vite production build **101 modules**. Docker giữ nguyên 8 services, không reset volume và Chroma vẫn có **645 vectors**.
- Giới hạn đã ghi nhận: đánh giá capacity là heuristic; current Course 5 vectors không mang source locator nên không thể hiện số trang. Chưa có manual exclude chunk vì generation hiện vẫn retrieve lại từ cấu hình authoritative; không dựng nút loại nguồn nếu backend chưa thể bảo đảm lựa chọn đó được tôn trọng.
