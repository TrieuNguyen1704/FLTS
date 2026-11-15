# 18. Rủi ro kỹ thuật

> Mức xác minh: **Đọc code** nếu không ghi khác. Chỉ R29 được chạy thử riêng. **Tiền đề** là điều kiện để rủi ro xảy ra. Mã R1–R28 giữ nguyên từ `PROJECT_ANALYSIS.md` để truy vết, R29 trở đi là mới.

## Mức Cao

| # | Rủi ro | Bằng chứng | Hậu quả, tiền đề |
|---|---|---|---|
| R29 | **Làm sạch văn bản phá hỏng tiếng Việt viết hoa.** `CHÍNH` → `CH ⊆ NH`, `THÌ` → `TH ⊂` | `rag_pipeline.clean_text`, `MathText.vue`. **Đã kiểm chứng** bằng regex | Ảnh hưởng heading, chunk, embedding, prompt, nội dung sinh ra. Nặng với giáo trình có tiêu đề in hoa. Dữ liệu đã xử lý cần xử lý lại sau khi sửa, tốn quota |
| R1 | Tài khoản demo gồm Admin được seed mỗi lần khởi động; mật khẩu trong mã frontend và tài liệu | `backend/Dockerfile:21`, `LoginView.vue:15` | Tiền đề: triển khai ra ngoài |
| R2 | `APP_KEY` ghi cứng; `APP_DEBUG=true` | `docker-compose.yml:24-25` | Tiền đề: dùng cấu hình này khi triển khai |
| R3 | MySQL, FastAPI, Chroma publish ra host; mật khẩu mặc định; Chroma không xác thực | `docker-compose.yml:7-10`, `:86`, `:155` | Tiền đề: mạng dùng chung. Bỏ qua phân quyền Laravel |
| R4 | Không có rate limit; ai cũng đăng ký được Lecturer | `routes/api.php`, `@register` | Dò mật khẩu, mã tham gia; tiêu tốn quota Gemini |
| R5 | Gói đánh giá nghiên cứu chưa có | `02-business-requirements.md` | PB40–42 đến hạn 19/11/2026 |

## Mức Trung bình

| # | Rủi ro | Bằng chứng | Hậu quả |
|---|---|---|---|
| R6 | Lộ metadata bản nháp cho Student (`versions`, `has_unpublished_changes`, `generation`, số mục) | `LearningObjectController.php:477-491`, `:510-515` | Vi phạm một phần nguyên tắc; không lộ nội dung câu hỏi |
| R7 | Regenerate Quiz mất `time_limit_minutes`, `passing_score` | `GenerateQuizLearningObject.php:83`, `:143-144` | Mất giới hạn thời gian sau khi tạo lại và publish |
| R8 | Citation Quiz, Flashcard do client gửi khi sửa | `LearningObjectController.php:310-314`, `:563-567` | Citation có thể không có thật |
| R9 | `pipeline_config` ghi cố định `paragraph-window-v1`; không lưu `target_words`, `overlap_words` | `DocumentProcessingController.php:122-123` | Ảnh hưởng tái lập nghiên cứu (US-33, US-42) |
| R10 | Chunk lân cận chiếm Top-K, điểm cố định 0,5 tính là usable | `retrieval.search_collection`, `build_source_preview` | Top-K khác nghĩa thường; preview lạc quan; cần rõ trước khi đo metric |
| R11 | Truy xuất topic không lọc run mới nhất | `retrieval.search_collection` | Tiền đề: finalize lỗi hoặc đang chuyển tiếp |
| R12 | `retry_after` 240 giây nhỏ hơn timeout job | `config/queue.php:13` | Tiền đề: nhiều worker một queue |
| R13 | Khóa trong tiến trình; `artisan serve`; cấu trúc một tiến trình | `ingestion.py`, `backend/Dockerfile:21` | Không mở rộng ngang được |
| R14 | Token không hết hạn, `localStorage`, một phiên | `AuthenticateToken`, `stores/auth.js` | Tài liệu đã ghi nhận là giới hạn demo |
| R15 | CI không chạy Pytest; không có test frontend, E2E, lint | `ci.yml` | |
| R16 | Phụ thuộc Gemini free tier; đã đổi model nhiều lần | `PROJECT_CONTEXT` §48 | Rủi ro demo và thí nghiệm |
| R17 | Xóa học liệu không chặn ở backend | `LearningObjectController.php:405-415` | Mất điểm sinh viên; UI có xác nhận |
| R18 | Dữ liệu nhạy cảm ngoài email vẫn gửi Gemini | `clean_text`, `ingestion` | Cần chính sách theo Proposal §8.3 |
| R30 | **Regenerate toàn tài liệu cùng tham số trả lại đúng bản cache**; không có cách bỏ qua | `grounding.structured_generation_cache_key` | Giảng viên tưởng đã sinh mới |
| R31 | **Retry Mindmap, Slide trong Task Center không gọi API nhưng báo thành công** | `stores/backgroundTasks.js`, `retryTask` | Người dùng bị báo sai |
| R32 | **Bài Quiz, test tự chốt không ghi event; analytics và tiến độ định nghĩa hoàn thành khác nhau** | `QuizAttemptController` (`start`, `saveDraft`, `history`), `FlashcardStudyController`, hai controller báo cáo | Số liệu giảng viên có thể thấp hơn thực tế |
| R33 | **Mặc định xử lý 25 trang đầu, nhãn "Khuyên dùng"** | `CourseDetailView.vue:236` | Tài liệu bị phủ một phần; "toàn tài liệu" gây hiểu nhầm; UI còn nhãn "Demo" |
| R34 | **Regenerate Flashcard đổi `card_uuid`**, tiến độ cũ không nối sang | `GenerateFlashcardLearningObject` | Mất tiến độ FSRS hiển thị sau khi publish bản mới |
| R36 | **Grounding chỉ kiểm tra chỉ số citation hợp lệ**, không kiểm tra nội dung có được nguồn hỗ trợ không | `grounded_citation_validator` | Nội dung sai vẫn có citation "hợp lệ"; cần đo trong nghiên cứu; giảng viên là chốt cuối |
| R37 | Nội dung tài liệu đưa thẳng vào prompt, không thấy biện pháp chống prompt injection | `generators/*` | Suy luận từ code, chưa thử; rủi ro thấp vì nguồn do giảng viên tải lên |
| R39 | Test chạy SQLite, production MySQL | `CreatesApplication.php` | Migration, khóa dòng, enum chưa kiểm chứng tự động |
| R43 | **Prompt luôn yêu cầu tiếng Việt**, trái Proposal §8.2 về giữ ngôn ngữ tài liệu | `generators/*` | Tài liệu tiếng Anh bị dịch |

