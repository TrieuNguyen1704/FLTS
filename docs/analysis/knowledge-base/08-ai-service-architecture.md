# 08. Kiến trúc AI Service (FastAPI)

> Mốc: `201e37e`. Đã đọc toàn bộ `ai-service/main.py`, `rag_pipeline.py`, `app/**`. Chất lượng nội dung sinh ra và hành vi với Gemini thật **chưa được kiểm chứng trong đợt khảo sát này**; số liệu E2E chỉ do tài liệu nhóm ghi lại.

## 1. Vai trò và ranh giới

- Dịch vụ nội bộ; chỉ Laravel gọi, xác thực bằng `AI_SERVICE_TOKEN` (`app/security.py`). Thiếu cấu hình thì từ chối mọi request (fail closed).
- **Không truy cập MySQL**, không biết user hay quyền. `course_id` và `document_ids` do Laravel đảm bảo.
- Một tiến trình Uvicorn (`ai-service/Dockerfile`), các endpoint sinh học liệu là `def` đồng bộ, chạy trong threadpool của Starlette.

## 2. Phân lớp

```text
main.py → routers (mỏng) → generators (prompt, kiểm định theo loại) → services (gemini, vector_store, retrieval, grounding, ingestion, citations, fsrs)
                         → rag_pipeline.py (hàm thuần: trích xuất, làm sạch, outline, chunking)
schemas: Pydantic cho request, bản nháp Gemini (Draft), response (Output/Payload)
```

Quy ước (`app/__init__.py`): gọi chéo qua đối tượng module (`gemini.embed(...)`, `config.X`) để test `monkeypatch` một chỗ.

## 3. Cấu hình (`app/config.py`)

| Biến | Mặc định | Có trong `.env.example` và Compose |
|---|---|---|
| `CHROMA_COLLECTION` | `flts_document_chunks` | Có |
| `CHROMA_STAGING_COLLECTION` | `{collection}_staging` | Có |
| `GEMINI_EMBEDDING_MODEL` | `gemini-embedding-2` | Có |
| `GEMINI_GENERATION_MODEL` | `gemini-3.5-flash-lite` | Có |
| `GEMINI_EMBEDDING_BATCH_SIZE` | 40 | Có |
| `GEMINI_EMBEDDING_MAX_RETRIES` | 4 | Có |
| `GEMINI_EMBEDDING_RETRY_BASE_SECONDS` | 5 | Có |
| `GEMINI_EMBEDDING_RETRY_MAX_SECONDS` | 60 | Có |
| `GEMINI_QUERY_MAX_RETRIES` | 1 | Có |
| `GEMINI_GENERATION_MAX_RETRIES` | 3 | **Không** |
| `GEMINI_GENERATION_RETRY_BASE_SECONDS` | 3 | **Không** |
| `AI_CACHE_PATH` | `/data/hierarchical-cache.sqlite3` | Compose |
| `HIERARCHICAL_PROMPT_VERSION` | `document-outline-v3` | Hằng trong code |

## 4. Pipeline xử lý tài liệu (`rag_pipeline.py`)

### 4.1. Trích xuất

| Định dạng | Hàm | Thư viện | Marker nguồn | Outline | Lỗi |
|---|---|---|---|---|---|
| PDF | `_extract_pdf` | pypdf | `[Page n]` | Bookmark (`_pdf_native_outline`), confidence 0,98; dưới 2 mục thì suy luận | `PDF_ENCRYPTED`, `PDF_EXTRACTION_FAILED`, `NO_EXTRACTABLE_TEXT` |
| DOCX | `_extract_docx` | python-docx | `[Paragraph n]`, `[Table n]` | Style Heading 1–6 (`_docx_native_outline`); bảng được nối cuối, sau mọi đoạn | `DOCX_EXTRACTION_FAILED`, `NO_EXTRACTABLE_TEXT` |
| DOC | `_extract_doc` | antiword, timeout 30 giây | Không | Chỉ suy luận | `DOC_PARSER_UNAVAILABLE`, `DOC_EXTRACTION_TIMEOUT`, `DOC_EXTRACTION_FAILED` |

`max_pages` chỉ có hiệu lực với PDF. Không có OCR.

### 4.2. Làm sạch (`clean_text`)

NFKC → bỏ NUL → **che email thành `[redacted-email]`** → sửa ký hiệu font Symbol (`È`→∪, `Ç`→∩, `Î`→∈, `Ï`→∉, `Ì`→⊂, `Í`→⊆) khi nằm giữa toán hạng → chuẩn hóa khoảng trắng.

