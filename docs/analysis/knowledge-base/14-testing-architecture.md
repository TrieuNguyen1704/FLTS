# 14. Kiến trúc kiểm thử

> Mức đọc: **tên và phạm vi toàn bộ test**; đọc đầy đủ `LearningObjectVersionAnalyticsApiTest` một phần, `test_resumable_ingestion`, `test_whole_document_*` phần đầu. **Không chạy test.** Kết quả "pass" trong tài liệu nhóm: PHPUnit 67 tests, 501 assertions (23/10); Pytest 61 passed (04/11).

## 1. Tổng quan

| Bộ | Công cụ | File | Test (đếm tĩnh) | Loại | Môi trường |
|---|---|---|---|---|---|
| Backend | PHPUnit 11 | 12 | 67 | Feature qua HTTP | SQLite in-memory; `Http::fake`, `Queue::fake`, `Mail::fake`, `Storage::fake` |
| AI | Pytest 8 | 10 | 61 | Unit + TestClient; một phần cần Chroma | Gemini giả lập bằng monkeypatch |
| Frontend | Không có | 0 | 0 | | |
| E2E tự động | Không có | 0 | 0 | Tài liệu ghi chạy tay trên trình duyệt | |

`CreatesApplication.php` ép SQLite để test không xóa CSDL demo (sau sự cố ghi trong `DEMO_2026-09-28.md`). Repo không có thư mục `tests/Unit` cho backend. Không có báo cáo coverage theo dòng; không đo được bằng đọc tĩnh.

## 2. PHPUnit theo module

| File | Test | Bao phủ |
|---|---|---|
| `SprintOneApiTest` | 7 | Đăng ký, đăng nhập/xuất, đặt lại mật khẩu (hết hạn, một lần), admin, suspend, phân quyền khóa, upload |
| `SprintTwoRagApiTest` | 10 | Queue run, không phải chủ, retry, khóa FastAPI, persist kết quả, job fail, chặn xóa, lỗi an toàn, 429 |
| `SprintThreeQuizApiTest` | 11 | Idempotent, persist, phân quyền, sửa thành version, ẩn đáp án, nộp bài, option chéo, lỗi an toàn, retry, xóa |
| `SprintThreeEnrollmentAndTasksTest` | 5 | Danh sách SV, tìm kiếm, ghi danh/hủy, tổng hợp tác vụ, mã tham gia |
| `SprintFourFlashcardApiTest` | 6 | Sinh, persist, phân quyền, sửa/publish, lỗi, URL tác vụ |
| `SprintFourMindmapSlideApiTest` | 7 | Sinh, persist, lỗi grounding, toàn tài liệu, sửa/publish, ẩn speaker notes, URL tác vụ |
| `LearningExperienceApiTest` | 4 | Deadline Quiz, báo cáo, FSRS idempotent, test không đổi FSRS |
| `LearningObjectVersionAnalyticsApiTest` | 4 | Regenerate không thay bản published, restore, publish, event idempotent, drill-down |
| `LearningObjectSourcePreviewApiTest` | 3 | Preview, tài liệu sai, lỗi an toàn |
| `CourseDeletionApiTest` | 4 | Xóa đầy đủ, mã sai, đang chạy, Chroma lỗi |
| `StudentProgressApiTest` | 3 | Chỉ dữ liệu published, trạng thái, RBAC |
| `AdminControlCenterApiTest` | 3 | Chỉ admin, số liệu thật, audit và thu hồi token |

## 3. Pytest theo module

| File | Test | Bao phủ |
|---|---|---|
| `test_rag_pipeline.py` | 14 | `clean_text`, chunking, locator, DOC, PDF, `max_pages`, PDF rỗng/hỏng, DOCX, outline |
| `test_chroma_integration.py` | 9 | Token, không chặn health, chạy song song, backoff, batch, 429, ẩn chẩn đoán, **vòng đời Chroma thật** |
| `test_resumable_ingestion.py` | 2 | Tiếp tục từ staging, dọn dẹp (collection trong bộ nhớ) |
| `test_quiz_generation.py` | 3 | Ánh xạ citation, citation sai, tham số |
| `test_flashcard_generation.py` | 4 | Citation, `max_pages`, trùng, tham số |
| `test_mindmap_generation.py` | 18 | Citation, độ sâu, map-reduce, repair, cache nhiễm, retry 5xx, path → cây, outline, quality |
| `test_slide_generation.py` | 3 | Citation, số lượng, tham số |
| `test_whole_document_learning_objects.py` | 2 | Quiz, Flashcard, Slide toàn tài liệu |
| `test_source_preview.py` | 3 | Giới hạn trang, không đủ nguồn, token |
| `test_fsrs_schedule.py` | 3 | Token, kết quả, rating sai |

`test_chroma_integration` có `test_process_retrieve_filter_and_delete_use_real_chromadb`; nó cần Chroma (cấu hình chưa đọc hết). CI không chạy bộ này.

## 4. Coverage theo khu vực (định tính)

| Khu vực | Mức | Ghi chú |
|---|---|---|
| Phân quyền tài nguyên | Khá | Nhiều test 403 |
| Quy trình Quiz | Khá | |
| Cache, grounding, Mindmap | Khá | |
| Ingestion, checkpoint | Trung bình | Provider giả lập |
| Flashcard học, test | Thấp–trung bình | 2 test chính |
| Analytics, tiến độ | Thấp–trung bình | |
| Giao diện | **Không có** | |
| Gemini thật, chất lượng nội dung | **Không có tự động** | |
| MySQL thật | **Không có tự động** | Test dùng SQLite |
| Hiệu năng, tải | **Không có** | |
| Bảo mật | Một phần qua RBAC | Không có test rate limit vì không có tính năng |

## 5. Kịch bản còn thiếu (đề xuất)

**Liên quan lỗi đã phát hiện**

| Rủi ro | Kịch bản |
|---|---|
| R29 | `clean_text` giữ nguyên `CHÍNH TRỊ`, `TÍNH TOÁN`; tương tự `MathText` |
| R6 | Student gọi `GET LO/{id}` khi có version nháp: không thấy tiêu đề nháp, `versions`, số thẻ của bản nháp |
| R7 | Regenerate Quiz giữ `time_limit_minutes`, `passing_score` |
| R30 | Regenerate toàn tài liệu thực sự sinh mới |
| R31 | Retry Mindmap, Slide từ Task Center gọi đúng API |
| R32 | Bài tự chốt tạo event và khớp giữa analytics, tiến độ |
| R34 | Quy tắc giữ tiến độ FSRS sau regenerate |

**Nghiệp vụ**

- Hết phiên giữa chừng (401) trên giao diện.
- Xóa học liệu đang sinh; xóa tài liệu đã được citation.
- Student bị hủy ghi danh khi đang làm bài.
- Hai request `start` đồng thời (race `attempt_number`).
- Xử lý lại tài liệu: citation cũ, vector cũ.
- `archived` có version chưa publish.

**Phi chức năng**

- Migration trên MySQL thật, gồm backfill 000027.
- Mất Chroma, Gemini trong từng bước.
- Worker chết giữa job: trạng thái có tự thoát `processing` không.
- File gần 10 MB, tài liệu nhiều chunk; thời gian xử lý.
- Tương thích 4 trình duyệt (Proposal §4.3).

**Nghiên cứu:** chất lượng truy xuất, grounding, độ phủ theo US-41.
