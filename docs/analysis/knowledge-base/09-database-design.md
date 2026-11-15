# 09. Thiết kế cơ sở dữ liệu

> Nguồn: đọc toàn bộ 31 migration. Đây là schema **suy ra từ migration**; chưa đối chiếu với MySQL đang chạy. Mọi bảng có `id` tự tăng; đa số có `created_at`, `updated_at` (trừ `password_reset_tokens`, `jobs`, `failed_jobs`).

## 1. Danh sách 26 bảng

### Danh tính và quản trị

**`users`**: `name`, `email` UNIQUE, `password`, `role` ENUM(admin, lecturer, student), `account_status` ENUM(active, suspended) mặc định active, `api_token_hash` VARCHAR(64) NULL UNIQUE.

**`password_reset_tokens`**: `email` PK, `token` VARCHAR(64), `expires_at`, `created_at`.

**`admin_audit_logs`**: `admin_id` → users (SET NULL), `target_user_id` → users (SET NULL), `action` VARCHAR(64) INDEX, `before_values` JSON, `after_values` JSON, `ip_address`, `user_agent`. Index (`target_user_id`, `created_at`), (`admin_id`, `created_at`).

### Khóa học

**`courses`**: `lecturer_id` → users (CASCADE), `name`, `code` VARCHAR(50), `enrollment_code` VARCHAR(16) NULL UNIQUE, `is_enrollment_open` mặc định true, `description`. `code` **không** unique.

**`course_enrollments`**: `course_id` → courses (CASCADE), `student_id` → users (CASCADE). UNIQUE (`course_id`, `student_id`).

### Tài liệu và RAG

**`teaching_documents`**: `course_id` (CASCADE), `uploaded_by` → users (CASCADE), `original_name`, `stored_path`, `mime_type`, `extension`, `size_bytes`, `processing_status` ENUM(uploaded_pending_processing, processing, processed, failed), `processing_error`, `latest_processing_run_id` → runs (SET NULL), `processed_at`.

**`document_processing_runs`**: `teaching_document_id` (CASCADE), `requested_by` → users (CASCADE), `attempt_number`, `status` VARCHAR(32) INDEX, `stage` VARCHAR(48), `pipeline_config` JSON, `error_detail` JSON, `started_at`, `finished_at`. UNIQUE (`teaching_document_id`, `attempt_number`).

**`document_extractions`**: `document_processing_run_id` UNIQUE (CASCADE), `normalized_text` LONGTEXT, `character_count`, `page_count`, `metadata` JSON.

**`document_sections`**: `document_processing_run_id` (CASCADE), `parent_id` → self (CASCADE), `section_key`, `level`, `order_index`, `title`, `normalized_title`, `source_locator`, `page_start`, `page_end`, `detection_source`, `confidence` DECIMAL(4,3). UNIQUE (run, `section_key`); INDEX (run, `order_index`).

**`document_chunks`**: `document_processing_run_id` (CASCADE), `document_section_id` → sections (SET NULL), `chunk_index`, `content` LONGTEXT, `source_locator`, `source_start`, `source_end`, `page_start`, `page_end`, `section_title`, `heading_path` JSON, `chunking_strategy`, `token_estimate`, `content_hash`. UNIQUE (run, `chunk_index`).

**`document_vector_references`**: `document_chunk_id` (CASCADE), `provider` mặc định chromadb, `embedding_model`, `collection`, `vector_id` UNIQUE, `dimensions` mặc định 768.

### Học liệu

**`learning_objects`**: `course_id` (CASCADE), `type` ENUM(quiz, flashcard, mindmap, slide), `title`, `description`, `status` ENUM(draft, published, archived) INDEX, `created_by` → users (CASCADE), `published_at`, `published_version_id` → versions (SET NULL).

**`learning_object_versions`**: `learning_object_id` (CASCADE), `version_number`, `title`, `description`, `content_payload` JSON, `generation_params` JSON, `change_type` VARCHAR(24) mặc định generated, `created_by` → users (CASCADE). UNIQUE (object, `version_number`).

