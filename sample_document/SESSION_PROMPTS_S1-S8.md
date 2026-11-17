# Prompt bàn giao các session cải thiện FLTS

> Cập nhật 15/11/2026. File này là bảng quản lý công việc: bảng trạng thái, thứ tự còn lại, việc kế tiếp, và prompt của các session chưa làm (S3, S4, S6).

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
| – | `FLTS · Bộ slide và mục lục` (15/11) | `fix/slide-deck-outline` | Triều Nguyên | ✅ Đã merge (PR #62, #63). Kèm tải nhiều tệp, thao tác hàng loạt trên tài liệu, trạng thái xử lý tự cập nhật, bỏ cảnh báo 300 trang |
| – | `FLTS · Chọn chương cho chế độ toàn tài liệu` (17/11) | `feat/chapter-scope` | Vương (AI), Khoa (API), Hưng (giao diện), Nguyên (tài liệu) | ✅ Đã merge (PR #65). Kèm sửa công thức hỏng, số dẫn chứng trong chữ, mindmap một chương, LaTeX cho học liệu toàn tài liệu |
| – | `FLTS · Mindmap toàn tài liệu dựng từ mục lục` (chiều 17/11) | `feat/chapter-scope` | Vương (AI), Khoa (API), Nguyên (tài liệu) | ✅ Đã push, chờ PR. Kèm sửa chọn chương lấy thiếu mục và bookmark Triết học bị lồng sai |
| – | `FLTS · Hồ sơ, trang cá nhân, hoạt động học tập, xếp hạng lớp (R1–R3), lịch dạy và lịch học (L1–L3)` (17/11) | `feat/profile-activity-ranking` | Khoa (API), Hưng (giao diện), Nguyên (tài liệu) | ✅ Đã push, chờ PR. Có migration (đã sao lưu và chạy thử) |
| – | `FLTS UX3 · Viết lại 16 thông báo nặng kỹ thuật` | (chưa tạo) | chờ chốt | ▶ Tiếp theo, trước S3a. Danh sách ở mục "Việc kế tiếp" bên dưới |
| 9 | `FLTS S3 · Bộ đánh giá RAG (PB40–42)` | chia 2 nhánh: S3a bộ đánh giá (gộp hiệu chỉnh TopicGuard, CER/WER của OCR, thử file scan thật), S3b token/chi phí (gộp số liệu rebuild thật, quyết định chia job tài liệu lớn) | Trung Vương | 📋 Sau UX3. Người chấm: Trung Vương, Minh Khoa; cả 3 giáo trình |
| 10 | `FLTS S4 · Re-ranking (PB22)` | `feat/retrieval-reranking` | Trung Vương | |
| 11 | `FLTS S8b · OCR hybrid` | `feat/hybrid-ocr` | Triều Nguyên | ✅ Đã merge (PR #59; làm trước S3 theo yêu cầu ngày 14/11; phương án A, Gemini đọc ảnh trang) |
| 12 | `FLTS S6 · Tài liệu & dọn repo` | `docs/sessions-wrap-up` | Triều Nguyên | |
| – | ~~`FLTS K1 · Kiểm tra bookmark PDF`~~ | — | — | ✅ Gộp vào H1, đã merge |
| – | `FLTS · Nhận diện thương hiệu` | `feat/brand-identity` | Khánh Hưng | ✅ Đã merge (PR #53) |
| – | `FLTS UX1 · Phiên đăng nhập, chặn rời trang, hộp thoại & thông báo, Việt hóa API` | `fix/ux-essentials` | Khánh Hưng (frontend) + Minh Khoa (backend) | ✅ Đã merge (PR #54) |
| – | `FLTS UX2 · Trang tài khoản, nút "Xử lý lại" tài liệu, breadcrumb` | `feat/ux2-account-reprocess-breadcrumbs` | Khánh Hưng + Trung Vương | ✅ Đã merge (PR #56, #57; gồm nâng timeout xử lý tài liệu lên 1200 giây) |

### Prompt của các session đã xong
Prompt H1, S1, S2, S5, K1, C1–C4, S7+8a, S8b và bản thiết kế Epic Lớp học phần đã được gỡ khỏi file này ngày 15/11/2026 để file gọn hơn. Cần xem lại: `git show 19764e9:sample_document/SESSION_PROMPTS_S1-S8.md`.

### Thứ tự còn lại (chốt 14–15/11/2026)
1. **UX3** — viết lại 16 thông báo nặng kỹ thuật (mục "Việc kế tiếp").
2. **S3a** (Trung Vương; người chấm Vương và Khoa) — bộ đánh giá: 30 câu hỏi mỗi giáo trình (90 câu, em soạn một nửa, hai bạn soạn một nửa, hai bạn điền trang và câu trích nguyên văn); Recall@5/@10, MRR, Hit Rate; so chia đoạn phẳng với phân cấp trong một kho Chroma riêng; tỉ lệ chặn câu hỏi lạc đề; chấm 30 câu trắc nghiệm theo 5 tiêu chí, thang 1–5. Gộp thêm: hiệu chỉnh ngưỡng TopicGuard, đo CER/WER của OCR với khoảng 10 trang gõ tay, thử một file scan thật.
3. **S3b** (Trung Vương) — cờ chất lượng, token và chi phí, số lần dùng lại cache. Gộp thêm: ghi số liệu thật của lần xử lý lại 3 giáo trình; quyết định có chia nhỏ job cho tài liệu rất lớn không.
4. **S4** (Trung Vương) — xếp hạng lại kết quả tìm kiếm.
5. **S6** (Triều Nguyên) — tài liệu và dọn repo. Gộp thêm: tạo PB Jira cho OCR và phần sửa bộ slide.

### Cách dùng
Mở một phiên Claude Code mới, gõ `/rename <tên session>`, rồi dán nguyên khối prompt. Merge PR của session trước khi mở session tiếp theo. Dòng "Commit đứng tên" trong prompt là mặc định; Claude Code vẫn hỏi lại trước khi commit.

---

## Việc kế tiếp — UX3: viết lại 16 thông báo nặng kỹ thuật

Rà soát ngày 15/11/2026 bằng tìm từ khóa trong giao diện và thông báo phía server. Chưa sửa mục nào. Hướng viết: nói kết quả cho người dùng, không tả cách máy làm. Màn hình sinh viên và quản trị không có mục nào.

| # | Ở đâu | Câu hiện tại | Vấn đề |
|---|---|---|---|
| 1 | `CourseDetailView.vue`, tiêu đề hộp thoại xử lý | "Tùy chọn xử lý RAG tài liệu" | "RAG" |
| 2 | Hộp thoại xử lý | "Chọn chế độ xử lý ngữ cảnh cho tài liệu…" | "xử lý ngữ cảnh" |
| 3 | Lựa chọn 1 | "⚡ Xử lý nhanh cho Demo (25 trang đầu - Khuyên dùng)… không bị giới hạn Free Tier API" | Viết cho buổi demo; "Free Tier API" đã lỗi thời |
| 4 | Lựa chọn 2 | "…môi trường có Google Gemini API trả phí (Pay-As-You-Go)" | Tên nhà cung cấp và gói cước |
| 5 | Ghi chú khi xử lý lại | "…tạo lại toàn bộ đoạn nội dung cùng tóm tắt mục…" | "đoạn nội dung", "tóm tắt mục" |
| 6 | Hộp thoại xóa tài liệu | "…xóa tệp tin và toàn bộ dữ liệu vector liên quan" | "dữ liệu vector" |
| 7 | Danh sách tài liệu | "29 trang · 6 đoạn" | Số "đoạn" không có nghĩa với giảng viên |
| 8 | `BackgroundTaskController.php`, nhãn tiến trình | "Đang trích xuất, phân đoạn và tạo vector" | Ba thuật ngữ liền nhau |
| 9 | `LecturerDashboardView.vue` | "Tài liệu giáo trình đã xử lý RAG" | "RAG" |
| 10 | `LearningObjectsView.vue`, chọn phạm vi | "Truy xuất các đoạn liên quan nhất…" / "Phân tích tuần tự… xây dựng đề cương có dẫn chứng rồi mới biên soạn" | Tả cách máy làm |
| 11 | Tóm tắt phạm vi | "Toàn tài liệu · tổng hợp phân cấp" | "tổng hợp phân cấp" |
| 12 | Mức "Mở rộng" | "Đọc nhiều ngữ cảnh hơn…" | "ngữ cảnh" |
| 13 | Cài đặt nguồn nâng cao | "…kiểm soát kỹ ngữ cảnh RAG"; "Số đoạn nguồn (Top K)… truy xuất từ ChromaDB"; "…thời gian và hạn mức hợp lý" | "RAG", "Top K", "ChromaDB", "hạn mức" |
| 14 | Nút kiểm tra chủ đề | "Kiểm tra nguồn RAG"; "Tổng đoạn trong phạm vi", "Đoạn đủ liên quan" | "RAG", đếm theo "đoạn" |
| 15 | `LearningObjectVersionPanel.vue` | Nút "Tạo lại bằng RAG"; "…từ nguồn RAG hiện tại?" | "RAG" |
| 16 | `RagService.php`, lỗi khi tạo học liệu | "Dịch vụ AI đang bị giới hạn lượt gọi…" | "giới hạn lượt gọi" |
| ~~17~~ | `RagService.php` | "AI output failed grounded quality validation." | **Bỏ khỏi danh sách (17/11):** câu này không tới người dùng; job tạo học liệu đổi nó thành câu tiếng Việt |

Gợi ý đã nêu: (1) "Xử lý tài liệu"; (6) "…xóa tệp và mọi nội dung đã đọc từ tệp"; (8) "Đang đọc và phân tích tài liệu"; (15) "Tạo lại từ tài liệu".

**Chờ anh Triều Nguyên chốt trước khi làm:** sửa những mục nào (đề xuất: cả 16); lựa chọn "Xử lý nhanh cho Demo (25 trang đầu)" giữ và đổi tên thành "Chỉ xử lý 25 trang đầu", hay bỏ hẳn; commit đứng tên ai.

Cùng lúc: thêm K-20 vào `TUTOR_SYNC.md` sau khi merge.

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
