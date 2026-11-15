# 12. Luồng nghiệp vụ

> Đọc code. Các luồng đã được nhóm chạy E2E được ghi riêng ở mục cuối. Lần khảo sát này không chạy lại.

## F1. Đăng ký và đăng nhập

`RegisterView` → `POST /auth/register` → tạo user, gửi `WelcomeMail` (lỗi mail không chặn) → `/login`.
`LoginView` → `authStore.login` → `POST /auth/login` → lưu token → chuyển theo role.
Tải trang: `router.beforeEach` → `authStore.initialize` → `/auth/me`.

## F2. Đặt lại mật khẩu

`PasswordRecoveryView` → `POST /auth/password-reset/request` → lưu hash, gửi mail đồng bộ → người dùng mở `/reset-password?email&token` → `POST /auth/password-reset` → đổi mật khẩu, xóa token, thu hồi phiên trong transaction.

## F3. Tạo khóa học và ghi danh

Lecturer tạo khóa (hook sinh mã `FLTS-XXXXXX`) → chia sẻ mã → Student `POST /courses/join`; hoặc Lecturer tìm và thêm trực tiếp. Có thể đổi mã, đóng ghi danh, hủy ghi danh (giữ lịch sử).

## F4. Xử lý tài liệu

```mermaid
sequenceDiagram
  actor L as Lecturer
  participant V as CourseDetailView
  participant A as Laravel API
  participant DB as MySQL
  participant Q as queue-worker
  participant F as FastAPI
  participant C as Chroma
  participant G as Gemini
  L->>V: Chọn file
  V->>A: POST documents
  A->>DB: uploaded_pending_processing
  L->>V: Xử lý (mặc định 25 trang)
  V->>A: POST processing-runs
  A->>DB: run queued, document processing, job
  A-->>V: 202
  Q->>DB: Lấy job
  Q->>F: POST documents/process (multipart)
  F->>F: Khóa, trích xuất, làm sạch, outline, chunk, checkpoint
  F->>C: Đọc staging đã có
  loop Batch còn thiếu
    F->>G: Embedding
    F->>C: Upsert staging
  end
  F->>C: Upsert active
  F-->>Q: Kết quả
  Q->>DB: Transaction: extraction, sections, chunks, references, processed
  Q->>F: DELETE finalize
  F->>C: Xóa vector cũ, staging
  V->>A: Poll background-tasks
```

**Nhánh lỗi:** job lỗi → `failed()` ghi `PROCESSING_FAILED` → Lecturer retry: Laravel hỏi khóa FastAPI, 409 nếu còn chạy → run mới, tái dùng staging. Ghi MySQL lỗi → xóa vector của run này. Finalize lỗi → giữ `processed`, đánh dấu `ingestion_cleanup_pending`.

## F5. Sinh học liệu

```mermaid
sequenceDiagram
  actor L as Lecturer
  participant V as LearningObjectsView
  participant A as Laravel API
  participant DB as MySQL
  participant W as generation-worker
  participant F as FastAPI
  participant C as Chroma
  participant G as Gemini
  L->>V: Cấu hình, kiểm tra nguồn
  V->>A: POST source-preview
  A->>F: retrieval/source-preview
  F->>G: Embedding truy vấn (topic)
  F->>C: Truy vấn
  F-->>V: assessment, đoạn trích
  L->>V: Tạo
  V->>A: POST quizzes|flashcards|mindmaps|slides + request_id
  A->>DB: LearningObject draft, GenerationRun queued, job
  A-->>V: 202
  W->>F: generate (timeout 120 hoặc 1.500 giây)
  alt topic
    F->>C: search_collection
    F->>G: Sinh JSON có citation_indexes
  else whole_document
    F->>C: Đọc mọi chunk
    F->>G: Map theo batch (có cache)
    F->>G: Sinh từ outline (Mindmap có reduce)
  end
  F->>F: Kiểm định, sửa tối đa 1 lần, ánh xạ citation
  F-->>W: Payload
  W->>DB: Version mới, completed
  V->>A: Poll 3,5 giây
```

## F6. Duyệt và xuất bản