**`learning_object_generation_runs`**: `learning_object_id` (CASCADE), `request_id` UUID UNIQUE, `attempt_number`, `status` VARCHAR(24) INDEX, `generation_params` JSON, `error_code`, `error_message`, `started_at`, `finished_at`. UNIQUE (object, `attempt_number`).

### Quiz

**`quizzes`**: `learning_object_id` (CASCADE) INDEX (bỏ UNIQUE ở migration 27), `learning_object_version_id` → versions (SET NULL) UNIQUE, `time_limit_minutes`, `passing_score` mặc định 60, `total_questions`.

**`quiz_questions`**: `quiz_id` (CASCADE), `question_index`, `question_text`, `question_type` ENUM(single_choice), `explanation`, `citations` JSON. UNIQUE (quiz, index).

**`quiz_options`**: `quiz_question_id` (CASCADE), `option_index`, `option_text`, `is_correct`. UNIQUE (question, index).

**`quiz_attempts`**: `quiz_id` (CASCADE), `student_id` → users (CASCADE), `attempt_number`, `score` DECIMAL(5,2), `total_correct`, `started_at`, `expires_at`, `draft_answers` JSON, `submitted_at`, `auto_submitted`, `status` ENUM(in_progress, completed) INDEX. UNIQUE (quiz, student, attempt).

**`quiz_attempt_answers`**: `quiz_attempt_id` (CASCADE), `quiz_question_id` (CASCADE), `selected_option_id` → options (SET NULL), `is_correct`. UNIQUE (attempt, question).

### Flashcard

**`flashcard_progress`**: `student_id` (CASCADE), `learning_object_id` (CASCADE), `card_uuid`, `content_hash`, `fsrs_card` JSON, `state` INDEX, `due_at` INDEX, `last_review_at`, `stability`, `difficulty`, `retrievability`, `reps`, `lapses`, `is_starred`. UNIQUE (student, object, card).

**`flashcard_study_sessions`**: `student_id`, `learning_object_id` (CASCADE), `mode` ENUM(browse, review, learn, test), `total_items`, `completed_items`, `started_at`, `completed_at`.

**`flashcard_review_logs`**: `flashcard_progress_id` (CASCADE), `study_session_id` (SET NULL), `request_id` UUID UNIQUE, `rating`, `previous_state` JSON, `next_state` JSON, `review_duration_ms`, `reviewed_at`.

**`flashcard_test_attempts`**: `student_id`, `learning_object_id` (CASCADE), `settings` JSON, `question_snapshot` JSON, `draft_answers` JSON, `answers` JSON, `score`, `correct_count`, `status` INDEX, `started_at`, `expires_at`, `submitted_at`, `auto_submitted`.

### Phân tích

**`learning_events`**: `user_id` (CASCADE), `course_id` (CASCADE), `learning_object_id` (SET NULL), `event_type`, `request_id` UUID NULL UNIQUE, `metadata` JSON, `occurred_at`. Index (course, occurred_at), (object, type), (user, type).

### Hàng đợi

**`jobs`**, **`failed_jobs`**: schema chuẩn Laravel.

## 2. Quan hệ chính

```mermaid
erDiagram
  users ||--o{ courses : "lecturer_id"
  users }o--o{ courses : "course_enrollments"
  courses ||--o{ teaching_documents : ""
  teaching_documents ||--o{ document_processing_runs : ""
  document_processing_runs ||--o| document_extractions : ""
  document_processing_runs ||--o{ document_sections : ""
  document_processing_runs ||--o{ document_chunks : ""
  document_sections ||--o{ document_chunks : ""
  document_chunks ||--o| document_vector_references : ""
  courses ||--o{ learning_objects : ""
  learning_objects ||--o{ learning_object_versions : ""
  learning_objects ||--o{ learning_object_generation_runs : ""
  learning_object_versions ||--o| quizzes : ""
  learning_objects ||--o{ quizzes : ""
  quizzes ||--o{ quiz_questions : ""
  quiz_questions ||--o{ quiz_options : ""
  quizzes ||--o{ quiz_attempts : ""
  quiz_attempts ||--o{ quiz_attempt_answers : ""
  learning_objects ||--o{ flashcard_progress : ""
  flashcard_progress ||--o{ flashcard_review_logs : ""
  learning_objects ||--o{ flashcard_study_sessions : ""
  learning_objects ||--o{ flashcard_test_attempts : ""
  learning_objects ||--o{ learning_events : ""
  users ||--o{ admin_audit_logs : ""
```