## Mức Thấp

| # | Rủi ro | Bằng chứng |
|---|---|---|
| R19 | Run `queued` không tính active; nhãn stage không khớp | `BackgroundTaskController.php:29`, `:33` |
| R20 | Thông báo lỗi xóa khóa ghi "chưa thay đổi" dù vector đã xóa | `CourseController@destroy` |
| R21 | Lỗi SMTP khi đặt lại mật khẩu có thể lộ tài khoản | `AuthController@requestPasswordReset` |
| R22 | `depth` tối đa 5 khi tạo, 4 khi regenerate | `LearningObjectController.php:215`, `:628` |
| R23 | `enrollment_code` trả cho Student | `Course.php` |
| R24 | `vector_id` trong citation cũ có thể không còn | `ingestion.py` |
| R25 | Image frontend không dùng lockfile; thiếu `.dockerignore` | `frontend/Dockerfile:3-4` |
| R26 | Không có `.gitattributes`; từng có 218 file CRLF | Quan sát 04/11 |
| R27 | File lớn; kiểm tra quyền và job lặp | `CourseDetailView.vue`, `LearningObjectController.php` |
| R28 | Thông tin liên hệ cá nhân trong file commit | `PROJECT_CONTEXT.md` §3 |
| R35 | Không xử lý 401 toàn cục ở frontend | `services/api.js` |
| R38 | Cache SQLite không có TTL, không dọn | `grounding.py` |
| R40 | Phân loại lỗi provider dựa trên chuỗi | `gemini.is_rate_limited` |
| R41 | Analytics nạp toàn bộ dữ liệu khóa vào bộ nhớ | `LearningAnalyticsController` |
| R42 | Lỗi Chroma khi lấy chunk lân cận không được bọc, thành 500 | `retrieval.search_collection` |

## Ghi chú về tính nghiêm trọng

- Xếp hạng là đánh giá của đợt khảo sát. Nhóm nên xem lại theo mục tiêu demo hay triển khai thật.
- R1–R4 chấp nhận được ở local, trở thành nghiêm trọng khi có truy cập từ ngoài.
- R29, R7, R31, R32 là lỗi hành vi có thể sửa nhỏ; **không sửa trong đợt này** theo quy tắc của người dùng.