Vì chạy ngay sau trích xuất, email đã được che **trước** khi lưu MySQL, gửi Gemini và lưu Chroma. Chỉ email được che; tên, số điện thoại, mã số thì không. `vector_store.redact_sensitive_text` che thêm một lần khi đọc, giúp dữ liệu cũ.

**Lỗi đã kiểm chứng (R29):** biểu thức sửa ký hiệu khớp cả khi không có khoảng trắng, nên làm hỏng chữ tiếng Việt viết hoa. Chạy riêng đúng các regex này cho kết quả: `KINH TẾ CHÍNH TRỊ` → `KINH TẾ CH ⊆ NH TRỊ`; `THÌ NÓ LÀ` → `TH ⊂ NÓ LÀ`; `CHƯƠNG 1: TÍNH TOÁN` → `CHƯƠNG 1: T ⊆ NH TOÁN`. Vì `clean_text` chạy trước chunking và nhận diện heading, lỗi đi vào MySQL, Chroma và prompt. `frontend/src/components/MathText.vue` có cùng regex nên cũng biến đổi văn bản khi hiển thị. Test hiện có (`test_clean_text_normalizes_legacy_symbol_font_encodings`) chỉ kiểm tra ký hiệu, không có ca tiếng Việt viết hoa.

### 4.3. Outline

`infer_document_outline` nhận diện heading theo: tiền tố `chương|chapter|phần|part|mục|section|bài`, đánh số, hoặc tỉ lệ chữ hoa ≥ 75%, tối đa 18 từ, 160 ký tự. Heading lặp (từ mục lục) lấy lần xuất hiện sau. Confidence 0,72 hoặc 0,58.

`_complete_section_paths` tính `heading_path` và `page_end`.

### 4.4. Chunking (`chunk_text`, `attach_document_sections`)

- Mặc định 420 từ, overlap 60 từ, tách theo câu; câu quá dài thì cắt cứng theo từ.
- Heading không nằm trong nội dung câu nhưng được thêm tiền tố `Section: A > B`.
- `token_estimate` = số từ × 1,3 (ước lượng).
- `content_hash` SHA-256.
- `chunking_strategy`: `sentence-structure-v2`, đổi thành `sentence-outline-v3` khi gắn được vào section; dữ liệu cũ có thể là `paragraph-window-v1`.
- Gắn section: khớp theo tên heading, nếu không thì theo locator.

## 5. Ingestion có checkpoint (`services/ingestion.py`)

1. Khóa `ACTIVE_DOCUMENT_PROCESSING` trong tiến trình; request thứ hai cho cùng document trả 409.
2. Trích xuất, chunk, gắn section.
3. `checkpoint_id` = SHA-256 của `document_id`, model, `max_pages`, danh sách hash chunk.
4. Xóa staging lỗi thời; lấy staging đã có; embed phần còn thiếu theo batch rồi upsert staging.
5. Khi đủ, upsert sang active với ID `{document}:{run}:{chunk}` (bản cũ vẫn tồn tại).
6. Trả kết quả cho Laravel; Laravel commit MySQL rồi gọi finalize (xóa vector cũ và staging của checkpoint).

Bù trừ: Laravel gọi `delete_processing_run_vectors` khi ghi MySQL lỗi.

Lock có khi Laravel ngắt kết nối vì lock nằm trong thread, không nằm trong coroutine của request.

## 6. Gemini (`services/gemini.py`)

- `embed`: batch; `task_type` `RETRIEVAL_DOCUMENT` hoặc `RETRIEVAL_QUERY`; `output_dimensionality=768`; nghỉ 1 giây sau mỗi batch; 429 thì backoff `5→10→20` giây, tôn trọng gợi ý provider, tối đa 60 giây; query chỉ 1 lần; kiểm tra đúng 768 chiều.
- `generate_structured_content`: `response_json_schema` từ Pydantic; retry 3 lần với 5xx (`3s`, `6s`); 429 không retry ở tầng này.
- Phân loại lỗi dựa trên **chuỗi thông điệp** (`'429' in message`, `'503'`, `'INTERNAL'`…).

## 7. Truy xuất (`services/retrieval.py`)

**`search_collection` (topic mode):**