## 3. Mô hình dữ liệu đặc thù

- **Nội dung đa hình JSON** trong `content_payload`: `{cards}`, `{root, markdown}`, `{slides}`, và với Quiz là snapshot `{time_limit_minutes, passing_score, questions}`.
- **Quiz hai dạng:** snapshot trong version, và dạng chuẩn hóa được materialize để gắn bài làm.
- **Con trỏ:** `published_version_id`, `latest_processing_run_id` có khóa ngoại vòng với bảng con.
- **Tính lại được:** điểm mới nhất và cao nhất tính từ `quiz_attempts`, không lưu riêng.

## 4. Mẫu truy cập dữ liệu

- Toàn bộ qua Eloquent; `DB::table` cho đếm và migration.
- Transaction và `lockForUpdate` ở job, `ProcessTeachingDocument::persistResult`, publish, cập nhật admin, review Flashcard.
- Idempotency bằng UUID: `learning_object_generation_runs.request_id`, `flashcard_review_logs.request_id`, `learning_events.request_id`.
- `LearningAnalyticsController`, `StudentProgressController` nạp nhiều dòng rồi tính trong PHP.

## 5. Tính toàn vẹn và lưu ý

| Vấn đề | Chi tiết | Bằng chứng |
|---|---|---|
| Xóa Lecturer xóa hàng loạt | `courses.lecturer_id` CASCADE; hiện không có API xóa user | migration 000002 |
| Xóa học liệu mất bài làm | CASCADE tới Quiz, câu hỏi, bài làm, tiến độ | migrations |
| Không có khóa ngoại Chroma | `vector_id` chỉ là chuỗi; nhất quán do ứng dụng | `document_vector_references` |
| `document_chunks` lưu trùng nội dung với Chroma | Cả `normalized_text` lẫn chunk | migrations 9, 10 |
| Dữ liệu run cũ vẫn giữ | Mỗi lần xử lý lại thêm extraction, chunk mới; không dọn | `ProcessTeachingDocument` |
| Nguồn trong citation là JSON | Không ràng buộc tới `document_vector_references`; sau xử lý lại, `vector_id` có thể không còn | `quiz_questions.citations` |
| `courses.code` không unique | Hai khóa có thể trùng mã | migration 000002 |
| Default lịch sử `text-embedding-004` | Migration 13 đặt mặc định cũ; code luôn ghi đè | migration 000013 |
| Test chạy SQLite, production MySQL | Hành vi `enum`, khóa dòng có thể khác | `CreatesApplication.php` |

## 6. Thứ tự migration

`000001` users → `000002` courses → `000003` enrollments → `000004` documents → `000005` account_status → `000006` reset tokens → `000007` jobs → `000008–13` RAG → `000014–21` Quiz, học liệu → `000022` mã tham gia → `000023` mở rộng type → `000024` giờ Quiz → `000025–26` Flashcard → `000027` publish metadata, có backfill → `000028` events → `000029` audit → `000030` metadata chunk → `000031` sections.

## 7. Dữ liệu ngoài MySQL

| Kho | Cấu trúc |
|---|---|
| Chroma active `flts_document_chunks` | ID `{document}:{run}:{chunk}`; không gian cosine; metadata: `course_id`, `document_id`, `document_name`, `source_locator`, `source_start`, `source_end`, `page_start`, `page_end`, `section_title`, `section_key`, `heading_path`, `chunking_strategy`, `content_hash`, `chunk_index`, `mime_type`, `processing_run_id`, `checkpoint_id` |
| Chroma staging `..._staging` | ID `stage:{document}:{checkpoint[:20]}:{chunk}` |
| SQLite `/data/hierarchical-cache.sqlite3` | `generation_cache(cache_key, payload_json, created_at)` |
| File | `storage/app/documents/{course_id}/{uuid}.{ext}` |

Số vector thực tế: tài liệu ghi 1.736 active (04/11). `UNKNOWN` ở thời điểm đọc.