| Hành động | Điều kiện | Kết quả |
|---|---|---|
| Sửa | `draft` hoặc có version chưa publish | Version `edited` |
| Regenerate | Không archived, không có run đang chạy | Run mới, version `generated` |
| Retry | Run cuối failed và chưa có nội dung | Run mới |
| Restore | Không archived | Version `restored` |
| Publish | Theo loại, xem dưới | `published_version_id` trỏ version mới nhất |
| Archive | Chưa archived | Một chiều |
| Xóa | Không điều kiện | CASCADE |

Điều kiện publish:

- **Quiz:** ≥3 câu; mỗi câu 4 lựa chọn, đúng 1 đáp án, có giải thích và citation.
- **Flashcard:** ≥3 thẻ; có front, back, citation.
- **Mindmap:** ≥2 nhánh chính; mọi nút có nhãn và citation.
- **Slide:** ≥5 slide; có tiêu đề, ≥3 ý, speaker notes, citation.

## F7. Làm Quiz

`StudentCourseView` → `QuizAttemptView`: lịch sử + event mở → `start` (tạo hoặc tiếp tục, có `expires_at`) → tự lưu 300 ms → `submit` → điểm, giải thích, citation; event `quiz_completed` → làm lại không giới hạn. Hết giờ: client tự nộp; server chỉ chấm bản nháp.

## F8. Học Flashcard

`StudentFlashcardView` 6 tab: Tổng quan, Flashcards, Ôn tập, Học, Kiểm tra, Tiến độ.

- Ôn tập, Học: `startSession` → xem thẻ → `review(rating)` → `FsrsService` → FastAPI → lưu; đủ thẻ thì phiên hoàn thành, ghi event.
- Kiểm tra: `startTest` → câu hỏi từ snapshot → tự lưu → `submitTest`; không đổi lịch FSRS.

## F9. Xem Mindmap, Slide

Mở → event `learning_object_opened` → xem → bấm hoàn thành → event `mindmap_completed` hoặc `slide_completed`.

## F10. Analytics và tiến độ

| Nguồn dữ liệu | Giảng viên | Sinh viên |
|---|---|---|
| `learning_events` | ✓ (định nghĩa hoàn thành) | ✓ |
| `quiz_attempts` | ✓ | ✓ (cũng tính hoàn thành) |
| Phiên, test Flashcard | Hiện số; không tính hoàn thành | ✓ (cũng tính hoàn thành) |
| `flashcard_progress` | | ✓ |

Hai bên có **định nghĩa hoàn thành khác nhau** (R32).

## F11. Quản trị

Admin: Dashboard → danh sách tài khoản → chi tiết, tác động → đổi role/trạng thái → audit, thu hồi token. Lịch sử: `AdminAuditLogView`.

## F12. Xóa khóa học

Lecturer nhập đúng mã → kiểm tra tác vụ → xóa vector → xóa file → xóa DB trong transaction.

## Bằng chứng chạy thật do tài liệu nhóm ghi nhận

| Luồng | Ngày | Nguồn |
|---|---|---|
| Xử lý PDF thật | 05/10 | `SPRINT_2_E2E_EVIDENCE.md` |
| DOCX thật | Đã xóa dữ liệu, chưa có bằng chứng lại | như trên |
| Quiz end-to-end, Student làm bài | 06/10 | `SPRINT_3_EXECUTION_STATUS.md` |
| Flashcard | 16/10 | `SPRINT_4_PHASE1_EVIDENCE.md` |
| Mindmap, Slide | 16/10 | `SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md` |
| FSRS review | 17/10 | `LEARNING_EXPERIENCE_STATUS_2026-10-17.md` |
| Analytics, Admin, tiến độ | 20–21/10 | Tài liệu `*_STATUS` |
| Mindmap toàn tài liệu với Gemini | 23/10 | `LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md` |
| Regenerate với Gemini thật | **Tài liệu ghi chưa chạy** | `PRIORITY_3_4_EXECUTION_STATUS.md` §4 |
| Toàn tài liệu Quiz, Flashcard, Slide với Gemini | Chưa thấy bằng chứng | |
| Sau refactor ai-service (04/11) | Smoke test `/health`, 401, 61 Pytest | `SESSION_HANDOVER.md` phiên 02 |