1. Embed truy vấn.
2. Lọc `course_id`, tùy chọn `document_id`.
3. Lấy `min(45, top_k*3)` ứng viên; điểm `1/(1+distance)`.
4. Chọn seed: đa dạng theo section; sau khi đủ `max(2, top_k//2)` seed thì chấp nhận trùng section; tối đa `top_k`.
5. Mở rộng lân cận bán kính 1 (trước, sau).
6. Cắt còn `top_k` theo thứ tự seed. Chunk lân cận không có điểm ngữ nghĩa nhận điểm **0,5**.

Hệ quả: `top_k` đếm cả chunk lân cận, nên số seed thực tế khoảng `top_k/3`. Không lọc run mới nhất.

**Không có re-ranker.** Đa dạng section và mở rộng lân cận là tối ưu context.

**`document_collection_matches` (whole-document):** đọc mọi chunk của tài liệu đã chọn, chỉ giữ run mới nhất, sắp theo document và chunk.

**`source_preview`:** không gọi model sinh. Đánh giá `insufficient` nếu không có kết quả hoặc điểm cao nhất < 0,45; `usable` khi điểm ≥ 0,5; mức liên quan high ≥ 0,7, medium ≥ 0,55. Whole-document luôn `sufficient` nếu có chunk (điểm mẫu = 1,0).

## 8. Grounding và cache (`services/grounding.py`)

| Hàm | Dùng ở | Cache | Sửa citation |
|---|---|---|---|
| `structured_generation_cached` | Lõi | SQLite | Không |
| `grounded_generation_cached` | Whole-document, map, reduce, repair | Có | 1 lần, stage `-citation-repair` |
| `grounded_generation_direct` | Topic | Không | 1 lần |
| `grounded_citation_validator` | Cả hai | | Kiểm tra `1..N` |

- Thứ tự: Pydantic → semantic validator → mới ghi cache. Entry cũ không còn hợp lệ bị xóa đúng khóa.
- Khóa cache = SHA-256 của model, prompt version, stage, tên schema, **toàn bộ instruction**.

**Hệ quả đã xác nhận từ code:** cùng tham số và cùng nội dung tài liệu, whole-document sinh ra **cùng instruction nên trúng cache**. Regenerate toàn tài liệu không đổi `topic` hoặc `difficulty` sẽ trả về đúng bản cũ, không gọi Gemini. Không có cơ chế bỏ qua cache. Cache cũng không có TTL hay dọn dẹp.

## 9. Các generator

### Bảng tổng hợp

| Loại | Hàm topic | Hàm toàn tài liệu | Giới hạn số lượng | Kiểm định topic | Kiểm định toàn tài liệu |
|---|---|---|---|---|---|
| Evidence | `evidence.generate_evidence` | Không có | | Citation; **không** dùng `generate_structured_content` nên không retry 5xx | |
| Quiz | `generate_topic_quiz` | `generate_whole_document_quiz` | 3–20 câu; đúng 4 lựa chọn | Đúng số câu, không trùng, 4 lựa chọn khác nhau, citation | Quality gate, sửa 1 lần |
| Flashcard | `generate_topic_flashcards` | `generate_whole_document_flashcards` | 5–15 thẻ | Đúng số thẻ, mặt trước không trùng, citation, `max_pages` | Quality gate, sửa 1 lần |
| Slide | `generate_topic_slides` | `generate_whole_document_slides` | 5–10 slide; 3–5 ý | Đúng số slide, tiêu đề không trùng, citation, `max_pages` | Quality gate, sửa 1 lần |
| Mindmap | `generate_topic_mindmap` | `generate_whole_document_mindmap` | Tối đa 120 path | `mindmap_quality_issues`, sửa 1 lần, `max_pages` | Map-reduce, quality gate, sửa 1 lần |

Tất cả prompt yêu cầu tiếng Việt. Riêng Quiz topic không dùng `max_pages`.

**Điểm chung của prompt:** chỉ dùng nguồn được đánh số; trả `citation_indexes`; sửa công thức lỗi và bọc LaTeX; không thêm kiến thức ngoài nguồn. Không có giới hạn kỹ thuật ngăn model thêm nội dung sai ngoài nguồn; chỉ kiểm tra **chỉ số citation hợp lệ**, không kiểm tra citation có thật sự hỗ trợ phát biểu hay không.

### Map-reduce toàn tài liệu (`generators/document_outline.py`)

