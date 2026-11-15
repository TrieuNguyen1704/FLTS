# Prompt bàn giao các session cải thiện FLTS

> Cập nhật 11/2026 sau Midterm: thêm Epic **Lớp học phần** theo góp ý của thầy (C1–C4) và task **K1** (bookmark PDF kém). S1 đã xong (PR #38). H1 (gộp K1) đã merge code ngày 11/11/2026 (PR #40, sửa outline PR #41); còn hiệu chỉnh TopicGuard sau khi upload và xử lý lại giáo trình.

## Thứ tự làm

**H1 → S2 → S5 → C1 → C2 → C3 → C4 → S7+8a → S3 → S4 → S8b → S6**

| # | Tên session (đặt bằng `/rename`) | Nhánh | Commit đứng tên | Trạng thái |
|---|---|---|---|---|
| – | `FLTS S1 · Chặn chủ đề lạc đề` | `fix/off-topic-topic-guard` | Triều Nguyên | ✅ Đã merge (PR #38) |
| 1 | `FLTS H1 · Hierarchical chunking & build lại dữ liệu RAG` | `feat/hierarchical-chunking` | Triều Nguyên | ✅ Đã merge (PR #40, #41); còn hiệu chỉnh TopicGuard |
| 2 | `FLTS S2 · Rate limit & bảo mật nhập liệu` | `fix/rate-limit-input-hardening` | Minh Khoa | ✅ Đã merge (PR #45) |
| 3 | `FLTS S5 · Dọn nợ kỹ thuật` | `chore/tech-debt-cleanup` | Minh Khoa (code do Khánh Hưng đứng tên) | ✅ Đã merge (PR #46) |
| 4 | `FLTS C1 · Lớp học phần: nền dữ liệu & API` | `feat/class-sections-foundation` | Minh Khoa + Triều Nguyên (code), Trung Vương (tài liệu) | ✅ Đã merge (PR #47) |
| 5 | `FLTS C2 · Lớp học phần: học liệu, phân quyền & analytics` | `feat/class-scoped-learning` | Triều Nguyên | ✅ Đã merge (PR #48) |
| 6 | `FLTS C3 · Lớp học phần: giao diện` | `feat/class-sections-ui` | Khánh Hưng | ✅ Đã merge (PR #49) |
| 7 | `FLTS C4 · Lớp học phần: kiểm thử cách ly & E2E` | `test/class-isolation-e2e` | Trung Vương | ✅ Đã merge (PR #51); lỗi xóa khóa học đã sửa ở nhánh `fix/course-delete-with-sections` |
| 8 | `FLTS S7+8a · Giới hạn upload & cảnh báo trang trống` | `feat/upload-limits-empty-page-warning` | Khánh Hưng | ✅ Đã merge (PR #54, gộp cả UX1) |
| – | `FLTS · Bộ slide và mục lục` (thêm ngày 15/11) | `fix/slide-deck-outline` | chờ chốt | ✅ Đã push, chờ PR. Bộ slide thành một mục theo tên file; sửa chữ hoa tiếng Việt bị đổi thành ký hiệu ở bước xử lý; "BÀI 7" thành chương |
| 9 | `FLTS S3 · Bộ đánh giá RAG (PB40–42)` | chia 2 nhánh: S3a bộ đánh giá (gộp hiệu chỉnh TopicGuard, CER/WER của OCR, thử file scan thật), S3b token/chi phí (gộp số liệu rebuild thật, quyết định chia job tài liệu lớn) | Trung Vương | ▶ Tiếp theo. Người chấm: Trung Vương, Minh Khoa; cả 3 giáo trình |
| 10 | `FLTS S4 · Re-ranking (PB22)` | `feat/retrieval-reranking` | Trung Vương | |
| 11 | `FLTS S8b · OCR hybrid` | `feat/hybrid-ocr` | Triều Nguyên | ✅ Đã merge (PR #59; làm trước S3 theo yêu cầu ngày 14/11; phương án A, Gemini đọc ảnh trang) |
| 12 | `FLTS S6 · Tài liệu & dọn repo` | `docs/sessions-wrap-up` | Triều Nguyên | |
| – | ~~`FLTS K1 · Kiểm tra bookmark PDF`~~ | — | — | ✅ Gộp vào H1, đã merge |
| – | `FLTS · Nhận diện thương hiệu` | `feat/brand-identity` | Khánh Hưng | ✅ Đã merge (PR #53) |
| – | `FLTS UX1 · Phiên đăng nhập, chặn rời trang, hộp thoại & thông báo, Việt hóa API` | `fix/ux-essentials` | Khánh Hưng (frontend) + Minh Khoa (backend) | ✅ Đã merge (PR #54) |
| – | `FLTS UX2 · Trang tài khoản, nút "Xử lý lại" tài liệu, breadcrumb` | `feat/ux2-account-reprocess-breadcrumbs` | Khánh Hưng + Trung Vương | ✅ Đã merge (PR #56, #57; gồm nâng timeout xử lý tài liệu lên 1200 giây) |

### Vì sao xếp như vậy
- **H1 ngay bây giờ (anh chốt 11/11/2026):** bản đầy đủ (đoạn con + mục cha + tóm tắt mục), xóa hết học liệu cũ khi build lại. Chunking phân cấp phụ thuộc hoàn toàn vào cây chương/mục, nên phần kiểm tra bookmark của K1 được **gộp vào H1** và làm trước. H1 giữ chế độ chunk phẳng sau một cờ cấu hình để S3 sau này vẫn so sánh được phẳng ↔ phân cấp trên cùng giáo trình. H1 chạm cả `ai-service` lẫn `backend`, nên **không chạy song song** với session khác; merge H1 xong mới mở S2.
- Prompt K1 bên dưới giữ lại để tham khảo, không mở session riêng.
- **Epic Lớp học phần (C1→C4) ngay sau đó:** góp ý của thầy, đổi schema nên làm sớm. Các phần sau (upload, đánh giá, OCR) không bị ảnh hưởng vì tài liệu và vector vẫn ở mức khóa học. Bốn phần phải làm **tuần tự**, mỗi phần dựa trên phần trước đã merge.
- **S7+8a sau Epic:** cùng sửa màn hình khóa học (`CourseDetailView.vue`) với C3, làm sau để khỏi xung đột.
- **S3 → S4 → S8b:** giữ như cũ, cần bộ đánh giá trước để đo re-ranking và OCR.
- **S6 cuối:** gom tài liệu của mọi session, gồm PB cho Epic mới. Chuyển sang Triều Nguyên (Scrum Master) để cân tải.

Tải mỗi người: Khoa 3 (S2, S5, C1), Nguyên 4 (H1 lớn, C2, S8b, S6), Hưng 2 (C3 lớn, S7+8a), Vương 3 (C4, S3, S4). Nếu muốn cân tải, chuyển S8b sang Vương. Muốn đổi người thì sửa bảng này và dòng "Commit đứng tên" trong prompt.

### Cách dùng
Mở một phiên Claude Code mới, gõ `/rename <tên session>`, rồi dán nguyên khối prompt. Xong session nào thì merge PR của session đó trước khi mở session tiếp theo. Sau mỗi lần merge nhớ `git pull` trên `main`.

---

## Prompt H1 — Hierarchical chunking và build lại dữ liệu RAG

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session H1: chuyển toàn bộ pipeline RAG sang hierarchical chunking và build lại dữ liệu RAG. Trước khi làm, đọc SESSION_HANDOVER.md (đặc biệt Phiên 07, 08), docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20), docs/LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md, và prompt K1 trong sample_document/SESSION_PROMPTS_S1-S8.md (phần K1 được gộp vào H1).

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b feat/hierarchical-chunking
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, chia commit theo từng phần (ai pipeline, retrieval, backend, frontend, test, docs), KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Truong Cong Trieu Nguyen <Shellingofficial@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- KHÔNG chạy docker compose down -v. Không đổi model Gemini (gemini-embedding-2, gemini-3.5-flash-lite). Gemini đang ở Tier 1 trả phí: ghi lại số lời gọi/ước tính chi phí của bước build lại.
- Migration chỉ thêm bảng/cột, có down() đầy đủ. Container api chạy migrate --force khi khởi động, nên trước khi rebuild phải mysqldump DB thật ra scratchpad và chạy thử migration trên MySQL tạm import bản dump đó.
- Pytest chạy trong mạng của stack (test Chroma tích hợp fail giả nếu dùng --network none). PHPUnit bằng container tạm:
  MSYS_NO_PATHCONV=1 docker run --rm --network none --entrypoint php -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -v "D:/CMU/Capstone1/FLTS/backend:/var/www/html" -w /var/www/html flts-api vendor/bin/phpunit
  Sau khi chạy: dọn backend/storage/framework/testing/ và khôi phục backend/.phpunit.result.cache nếu bị sửa.
- KHÔNG điền số liệu khi chưa chạy thật. Chỉ làm phạm vi H1; lỗi khác ghi vào báo cáo.

## Quyết định đã chốt (anh Triều Nguyên, 11/11/2026)
- Bản ĐẦY ĐỦ 3 tầng: đoạn con (lá, có embedding) → mục cha (toàn văn mục) → tóm tắt mục (có embedding).
- Build lại dữ liệu RAG từ đầu và XÓA HẾT học liệu cũ (learning objects cùng version, quiz, attempt, flashcard progress, generation run). Tài khoản, khóa học, enrollment, tài liệu gốc (file) GIỮ NGUYÊN.

## Hiện trạng cần biết (xác minh lại trước khi sửa)
- rag_pipeline.chunk_text: chunk phẳng theo câu ~420 từ, chồng 60 từ, ranh giới chỉ theo số từ; nhãn mục gắn qua attach_document_sections. Vector ID dạng document_id:processing_run_id:chunk_index.
- MySQL đã có document_sections (parent_id, level, order_index, page_start/page_end, detection_source, confidence) và document_chunks.document_section_id — tận dụng, không tạo cấu trúc trùng.
- rag_pipeline._extract_pdf tin bookmark PDF khi có ≥ 2 bookmark (confidence 0.98), không kiểm tra chất lượng. Bookmark kém (ví dụ 7 bookmark cho 116 trang, tiêu đề là câu văn) cho cây mục sai.
- Retrieval (app/services/retrieval.py): dense search → đa dạng hóa theo section → mở rộng chunk lân cận (neighbouring_vector_ids). Chế độ toàn tài liệu: document_collection_matches + map-reduce trong app/generators/document_outline.py (cache map trong SQLite ai_cache).
- TopicGuard (S1): ngưỡng TOPIC_MIN_SIMILARITY = 0.48 hiệu chỉnh trên chunk ~420 từ bằng ai-service/evaluation/topic_guard_set.json và calibrate_topic_guard.py. Đổi kích thước chunk làm thay đổi phân bố cosine → BẮT BUỘC hiệu chỉnh lại.
- Giáo trình hiện có (kiểm tra lại trên DB): Triết học (document 11), Kinh Tế Vi Mô (12, đang có 405 mục heading rác do xử lý trước PR #37), Toán rời rạc (15). Khóa demo và khóa Lịch sử Đảng đã bị xóa.

## Việc cần làm
0. Kiểm tra chất lượng bookmark (từ K1): bookmark quá thưa so với số trang, nhiều tiêu đề giống câu văn, không phủ tài liệu, trang đích lỗi → chuyển sang infer_document_outline (hoặc kết hợp). Ghi structure_source và lý do vào metadata. Đo số mục trước/sau trên 3 giáo trình (đọc file gốc từ volume document_storage, chỉ đọc); bookmark tốt của Triết học phải vẫn được dùng.
1. Đề xuất thiết kế ngắn và HỎI ANH DUYỆT trước khi code: kích thước đoạn con (đề xuất ~150–200 từ, chồng nhỏ, không vượt ranh giới mục), cách xử lý mục quá dài làm ngữ cảnh cha (cửa sổ quanh đoạn con, giới hạn ký tự), mục quá ngắn (gộp lên cha), tóm tắt từ dưới lên (mục lá tóm từ văn bản, mục cha tóm từ tóm tắt con), schema metadata trong Chroma và cột mới trong MySQL (ví dụ document_sections.summary, summary_hash, section vector id; document_chunks.node_type/parent).
2. Ingestion (ai-service): sinh đoạn con theo mục; sinh tóm tắt mục bằng Gemini với prompt "chỉ tóm tắt nội dung có trong đoạn, không thêm kiến thức ngoài", cache theo hash nội dung mục trong ai_cache để retry không gọi lại; embed cả đoạn con lẫn tóm tắt (phân biệt bằng metadata node_type); giữ checkpoint/staging và retry hiện có. Thêm cờ CHUNKING_MODE=hierarchical|flat (mặc định hierarchical); flat giữ đúng hành vi cũ để S3 đo so sánh sau này.
3. Retrieval chế độ chủ đề: tìm trên đoạn con (và tóm tắt mục cho câu hỏi khái quát) → gom theo mục, khử trùng → trả ngữ cảnh mục cha có giới hạn cho Gemini; citation vẫn trỏ đúng đoạn con (vector_id thật) để kiểm tra grounding như cũ. Thay neighbour expansion bằng ngữ cảnh cha khi ở chế độ hierarchical.
4. Chế độ toàn tài liệu: dựng dàn ý từ cây tóm tắt mục có sẵn thay cho bước map trên toàn bộ chunk; giữ map-reduce cũ làm đường dự phòng khi thiếu tóm tắt. Các quality gate hiện có (giữ đủ chương chuẩn, citation hợp lệ) phải vẫn chạy.
5. TopicGuard: chạy lại calibrate_topic_guard.py trên dữ liệu mới, chọn lại TOPIC_MIN_SIMILARITY/TOPIC_HIGH_SIMILARITY dựa trên số đo thật, cập nhật mặc định và ghi file kết quả mới trong ai-service/evaluation/results/. Không bỏ bước Gemini phán xét.
6. Backend Laravel: ProcessTeachingDocument/RagService lưu cấu trúc mới (mục, tóm tắt, đoạn con, liên kết cha–con); chỉ THÊM field trong contract Laravel↔FastAPI, không đổi/xóa field cũ. Source preview hiển thị đoạn con kèm tên mục; nếu cần sửa giao diện thì sửa tối thiểu (LearningObjectsView/source check), npm run build phải pass.
7. Build lại dữ liệu (CHỈ khi anh xác nhận lần cuối, sau khi code đã merge và rebuild image):
   a. Sao lưu: mysqldump DB; sao chép volume chroma_data và ai_cache ra bản backup (docker run --rm -v <volume>:/src ... tar) trong scratchpad. Ghi đường dẫn backup.
   b. Báo số bản ghi hiện tại (learning objects theo loại, version, quiz attempt, flashcard progress, generation run, vector Chroma, dòng cache) và chờ anh xác nhận.
   c. Xóa toàn bộ học liệu qua Eloquent/khóa ngoại cascade (không TRUNCATE bừa bảng khác); xóa collection Chroma active + staging; xóa cache map/generation trong ai_cache (giữ cache tóm tắt mới nếu đã tạo).
   d. Xử lý lại cả 3 giáo trình qua đúng DocumentProcessingController::queueRun (script tạm, xóa sau). Ghi thời gian, số đoạn con, số mục, số tóm tắt, số lời gọi Gemini.
   e. Kiểm tra: số vector Chroma khớp MySQL; tạo thử 1 Quiz theo chủ đề và 1 Mindmap toàn tài liệu trên mỗi giáo trình; 2 chủ đề lạc đề ("Bố mày là siêu nhân", "Công thức nấu ăn ngon") vẫn bị từ chối. Xóa học liệu thử sau khi kiểm tra nếu anh muốn.

## Tiêu chí xong
- Pytest: test bookmark tốt/kém, chunk con không vượt ranh giới mục, gộp mục ngắn, cửa sổ ngữ cảnh mục dài, tóm tắt dùng cache (mock Gemini), retrieval trả ngữ cảnh cha và citation đoạn con, chế độ toàn tài liệu dùng cây tóm tắt và đường dự phòng, CHUNKING_MODE=flat giữ hành vi cũ. Toàn bộ pytest và PHPUnit pass; npm run build pass.
- Migration chạy thử trên bản dump thành công, số bản ghi không đổi ngoài phần cố ý.
- Dữ liệu build lại đầy đủ cho 3 giáo trình; Kinh Tế Vi Mô hết heading rác.
- TopicGuard hiệu chỉnh lại có số liệu thật; chủ đề lạc đề vẫn bị chặn, chủ đề đúng vẫn tạo được.

## Kết thúc
- Cập nhật docs/CODEBASE_GUIDE_VI.md (mục 6 luồng dữ liệu, mục 7 database, mục 20 ai-service) cho kiến trúc mới. Từ nay được gọi là "hierarchical chunking (đoạn con – mục cha – tóm tắt mục)".
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6: thiết kế đã duyệt, đường dẫn backup, số liệu build lại, ngưỡng TopicGuard mới, kết quả test thật.
- Push nhánh. Báo lại: file đã đổi, thiết kế cuối cùng, số liệu trước/sau, chi phí ước tính của bước build lại, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Thiết kế đã chốt: Epic Lớp học phần (dùng cho C1–C4)

Quyết định của anh Triều Nguyên sau góp ý Midterm:
1. Một sinh viên chỉ thuộc **một lớp** trong cùng một khóa học.
2. Mỗi lớp chỉ có **một giảng viên**, là giảng viên chủ khóa học (`courses.lecturer_id`). Đồng giảng dạy/trợ giảng nằm ngoài phạm vi.
3. **Mỗi lớp quản lý bộ học liệu riêng.**

```
Course (khóa học: tài liệu, chunk, vector Chroma — DÙNG CHUNG cho mọi lớp)
 └── ClassSection (lớp: tên, mã lớp, mã tham gia riêng, đóng/mở tham gia)
      ├── sinh viên của lớp            (course_enrollments.class_section_id)
      ├── bộ học liệu riêng của lớp    (learning_objects.class_section_id)
      │    └── quiz attempt, flashcard progress, version… suy ra lớp qua học liệu
      └── learning events / analytics  (learning_events.class_section_id)
```

| Thành phần | Mức | Ghi chú |
|---|---|---|
| Tài liệu, chunk, vector, xử lý tài liệu | Khóa học | Không embed lại theo lớp, không đổi ai-service |
| Bảng `class_sections` mới | Lớp | `course_id`, `name`, `code`, `enrollment_code` (unique), `is_enrollment_open`, timestamps; unique (`course_id`, `code`) |
| `course_enrollments` | Lớp | Thêm `class_section_id`; giữ unique (`course_id`, `student_id`) để đảm bảo quyết định 1 |
| `learning_objects` | Lớp | Thêm `class_section_id` (bắt buộc sau khi backfill) |
| `learning_events` | Lớp | Thêm `class_section_id` (nullable cho sự kiện không thuộc lớp) |
| Mã tham gia | Lớp | Chuyển từ `courses.enrollment_code` sang lớp; mã cũ của khóa trở thành mã của lớp mặc định để sinh viên đang dùng không bị gãy |

**Chuyển dữ liệu cũ (backfill):** mỗi khóa hiện có được tạo một lớp mặc định (ví dụ "Lớp 1"); mọi enrollment, learning object, learning event của khóa gán vào lớp đó; mã tham gia cũ chuyển sang lớp này. Migration chỉ thêm cột/bảng, có `down()` đầy đủ, không xóa dữ liệu.

**Ngoài phạm vi Epic:** sao chép học liệu giữa các lớp, chuyển sinh viên giữa lớp (có thể làm sau), nhiều giảng viên mỗi lớp.

**An toàn dữ liệu thật:** container `api` chạy `php artisan migrate --force` mỗi lần khởi động, nên migration sẽ chạy thẳng vào MySQL thật khi rebuild. Session nào thêm migration phải: (1) `mysqldump` DB thật ra file trong scratchpad trước, (2) chạy thử migration trên một container MySQL tạm đã import bản dump đó và kiểm tra số bản ghi trước/sau, (3) chỉ rebuild khi anh Triều Nguyên đồng ý.

---

## Prompt S1 — Chặn chủ đề lạc đề (✅ đã xong, PR #38 — giữ lại để tham khảo)

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session 1/8 trong kế hoạch cải thiện. Trước khi làm, đọc SESSION_HANDOVER.md và docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20).

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b fix/off-topic-topic-guard
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Trương Công Triều Nguyên <Shellingofficial@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi model Gemini.
- Chạy PHPUnit trên code hiện tại: container api không mount source và env trỏ MySQL thật, nên dùng container tạm:
  MSYS_NO_PATHCONV=1 docker run --rm --network none --entrypoint php -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -v "D:/CMU/Capstone1/FLTS/backend:/var/www/html" -w /var/www/html flts-api vendor/bin/phpunit
  Sau khi chạy: git checkout -- backend/.phpunit.result.cache (nếu còn được track) và xóa backend/storage/framework/testing/.
  Pytest: docker compose exec ai pytest -q (hoặc container tạm tương tự nếu ai không mount source; kiểm tra trước).
- Ghi đúng kết quả thật; lệnh nào không chạy được thì nói rõ lý do.
- Chỉ làm phạm vi session này. Lỗi khác phát hiện được thì ghi vào báo cáo, không tự sửa.

## Vấn đề
Đã kiểm chứng: nhập "Bố mày là siêu nhân" hay "Công thức nấu ăn ngon" vào môn Triết học vẫn được chấm phù hợp thấp–vừa và vẫn tạo được học liệu. Nguyên nhân:
1. Điểm 1/(1+cosine distance) với ngưỡng 0.45 đặt tay, gần như không bao giờ chặn (ai-service/app/services/retrieval.py, build_source_preview).
2. Kết quả "limited" vẫn cho tạo; chỉ "insufficient" khóa nút.
3. Schema bắt Gemini trả đủ N item, không có lựa chọn "không có trong nguồn".
4. Backend không bắt buộc kiểm tra nguồn: gọi API trực tiếp, Regenerate, Retry đều bỏ qua. Chế độ toàn tài liệu gán cứng điểm 1.0 cho đoạn đại diện.
Hãy xác minh lại từng điểm trên source trước khi sửa.

## Hướng sửa: 3 lớp
- Lớp 1 — LLM phán xét ở bước Kiểm tra nguồn: trả topic_supported: none|partial|full kèm lý do tiếng Việt.
- Lớp 2 — Cho phép từ chối khi sinh: thêm topic_supported vào schema draft của quiz/flashcard/mindmap/slides; khi false thì trả NO_GROUNDED_CONTEXT (thông điệp tiếng Việt đã có trong RagServiceException của Laravel).
- Lớp 3 — Hiệu chỉnh ngưỡng vector bằng ~20 chủ đề đúng và ~20 chủ đề lạc đề trên dữ liệu thật. Lưu bộ chủ đề này thành file trong repo (S3 sẽ dùng lại để đo "tỷ lệ từ chối đúng"). Ghi rõ ngưỡng chọn và số liệu đo được; không bịa số.
- Backend Laravel phải chặn cả khi gọi API trực tiếp, Regenerate và Retry, không chỉ dựa vào giao diện.
- Sửa luôn điểm 1.0 gán cứng ở chế độ toàn tài liệu nếu liên quan trực tiếp.
- Được phép mở rộng response giữa Laravel và FastAPI theo kiểu thêm field (không xóa/đổi field cũ). Không đổi migration trừ khi thật cần; nếu cần thì hỏi trước.

## Tiêu chí xong
- Các chủ đề lạc đề ở trên bị từ chối với lý do tiếng Việt: trên giao diện, khi gọi API trực tiếp và khi Regenerate.
- Chủ đề đúng vẫn tạo được bình thường.
- Có test pytest và PHPUnit cho các trường hợp trên; npm run build thành công.
- Sau khi xong, rebuild: docker compose up -d --build ai api queue-worker generation-worker web và kiểm tra thủ công.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6 (ngày, nhánh, người đứng tên commit, việc đã làm, kết quả test thật).
- Push nhánh. Báo lại: file đã đổi, kết quả test kèm số liệu, ngưỡng hiệu chỉnh, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt S2 — Rate limit và bảo mật nhập liệu

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session 2/8 trong kế hoạch cải thiện. Trước khi làm, đọc SESSION_HANDOVER.md và docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20).

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b fix/rate-limit-input-hardening
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Trà Văn Minh Khoa <minhkhoa131103@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi model Gemini.
- Chạy PHPUnit trên code hiện tại bằng container tạm (container api không mount source, env trỏ MySQL thật):
  MSYS_NO_PATHCONV=1 docker run --rm --network none --entrypoint php -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -v "D:/CMU/Capstone1/FLTS/backend:/var/www/html" -w /var/www/html flts-api vendor/bin/phpunit
  Sau khi chạy: git checkout -- backend/.phpunit.result.cache (nếu còn được track) và xóa backend/storage/framework/testing/.
- Ghi đúng kết quả thật; lệnh nào không chạy được thì nói rõ lý do.
- Chỉ làm phạm vi session này. Lỗi khác phát hiện được thì ghi vào báo cáo, không tự sửa.

## Việc cần làm
1. Thêm throttle (hiện không có rate limit nào) cho: login, register, password reset (forgot/reset), các route generation (tạo/regenerate/retry học liệu) và source-preview. Định nghĩa limiter có tên trong bootstrap/app.php hoặc AppServiceProvider, áp vào backend/routes/api.php. Đề xuất ngưỡng hợp lý cho demo và ghi rõ trong báo cáo. Kiểm tra cache store của limiter hoạt động trong Docker (không dùng driver làm limiter vô hiệu).
2. Giới hạn kích thước metadata của learning event (LearningEventController): số key, độ sâu, tổng kích thước JSON.
3. Validate tham số q ở CourseController@availableStudents (kiểu string, độ dài tối đa).
4. Chính sách mật khẩu ở AuthController register/resetPassword: đề xuất mức mạnh hơn min:8 (ví dụ Password::min(8)->letters()->numbers()). Kiểm tra seeder và tài khoản demo không bị ảnh hưởng (chỉ áp cho mật khẩu mới). Báo lại lựa chọn.
5. Giảm rủi ro prompt injection qua topic trong ai-service/app/generators/*.py: đặt topic trong khối dữ liệu có phân cách rõ, nhắc model coi đó là dữ liệu chứ không phải lệnh. Không đổi model, không đổi schema response.
Không đổi contract API giữa Laravel và FastAPI.

## Tiêu chí xong
- Test PHPUnit: vượt ngưỡng request nhận 429; metadata/q quá lớn nhận 422; mật khẩu yếu bị từ chối.
- Test pytest xác nhận prompt có khối phân cách chứa topic.
- Toàn bộ PHPUnit và pytest pass; frontend build được (nếu có đổi frontend, ví dụ hiển thị lỗi 429 bằng tiếng Việt).
- Rebuild: docker compose up -d --build ai api queue-worker generation-worker web.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6 (ngày, nhánh, người đứng tên commit, việc đã làm, kết quả test thật).
- Push nhánh. Báo lại: file đã đổi, ngưỡng rate limit đã chọn, kết quả test kèm số liệu, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt S5 — Dọn nợ kỹ thuật

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session 5/8 trong kế hoạch cải thiện (làm thứ 3 theo thứ tự). Trước khi làm, đọc SESSION_HANDOVER.md và docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20).

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b chore/tech-debt-cleanup
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Trà Văn Minh Khoa <minhkhoa131103@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi model Gemini hay migration.
- Chạy PHPUnit trên code hiện tại bằng container tạm:
  MSYS_NO_PATHCONV=1 docker run --rm --network none --entrypoint php -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -v "D:/CMU/Capstone1/FLTS/backend:/var/www/html" -w /var/www/html flts-api vendor/bin/phpunit
- Ghi đúng kết quả thật; lệnh nào không chạy được thì nói rõ lý do.
- Chỉ làm phạm vi session này. Lỗi khác phát hiện được thì ghi vào báo cáo, không tự sửa.

## Việc cần làm (xác minh từng điểm trên source trước khi sửa)
1. DocumentProcessingController::queueRun ghi nhãn 'chunking' => 'paragraph-window-v1', sai so với chiến lược thật trong ai-service/rag_pipeline.py (sentence-structure-v2 / sentence-outline-v3). Sửa cho khớp; nếu nhãn thật do FastAPI trả về thì lấy từ đó thay vì ghi cứng. Không sửa dữ liệu cũ trong DB.
2. backend/.phpunit.result.cache đang bị commit: git rm --cached và thêm vào .gitignore.
3. .github/workflows/ci.yml chưa chạy pytest: thêm job pytest cho ai-service (Python 3.12, cài requirements.txt, chạy pytest -q). Test cần Gemini/Chroma thật thì phải được skip hoặc mock trong CI; kiểm tra bằng cách chạy pytest không có GEMINI_API_KEY.
4. DatabaseSeeder.php: mô tả course seed còn ghi "Document processing is not implemented". Sửa mô tả; seeder phải vẫn idempotent (chạy lại khi container khởi động không tạo bản trùng, không ghi đè dữ liệu thật).
5. (Đã xử lý ở S1, PR #38 — chỉ kiểm tra lại trên main, không làm lại.) retrieval.py chế độ toàn tài liệu gán cứng điểm 1.0 cho đoạn đại diện.
6. LearningObjectSourcePreviewController bắt \RuntimeException nhưng không bắt Illuminate\Http\Client\ConnectionException: khi ai-service tắt thì trả 500 thay vì 503, thông báo lỗi còn tiếng Anh (phát hiện ở Phiên 07). Sửa thành 503 kèm thông báo tiếng Việt, có test.
7. docs/CODEBASE_GUIDE_VI.md mục 20 chưa có app/services/topic_guard.py (thêm S1). Bổ sung một dòng.

## Tiêu chí xong
- PHPUnit và pytest pass; frontend build không bị ảnh hưởng.
- File ci.yml hợp lệ (kiểm tra cú pháp YAML). CI thật sẽ chạy khi anh tạo PR.
- Rebuild: docker compose up -d --build api queue-worker generation-worker (và ai nếu có đổi).

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6.
- Push nhánh. Báo lại: file đã đổi, kết quả test thật, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt K1 — Kiểm tra bookmark PDF và xử lý lại giáo trình (đã gộp vào H1, chỉ để tham khảo)

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là task K1 trong kế hoạch cải thiện (chỉ sửa ai-service, có thể chạy song song với S2/S5/C1). Trước khi làm, đọc SESSION_HANDOVER.md (đặc biệt Phiên 08) và docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20).

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b fix/pdf-bookmark-quality-fallback
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Dang Trung Vuong <dangtrungvuong2020@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi model Gemini, không migration.
- Pytest: chạy trong mạng của stack (test Chroma tích hợp cần mạng; chạy bằng --network none sẽ fail giả).
- Ghi đúng kết quả thật; lệnh nào không chạy được thì nói rõ lý do.
- Chỉ làm phạm vi session này. Lỗi khác phát hiện được thì ghi vào báo cáo, không tự sửa.

## Vấn đề (đã xác minh ngày 11/11/2026)
- Việc băm chunk không phụ thuộc bookmark (chunk_text cắt theo câu, ~420 từ, chồng 60 từ). Bookmark chỉ quyết định nhãn chương/mục của chunk, dùng cho Mindmap/Slide toàn tài liệu, đa dạng hóa theo section và hiển thị trích dẫn.
- rag_pipeline._extract_pdf dùng bookmark PDF bất cứ khi nào có ≥ 2 bookmark, gán confidence 0.98, không kiểm tra chất lượng. Giáo trình Lịch sử Đảng (HIS 361, khóa đã xóa) có 7 bookmark cho 116 trang, nhiều bookmark là câu văn (ví dụ "Ba đột phá chiến lược: Hoàn thiện thể chế…"), nên cấu trúc tệ hơn cả khi không có bookmark.
- Giáo trình Kinh Tế Vi Mô (document 12, run 34) được xử lý trước khi container có bản sửa PR #37, nên còn 405 mục heading rác (ví dụ "45 Ôn tập", "• I"). Chạy thử pipeline hiện tại trên file gốc cho 45 mục với các chương thật.
- Giáo trình Triết học (document 11, run 32): cấu trúc lấy từ bookmark tốt (61 mục) nhưng nội dung chunk khác ở 428/429 chunk so với pipeline hiện tại (bản sửa #37 loại dòng lặp lại theo trang).

## Việc cần làm
1. Thêm bước đánh giá chất lượng bookmark trước khi dùng, ví dụ: quá thưa so với số trang, nhiều tiêu đề giống câu văn (quá dài, có dấu ":" hoặc kết thúc câu), không phủ phần lớn tài liệu, trang đích lỗi. Bookmark kém thì chuyển sang infer_document_outline (hoặc kết hợp nếu hợp lý). Ghi nguồn và lý do vào metadata (structure_source, ví dụ "pdf_bookmark_rejected" kèm lý do), chỉ thêm field.
2. Đo trên các PDF thật đang có (document 11, 12, 15; lấy file từ volume document_storage, chỉ đọc) để đảm bảo bookmark tốt của Triết học vẫn được dùng. Báo số mục trước/sau.
3. Test pytest: tạo PDF trong test có bookmark tốt, bookmark thưa và bookmark là câu văn (pypdf ghi được outline).
4. Sau khi anh Triều Nguyên merge và rebuild ai, xử lý lại Kinh Tế Vi Mô (12) và Triết học (11) — HỎI ANH TRƯỚC khi chạy. Giao diện chưa có nút xử lý lại tài liệu đã processed; tạo run qua đúng DocumentProcessingController::queueRun như Phiên 08 (script tạm, xóa sau). Lưu ý ID chunk đổi; liệt kê học liệu đang trích dẫn chunk cũ của hai tài liệu này để anh quyết định.

## Tiêu chí xong
- Bookmark kém bị loại có lý do; bookmark tốt vẫn dùng; pytest và PHPUnit pass.
- Sau khi xử lý lại: Kinh Tế Vi Mô có số mục hợp lý, các chương thật; số chunk/vector khớp giữa MySQL và Chroma.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6.
- Push nhánh. Báo lại: file đã đổi, số mục trước/sau trên từng giáo trình, kết quả test thật, học liệu bị ảnh hưởng khi xử lý lại, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt C1 — Lớp học phần: nền dữ liệu và API quản lý lớp

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là phần C1/4 của Epic "Lớp học phần" (góp ý của thầy sau Midterm). Trước khi làm, đọc SESSION_HANDOVER.md, docs/CODEBASE_GUIDE_VI.md (mục 1–8) và mục "Thiết kế đã chốt: Epic Lớp học phần" trong sample_document/SESSION_PROMPTS_S1-S8.md. Thiết kế đó đã được anh Triều Nguyên chốt; không tự đổi các quyết định 1–3.

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b feat/class-sections-foundation
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Tra Van Minh Khoa <minhkhoa131103@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi ai-service.
- Được thêm migration theo thiết kế: chỉ thêm bảng/cột, có down() đầy đủ, không xóa dữ liệu. Làm đúng mục "An toàn dữ liệu thật" trong thiết kế (dump, chạy thử trên MySQL tạm, chỉ rebuild khi anh đồng ý).
- Chạy PHPUnit bằng container tạm:
  MSYS_NO_PATHCONV=1 docker run --rm --network none --entrypoint php -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -v "D:/CMU/Capstone1/FLTS/backend:/var/www/html" -w /var/www/html flts-api vendor/bin/phpunit
  Sau khi chạy: dọn backend/storage/framework/testing/ (và khôi phục .phpunit.result.cache nếu còn được track).
- Ghi đúng kết quả thật. Chỉ làm phạm vi C1; lỗi khác ghi vào báo cáo.

## Việc cần làm
1. Migration + model: bảng class_sections; class_section_id trên course_enrollments, learning_objects, learning_events (theo bảng trong thiết kế). Quan hệ Eloquent Course↔ClassSection↔Enrollment/LearningObject.
2. Backfill trong migration: mỗi khóa hiện có → một lớp mặc định; gán enrollment, learning object, learning event vào lớp đó; chuyển enrollment_code/is_enrollment_open của khóa sang lớp mặc định. Sau backfill, learning_objects.class_section_id và course_enrollments.class_section_id là bắt buộc. Giữ cột cũ trên courses trong C1 (chưa xóa) để không gãy code; ghi chú việc dọn cột cũ cho sau Epic.
3. API quản lý lớp (chỉ giảng viên chủ khóa): liệt kê, tạo, sửa, xóa lớp (không cho xóa lớp còn sinh viên hoặc học liệu, trả 422 tiếng Việt), tạo lại mã tham gia, đóng/mở tham gia. Thêm/bớt sinh viên vào lớp: sinh viên đã ở lớp khác của cùng khóa thì trả 422.
4. Tham gia bằng mã: mã giờ là mã của lớp; sinh viên vào đúng lớp. Mã cũ của khóa vẫn dùng được vì đã thành mã lớp mặc định. Giữ endpoint hiện có cho tương thích, thêm field class_section vào response.
5. Seeder: lớp mặc định cho khóa demo, vẫn idempotent.
6. Response các API khóa học/enrollment hiện có thêm thông tin lớp (chỉ thêm field). Phần học liệu, phân quyền theo lớp và analytics để C2.

## Tiêu chí xong
- Test PHPUnit: backfill đúng, tạo/sửa/xóa lớp, mã tham gia theo lớp, một sinh viên không vào được 2 lớp cùng khóa, người không phải chủ khóa bị 403. Toàn bộ test cũ pass.
- Chạy thử migration trên bản dump DB thật trong MySQL tạm: báo số khóa/lớp/enrollment/learning object trước và sau.
- npm run build không bị ảnh hưởng.
- Rebuild api, queue-worker, generation-worker CHỈ sau khi anh đồng ý.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6 (ghi rõ danh sách endpoint mới cho C2/C3).
- Push nhánh. Báo lại: file đã đổi, endpoint mới, kết quả chạy thử migration, kết quả test thật, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt C2 — Lớp học phần: học liệu, phân quyền và analytics theo lớp

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là phần C2/4 của Epic "Lớp học phần" (C1 đã merge). Trước khi làm, đọc SESSION_HANDOVER.md (mục Phiên làm việc của C1), docs/CODEBASE_GUIDE_VI.md và mục "Thiết kế đã chốt: Epic Lớp học phần" trong sample_document/SESSION_PROMPTS_S1-S8.md.

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b feat/class-scoped-learning
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Truong Cong Trieu Nguyen <Shellingofficial@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi contract Laravel↔FastAPI. Migration mới chỉ khi thật cần, hỏi anh trước và theo mục "An toàn dữ liệu thật".
- Chạy PHPUnit bằng container tạm (lệnh như C1) và dọn file sinh ra sau khi chạy.
- Ghi đúng kết quả thật. Chỉ làm phạm vi C2; lỗi khác ghi vào báo cáo.

## Việc cần làm
1. Học liệu theo lớp: tạo Quiz/Flashcard/Mindmap/Slide bắt buộc chỉ định lớp (thuộc khóa, thuộc giảng viên chủ khóa); danh sách học liệu lọc theo lớp; sửa, publish, regenerate, retry, restore version, xóa giữ đúng lớp. Tài liệu nguồn vẫn chọn ở mức khóa học. Kiểm tra chủ đề (TopicGuard, S1) giữ nguyên.
2. Phân quyền sinh viên: sinh viên chỉ thấy và học học liệu đã publish của LỚP mình; truy cập học liệu lớp khác (cùng khóa) trả 404. Áp cho quiz attempt, flashcard study/test, mindmap, slide, source preview, learning events (ghi class_section_id).
3. Analytics theo lớp: LearningAnalyticsController, LecturerQuizResultController, StudentProgressController lọc theo lớp (tham số class_section_id), có thêm tổng hợp so sánh các lớp trong một khóa. Không trộn số liệu giữa lớp.
4. Background Task Center: task học liệu hiển thị tên lớp; target_url mở đúng lớp.
5. Rà soát mọi chỗ dùng course_id trong 11 controller (BackgroundTask, Course, Document, DocumentProcessing, FlashcardStudy, LearningAnalytics, LearningEvent, LearningObject, LecturerQuizResult, QuizAttempt, StudentProgress) và ghi bảng "đã giới hạn theo lớp / cố ý giữ mức khóa" vào báo cáo.

## Tiêu chí xong
- Test PHPUnit: sinh viên lớp A không thấy, không làm được học liệu lớp B; analytics lớp A không chứa dữ liệu lớp B; giảng viên khác bị 403; regenerate/retry giữ đúng lớp. Toàn bộ test cũ pass (cập nhật test cũ khi chỉ cần thêm lớp mặc định, không nới lỏng assertion).
- Kiểm tra thủ công trên stack sau khi rebuild (có anh đồng ý): 2 lớp, 2 sinh viên, mỗi lớp một quiz.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6 (ghi rõ thay đổi API cho C3).
- Push nhánh. Báo lại: file đã đổi, thay đổi API, bảng rà soát controller, kết quả test thật, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt C3 — Lớp học phần: giao diện

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là phần C3/4 của Epic "Lớp học phần" (C1, C2 đã merge). Trước khi làm, đọc SESSION_HANDOVER.md (Phiên làm việc của C1, C2 — danh sách API), docs/CODEBASE_GUIDE_VI.md mục 5 và mục "Thiết kế đã chốt: Epic Lớp học phần" trong sample_document/SESSION_PROMPTS_S1-S8.md.

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b feat/class-sections-ui
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Le The Khanh Hung <226680348+khanhhungdev1808@users.noreply.github.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không sửa backend trừ lỗi nhỏ chặn giao diện (ghi rõ trong báo cáo). Không cài thêm thư viện UI; theo design tokens và base components hiện có (đợt refactor UI PR #35), hỗ trợ cả theme sáng/tối và mobile.
- Ghi đúng kết quả thật. Chỉ làm phạm vi C3; lỗi khác ghi vào báo cáo.

## Việc cần làm
1. Giảng viên — trong trang khóa học: tab/khu "Lớp học phần": danh sách lớp (số sinh viên, số học liệu, mã tham gia), tạo/sửa/xóa lớp, tạo lại mã, đóng/mở tham gia; thông báo lỗi tiếng Việt khi xóa lớp còn dữ liệu.
2. Bộ chọn lớp trong khóa học: chọn lớp hiện hành (nhớ lựa chọn theo khóa bằng localStorage có try/catch); danh sách sinh viên, thư viện học liệu, form tạo học liệu và analytics đều theo lớp đang chọn. Tạo học liệu ghi rõ "cho lớp …".
3. Quản lý sinh viên theo lớp: thêm/bớt sinh viên vào lớp; hiển thị lỗi khi sinh viên đã ở lớp khác.
4. Analytics: lọc theo lớp và một bảng so sánh các lớp trong khóa.
5. Sinh viên: nhập mã tham gia vào đúng lớp; dashboard và trang khóa học hiện tên lớp; chỉ thấy học liệu của lớp mình.
6. Background Task Center hiển thị tên lớp.

## Tiêu chí xong
- npm run build thành công. Kiểm tra thủ công trên stack (sau khi rebuild web) theo kịch bản: tạo 2 lớp → 2 sinh viên vào bằng 2 mã → mỗi lớp tạo và publish một quiz → mỗi sinh viên chỉ thấy quiz của lớp mình → analytics tách đúng. Ghi lại kết quả từng bước; nếu không mở được trình duyệt thì nói rõ.
- Không lỗi console ở các màn hình đã sửa.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6.
- Push nhánh. Báo lại: file đã đổi, màn hình đã sửa, kết quả kiểm tra thủ công, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt C4 — Lớp học phần: kiểm thử cách ly và bằng chứng E2E

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là phần C4/4 của Epic "Lớp học phần" (C1–C3 đã merge). Trước khi làm, đọc SESSION_HANDOVER.md (Phiên làm việc của C1–C3) và mục "Thiết kế đã chốt: Epic Lớp học phần" trong sample_document/SESSION_PROMPTS_S1-S8.md.

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b test/class-isolation-e2e
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits (test: ..., docs: ...), KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Dang Trung Vuong <dangtrungvuong2020@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không sửa code ứng dụng. Lỗi tìm thấy: viết test tái hiện (đánh dấu rõ), ghi vào báo cáo để giao người phụ trách, không tự sửa.
- Dữ liệu E2E tạo trên stack thật phải đặt tên dễ nhận (ví dụ tiền tố "E2E-C4") và dọn sau khi xong; báo số bản ghi trước/sau.
- Chạy PHPUnit bằng container tạm như C1 và dọn file sinh ra.
- Ghi đúng kết quả thật.

## Việc cần làm
1. Ma trận cách ly (PHPUnit), mỗi ô một test: {giảng viên chủ khóa, giảng viên khác, sinh viên lớp A, sinh viên lớp B, sinh viên chưa vào lớp} × {xem/làm quiz, flashcard study/test, mindmap, slide, source preview, analytics, learning events, danh sách sinh viên, tạo/regenerate/retry học liệu}.
2. Test ràng buộc: một sinh viên một lớp mỗi khóa; mã tham gia lớp đã đóng; xóa lớp còn dữ liệu; backfill khóa cũ.
3. Kịch bản E2E trên stack (API qua localhost:8080/api như giao diện gọi): 2 lớp, 2 sinh viên, mỗi lớp một quiz; làm bài; kiểm tra analytics tách đúng. Ghi bằng chứng vào docs mới dạng docs/CLASS_SECTIONS_E2E_EVIDENCE.md (bản nháp đặt ở sample_document/ nếu anh chưa duyệt).

## Tiêu chí xong
- Toàn bộ PHPUnit pass (test tái hiện lỗi, nếu có, được báo riêng với kết quả thật).
- Bằng chứng E2E có lệnh, response chính và số liệu thật; dữ liệu E2E đã dọn.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6.
- Push nhánh. Báo lại: số test mới, lỗi cách ly tìm được (nếu có), file bằng chứng, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt S7 + 8a — Giới hạn upload và cảnh báo trang không có chữ

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session 7 + 8a trong kế hoạch cải thiện (làm sau Epic Lớp học phần C1–C4; màn hình khóa học đã có phần lớp do C3 thêm, giữ nguyên phần đó). Trước khi làm, đọc SESSION_HANDOVER.md và docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20).

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b feat/upload-limits-empty-page-warning
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Lê Thế Khánh Hưng <226680348+khanhhungdev1808@users.noreply.github.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi model Gemini. Không cần migration (metadata extraction lưu trong cột JSON sẵn có; xác minh).
- Chạy PHPUnit trên code hiện tại bằng container tạm:
  MSYS_NO_PATHCONV=1 docker run --rm --network none --entrypoint php -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -v "D:/CMU/Capstone1/FLTS/backend:/var/www/html" -w /var/www/html flts-api vendor/bin/phpunit
- Ghi đúng kết quả thật; lệnh nào không chạy được thì nói rõ lý do.
- Chỉ làm phạm vi session này. Lỗi khác phát hiện được thì ghi vào báo cáo, không tự sửa.

## Phần S7 — Nâng giới hạn upload (mức 25–50 MB, không đổi kiến trúc)
Hiện giới hạn 10 MB ghi cứng ở nhiều chỗ (xác minh lại): DOCUMENT_MAX_KB (.env, docker-compose.yml); backend/Dockerfile (upload_max_filesize=10M, post_max_size=11M); frontend/nginx.conf (client_max_body_size 11m); frontend/src/components/FileDropzone.vue (2 chỗ); frontend/src/views/CourseDetailView.vue; frontend/src/services/api.js. DocumentController đọc thẳng env(), sẽ mất khi config:cache.
Việc cần làm:
- Gom về một nguồn: đưa vào backend/config/ và đọc bằng config(). PHP (upload_max_filesize/post_max_size) và Nginx lấy cùng giá trị qua build arg hoặc biến môi trường (ví dụ envsubst template của image nginx). Hỏi anh mức cụ thể (25 hay 50 MB) trước khi chốt; mặc định đề xuất 50 MB.
- Trả giới hạn qua API (endpoint sẵn có hoặc endpoint cấu hình nhẹ) để Vue hiển thị và kiểm tra; bỏ chuỗi "10 MB" ghi cứng.
- Cảnh báo hoặc chặn khi tài liệu vượt khoảng N trang hay N chunk, nhất là trước khi dùng chế độ toàn tài liệu (timeout generation 1800s, ~40 lời gọi Gemini cho giáo trình ~926 chunk). Tham số max_pages (1–500) đã có ở bước xử lý. Đề xuất N và giải thích.
Ngoài phạm vi (chỉ ghi chú vào báo cáo): FastAPI đọc file theo luồng, thay php artisan serve bằng PHP-FPM/Octane, chia job ingestion theo cụm trang, nâng quota Gemini.

## Phần 8a — Cảnh báo trang không có chữ
pypdf.extract_text() chỉ đọc lớp chữ; trang scan/ảnh bị bỏ qua lặng lẽ. NO_EXTRACTABLE_TEXT chỉ xuất hiện khi cả file không có chữ; extracted_pages là tổng trang đã duyệt, không phải số trang có chữ.
- Đếm trang có chữ và trang không có chữ trong ai-service/rag_pipeline.py, trả về trong metadata extraction (text_pages, skipped_pages, có thể kèm danh sách số trang). Chỉ thêm field, không đổi field cũ.
- Laravel lưu và trả metadata này; giao diện hiện: "12/40 trang không có chữ (có thể là ảnh), nội dung các trang này sẽ không được dùng".
- Màn hình upload ghi rõ: hệ thống không đọc chữ trong ảnh; slide nên xuất PDF từ PowerPoint, sách scan nên OCR trước khi upload.

## Tiêu chí xong
- Upload file 25–50 MB thành công qua cả 4 tầng (Vue, Nginx, PHP, Laravel) sau khi rebuild; file vượt giới hạn bị từ chối với thông báo đúng con số. Thử thật trên stack và ghi kết quả.
- Có test PHPUnit cho giới hạn mới; test pytest với PDF lẫn lộn (trang có chữ + trang trống chữ, tạo trong test) trả đúng số trang.
- Giao diện hiển thị cảnh báo; npm run build thành công.
- Cập nhật các tài liệu nhắc 10 MB: README.md, docs/CODEBASE_GUIDE_VI.md, docs/DEMO_2026-09-28.md (nếu mục đó mô tả hiện trạng; giữ nguyên các phần nhật ký có ngày).
- Rebuild: docker compose up -d --build ai api queue-worker generation-worker web.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6.
- Push nhánh. Báo lại: file đã đổi, giới hạn đã chọn, kết quả test và kết quả upload thật, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt S3 — Bộ đánh giá RAG (Research Track PB40–PB42)

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session S3 trong kế hoạch cải thiện (làm sau H1 — dữ liệu RAG đã build lại bằng hierarchical chunking — và sau Epic Lớp học phần C1–C4, S7+8a). Đọc thêm Phiên làm việc của H1. Trước khi làm, đọc SESSION_HANDOVER.md, docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20) và docs/LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md.

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b feat/rag-evaluation-suite
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Đặng Trung Vương <dangtrungvuong2020@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi model Gemini. Script đánh giá chỉ ĐỌC Chroma/MySQL, không ghi.
- Chạy PHPUnit trên code hiện tại bằng container tạm:
  MSYS_NO_PATHCONV=1 docker run --rm --network none --entrypoint php -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -v "D:/CMU/Capstone1/FLTS/backend:/var/www/html" -w /var/www/html flts-api vendor/bin/phpunit
- KHÔNG điền số liệu khi chưa chạy thật. Kappa và nhãn ground truth phải do người chấm; bạn chỉ dựng công cụ, mẫu và chạy phần tự động.
- Chỉ làm phạm vi session này. Lỗi khác phát hiện được thì ghi vào báo cáo, không tự sửa.

## Vấn đề
Hệ thống mới đảm bảo truy vết được (trích dẫn thật), chưa đo được trung thành với nguồn (nội dung đúng).

## Việc cần làm
1. Bộ ground truth: 30–50 truy vấn trên các giáo trình DTU đang có (sau H1: Triết học, Kinh Tế Vi Mô, Toán rời rạc; kiểm tra lại document id trên DB). Gán nhãn theo BẰNG CHỨNG Ở MỨC TRANG (số trang + câu trích nguyên văn chứa câu trả lời), KHÔNG theo vector_id, vì vector_id có dạng document_id:processing_run_id:chunk_index và đổi mỗi lần xử lý lại. Script tự ánh xạ bằng chứng sang chunk (chunk chứa câu trích hoặc trùng trang) và lưu theo content_hash + khoảng trang; người chấm chỉ duyệt các ca chưa rõ. Dùng pooling (hợp top-20 của các biến thể retrieval) để tạo ứng viên. 2 người chấm độc lập; script tính Cohen's kappa. Hỏi anh ai chấm.
2. Script đo retrieval: Recall@5, Recall@10, MRR, Hit Rate, gọi đúng hàm retrieval của ai-service.
3. Ablation: (a) chunk phẳng (CHUNKING_MODE=flat do H1 giữ lại; xử lý vào collection Chroma riêng, không đụng collection đang chạy) với baseline top-k → + đa dạng hóa theo section → + mở rộng chunk lân cận; (b) hierarchical (đoạn con → ngữ cảnh mục cha → tóm tắt mục). Thêm cờ cấu hình để tắt/bật từng bước mà không đổi hành vi mặc định. Đây là số liệu so sánh chính cho báo cáo.
4. Rubric chấm Quiz theo 5 tiêu chí: trích dẫn chứng minh được, đáp án đúng, giải thích trung thành, đúng chủ đề, phương án nhiễu hợp lý. Tạo mẫu phiếu chấm.
5. Lưu cờ chất lượng (citation_repair_applied, quality_repair_applied, cache hit) vào generation_runs: FastAPI đã trả về nhưng Laravel không lưu. Xác minh tên field thật; nếu cần cột mới thì hỏi anh trước khi tạo migration (ưu tiên lưu vào cột JSON có sẵn nếu có).
6. Dùng lại bộ chủ đề lạc đề từ Session 1 (đã merge, nhánh fix/off-topic-topic-guard) để đo "tỷ lệ từ chối đúng". Đọc code S1 đã merge để gọi đúng cơ chế chặn hiện tại, không viết lại.
7. Ghi nhận token và chi phí thật của từng tác vụ (bổ sung ngày 10/11):
   - Mỗi response generate_content của Gemini có usage_metadata (prompt_token_count, candidates_token_count, thoughts_token_count, cached_content_token_count). Hiện FLTS không lưu các số này. Gom usage qua mọi lần gọi trong một tác vụ (kể cả retry, citation repair, quality repair, từng batch map của chế độ toàn tài liệu; cache hit SQLite tính 0) và trả về trong payload cho Laravel.
   - Embedding: xác minh SDK có trả số token cho embed_content không. Nếu không có, dùng count_tokens hoặc ghi rõ là ước tính; không bịa số.
   - Laravel lưu usage vào generation_runs và document_processing_runs (ưu tiên cột JSON có sẵn như pipeline_config/generation_params; cần cột mới thì hỏi anh trước khi tạo migration).
   - Quy đổi chi phí bằng đơn giá cấu hình trong .env/config (giá input/output/embedding theo USD trên 1M token), KHÔNG ghi cứng giá. Đơn giá phải lấy từ trang chính thức https://ai.google.dev/gemini-api/docs/pricing; nếu không xác minh được thì để trống và chỉ báo token.
   - Script báo cáo chi phí trung bình theo loại tác vụ (xử lý tài liệu theo số chunk, Quiz/Flashcard/Mindmap/Slide theo topic, toàn tài liệu lần đầu và lần dùng lại cache) để đối chiếu với Credit summary trên Gemini API Billing.
   - KHÔNG đổi cấu hình thinking hay max_output_tokens trong session này; chỉ đo và báo tỷ trọng thoughts_token_count để nhóm quyết định sau.
8. Đo tỷ lệ cache hit của bước map toàn tài liệu. Đã biết: prompt map trong app/generators/document_outline.py chứa topic và difficulty, nên đổi chủ đề/độ khó trên cùng tài liệu sẽ chạy lại toàn bộ map (tốn kém nhất hệ thống). Chỉ đo và đề xuất phương án tách topic khỏi bước map trong báo cáo; KHÔNG sửa hành vi hay cache key (đổi cache key làm mất cache trong volume ai_cache).
Đặt script và dữ liệu ở một thư mục rõ ràng (ví dụ ai-service/evaluation/), có README cách chạy.

## Tiêu chí xong
- Script chạy được trên dữ liệu thật hiện có và in bảng kết quả; phần cần người chấm có mẫu sẵn và hướng dẫn.
- Có test cho hàm tính metric (Recall@k, MRR, Hit Rate, kappa) với dữ liệu nhỏ biết trước đáp án.
- Có test cho việc gom usage qua nhiều lần gọi (mock usage_metadata, gồm retry và cache hit) và cho phép quy đổi chi phí khi có/không có đơn giá.
- Sau khi rebuild, một tác vụ tạo học liệu thật lưu được usage vào generation_runs; số token khớp log ai-service.
- PHPUnit và pytest pass. Rebuild service liên quan nếu đổi code runtime (ai, api, queue-worker, generation-worker).

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6.
- Push nhánh. Báo lại: file đã đổi, số liệu baseline/ablation đã chạy thật (nếu có), bảng token/chi phí thật theo loại tác vụ (nếu đã chạy), tỷ trọng thinking tokens, tỷ lệ cache hit bước map kèm đề xuất, phần còn chờ người chấm, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt S4 — Re-ranking (PB22)

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session 4/8 trong kế hoạch cải thiện (làm sau S3 vì cần bộ đánh giá để đo). Trước khi làm, đọc SESSION_HANDOVER.md, docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20) và README của bộ đánh giá S3.

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b feat/retrieval-reranking
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Đặng Trung Vương <dangtrungvuong2020@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi model Gemini (embedding và generation).
- Không đổi contract API giữa Laravel và FastAPI (chỉ được thêm field tùy chọn).
- KHÔNG điền số liệu khi chưa chạy thật.
- Chỉ làm phạm vi session này. Lỗi khác phát hiện được thì ghi vào báo cáo, không tự sửa.

## Bối cảnh
Retrieval hiện là dense search + đa dạng hóa section + mở rộng lân cận (ai-service/app/services/retrieval.py). Không có cross-encoder, LLM chấm điểm, MMR hay hybrid BM25.

## Việc cần làm
1. Đo baseline bằng bộ đánh giá S3 (Recall@5, Recall@10, MRR, Hit Rate) trước khi đổi gì.
2. Cài đặt re-ranking sau bước lấy top-N, bật/tắt qua biến môi trường (mặc định chọn theo kết quả đo). Các lựa chọn: (a) Gemini chấm lại top-N, (b) MMR, (c) hybrid BM25 + vector. Đề xuất 1–2 phương án để thử, nêu chi phí quota và độ trễ, hỏi anh trước khi cài phương án tốn quota.
3. Chạy lại bộ đánh giá với từng phương án; so sánh với baseline. Đo thêm độ trễ trung bình của source-preview và generation.
4. Cache kết quả chấm lại (nếu dùng Gemini) để không tốn quota khi retry.

## Tiêu chí xong
- Bảng so sánh baseline và re-ranking với số liệu chạy thật; chọn mặc định dựa trên số liệu.
- Test pytest cho logic re-ranking (mock Gemini). Toàn bộ pytest và PHPUnit pass.
- Rebuild: docker compose up -d --build ai; thử tạo học liệu thật một lần.
- Cập nhật trạng thái PB22 trong báo cáo (tài liệu chính sẽ cập nhật ở S6).

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6.
- Push nhánh. Báo lại: file đã đổi, bảng số liệu, phương án mặc định, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt S8b — OCR hybrid

> Trước khi mở session này: nhóm cần đồng ý mở rộng phạm vi (PROJECT_CONTEXT.md ghi "Advanced OCR" ngoài phạm vi MVP), tạo PB mới trên Jira, và chốt phương án A hoặc B rồi điền vào dòng "Phương án đã chốt" trong prompt.

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session 8b trong kế hoạch cải thiện (làm sau S7+8a và S3). Trước khi làm, đọc SESSION_HANDOVER.md, docs/CODEBASE_GUIDE_VI.md (mục 1–8, 20) và README bộ đánh giá S3.

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b feat/hybrid-ocr
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits, KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Trương Công Triều Nguyên <Shellingofficial@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không stage/commit/khôi phục file đang sửa dở hay chưa track trong sample_document/.
- Không chạy docker compose down -v, không reset volume/DB/Chroma/ai_cache. Không đổi model Gemini. Không migration MySQL.
- KHÔNG điền số liệu khi chưa chạy thật.
- Chỉ làm phạm vi session này. Lỗi khác phát hiện được thì ghi vào báo cáo, không tự sửa.

## Phạm vi đã duyệt
- Nhóm đã đồng ý mở rộng phạm vi; PB Jira: <điền mã PB>.
- Phương án đã chốt: <A. Gemini đọc ảnh trang | B. Tesseract local>.

## Thiết kế
- Chỉ OCR trang có ít hơn N ký tự (dùng số liệu text_pages/skipped_pages từ 8a). Trang có chữ vẫn đọc bằng pypdf.
- Render trang bằng pypdfium2 (BSD/Apache). Không dùng PyMuPDF (AGPL).
- Nếu phương án A: prompt "chép nguyên văn, công thức dùng LaTeX, không thêm nội dung". Bước đầu tiên: thử thật xem gemini-3.5-flash-lite đọc ảnh trang tiếng Việt có tốt không, báo lại trước khi làm tiếp.
- Cache kết quả OCR theo hash ảnh trang trong SQLite ai_cache, để retry không OCR lại.
- Giữ marker [Page n] để chunking, citation và outline chạy như cũ.
- Metadata ghi ocr_pages, ocr_engine. Biến môi trường OCR_ENABLED, OCR_MAX_PAGES để tránh vượt timeout ingestion 600s.
- Giao diện: cảnh báo của 8a cập nhật thành "N trang được đọc bằng OCR, cần duyệt kỹ trước khi publish".
- Ngoài phạm vi: ảnh trong DOCX, chữ viết tay.

## Tiêu chí xong
- Test pytest với PDF có trang ảnh (tạo trong test, mock engine OCR) cho đúng số trang OCR, marker trang và cache.
- Thử thật với 1 tài liệu scan; ghi thời gian xử lý và số lời gọi.
- Đo CER/WER trên ~10 trang scan so với bản gõ tay, gộp vào bộ đánh giá S3 (bản gõ tay do người chuẩn bị; nếu chưa có thì dựng script và để trống số liệu).
- Toàn bộ pytest và PHPUnit pass; npm run build thành công.
- Rebuild: docker compose up -d --build ai (và web/api nếu có đổi).

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6.
- Push nhánh. Báo lại: file đã đổi, kết quả thử thật, CER/WER (nếu đo được), giới hạn còn lại, các lỗi khác phát hiện nhưng chưa sửa.
```

---

## Prompt S6 — Tài liệu và dọn repo (làm cuối)

```text
Bạn làm việc trong repo FLTS (D:\CMU\Capstone1\FLTS). Đây là Session 6/8 — session cuối, gom cập nhật tài liệu của mọi session trước. Trước khi làm, đọc SESSION_HANDOVER.md (đặc biệt các mục "Phiên làm việc" mới nhất) và docs/CODEBASE_GUIDE_VI.md.

## Quy tắc chung
- Tạo nhánh từ main mới nhất: git checkout main && git pull && git checkout -b docs/sessions-wrap-up
- Không push main, không tạo PR, không merge. Chỉ git push -u origin <nhánh>, rồi báo lại để anh Triều Nguyên tự tạo PR.
- Commit theo Conventional Commits (docs: ...), KHÔNG có Co-Authored-By hay nhãn AI.
- Commit đứng tên: Truong Cong Trieu Nguyen <Shellingofficial@gmail.com>. Đặt riêng cho từng lệnh: git -c user.name="..." -c user.email="..." commit ...; không sửa git config chung.
- Không sửa code. Bản nháp tài liệu mới để ở sample_document/; chỉ đưa vào docs/ khi anh Triều Nguyên duyệt.
- Không sửa các mục nhật ký có ngày (Phiên làm việc cũ, các file *_EVIDENCE.md, *_STATUS_<ngày>.md) trừ khi được yêu cầu.

## Việc cần làm
1. Dọn sample_document/: chạy git status, liệt kê các file đang sửa dở hoặc chưa track (TemplateDocument.docx, C1SE.32_DatabaseDesign_FLTS_ver1.0_VI.docx, C1SE32_ArchitectureDesign_FLTS_ver1.0.docx nếu còn, SESSION_PROMPTS_S1-S8.md...). Không tự commit hay khôi phục; hỏi anh từng file: commit vào sample_document/, chuyển vào docs/, hay bỏ qua.
2. Product Backlog / User Story v1.2 (bản nháp ở sample_document/): bổ sung PB43–PB61 (xem sample_document/jira/), cập nhật trạng thái PB22 theo kết quả S4, thêm PB cho OCR nếu S8b đã làm, thêm Epic mới "Lớp học phần" (góp ý Midterm) với các PB tương ứng C1–C4, và PB cho Hierarchical chunking (H1, gồm kiểm tra bookmark).
3. Cập nhật README.md, docs/CODEBASE_GUIDE_VI.md (mục 6 luồng dữ liệu, mục 7 database: bảng class_sections và các cột class_section_id), PROJECT_CONTEXT.md (phần mô tả hiện trạng) theo các thay đổi đã merge của S1, H1, S2, S5, C1–C4, S7+8a, S3, S4, S8b: chặn chủ đề lạc đề, rate limit, kiểm tra bookmark, lớp học phần, giới hạn upload, cảnh báo trang trống, bộ đánh giá, re-ranking, OCR. Đối chiếu với source thật trên main, không chép từ báo cáo.
4. Cập nhật số test ở SESSION_HANDOVER.md mục 4 bằng số chạy thật (PHPUnit qua container tạm --network none, pytest).
5. Thuật ngữ trong báo cáo: sau H1, hệ thống dùng "hierarchical chunking (đoạn con – mục cha – tóm tắt mục)". Chỉ mô tả trạng thái trước H1 (Sprint 1–4, Midterm) là "chunking theo câu có nhận biết cấu trúc + tổng hợp phân cấp map-reduce". Rà các tài liệu hiện trạng cho đúng mốc thời gian.

## Kết thúc
- Thêm mục "Phiên làm việc" vào SESSION_HANDOVER.md mục 6 và cập nhật "Trạng thái tài liệu".
- Push nhánh. Báo lại: file đã đổi, file chờ anh duyệt, các điểm tài liệu lệch với source chưa sửa.
```