1. `canonical_document_outline`: dựng mục lục từ metadata chunk, không dùng LLM.
2. `structure_aware_context_batches`: khoảng 60.000 ký tự, ưu tiên ranh giới section, tối đa 1,25 lần.
3. **Map:** mỗi batch sinh `MindmapPathDraft` có citation, cache stage `shared-document-outline-map-{n}`; instruction chứa `topic` và `difficulty` nên cache theo cặp này.
4. `draft_node_evidence_lines` đánh lại số `[Evidence n]`.
5. Quiz, Flashcard, Slide dùng chung `whole_document_generation_context` (depth 4); Mindmap dùng `depth` của request và thêm bước **reduce** với `canonical_branches`.
6. Citation cuối cùng được ánh xạ qua `authoritative_citations`.

### Mindmap (`generators/mindmap_structure.py`)

- Provider trả **danh sách path phẳng**; server dựng cây (`mindmap_path_draft_to_tree`), gộp tiền tố, nâng wrapper chung thành root, lan truyền citation.
- ID ổn định: `root`, `node_1`, `node_1_2`.
- `mindmap_quality_issues` kiểm tra: ≥ 2 nhánh, số nút tối thiểu theo evidence, độ sâu, nhánh có con, không trùng nhãn cùng cha, phủ nhánh canonical (toàn bộ nếu ≤ 12, 80% nếu nhiều hơn).
- Bước kiểm tra sau repair (`repair_mindmap_if_needed`) **không truyền `expected_branches`**, khác lần kiểm tra trong `quality_validator`; validator đã kiểm tra nên không phát sinh sai lệch.

### Quality gate chung (`generators/quality.py`)

`generated_item_quality_issues`: đúng số mục; không trùng tiêu đề; số nguồn được trích dẫn ≥ `min(evidence, max(2, min(count, 4)))`.

## 10. FSRS

`services/fsrs.py`: `Scheduler(desired_retention, enable_fuzzing=False)`; trả card, due, stability, difficulty, retrievability, interval. Không lưu trạng thái; Laravel giữ dữ liệu.

## 11. Lỗi

`PipelineError(code, message, stage, status_code)` → handler trong `main.py` → `{detail: {code, message, stage}}`.

| Mã | HTTP | Bối cảnh |
|---|---|---|
| `UNAUTHORIZED_SERVICE` | 401 | Token sai |
| `DOCUMENT_PROCESSING_IN_PROGRESS` | 409 | Khóa |
| `NO_EXTRACTABLE_TEXT`, `PDF_*`, `DOCX_*`, `DOC_*`, `NO_CHUNKS_CREATED` | 422 hoặc 503 | Trích xuất |
| `GEMINI_NOT_CONFIGURED` | 503 | Thiếu key |
| `GEMINI_RATE_LIMITED` | 429 | Hạn mức |
| `GEMINI_UNAVAILABLE` | 503 | Quá tải |
| `EMBEDDING_FAILED`, `EMBEDDING_DIMENSION_INVALID` | 502 | Embedding |
| `VECTOR_STORE_UNAVAILABLE`, `STAGING_INCOMPLETE`, `VECTOR_UPSERT_FAILED`, `RETRIEVAL_FAILED`, `VECTOR_DELETE_FAILED`, `INGESTION_FINALIZE_FAILED` | 503 | Chroma |
| `DOCUMENT_SCOPE_REQUIRED`, `NO_GROUNDED_CONTEXT` | 422 | Phạm vi |
| `UNGROUNDABLE_CITATION` | 502 | Citation |
| `LEARNING_OBJECT_QUALITY_INSUFFICIENT` | 502 | Quality gate |
| `QUIZ_SCHEMA_INVALID`, `FLASHCARD_SCHEMA_INVALID`, `SLIDE_SCHEMA_INVALID`, `MINDMAP_SCHEMA_INVALID`, `MINDMAP_HIERARCHY_INVALID` | 502 | Kiểm định |
| `QUIZ_GENERATION_FAILED`, `FLASHCARD_GENERATION_FAILED`, `SLIDE_GENERATION_FAILED`, `MINDMAP_GENERATION_FAILED`, `GENERATION_FAILED` | 502 | Lỗi sinh; `structured_generation_cached` luôn dùng mã `MINDMAP_*` kể cả với Quiz |

Lỗi của `Exception` không dự kiến trong `search_collection` khi gọi `collection.get` để lấy chunk lân cận không được bọc, sẽ thành 500 (`retrieval.py`).

## 12. Không có trong AI service

Hàng đợi riêng (dùng worker của Laravel), Celery, streaming, đánh giá định lượng, re-ranker, OCR, chống prompt injection từ nội dung tài liệu, giới hạn kích thước request.
