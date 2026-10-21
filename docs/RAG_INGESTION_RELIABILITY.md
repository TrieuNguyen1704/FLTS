# Technical Backlog — Resumable RAG Ingestion mức 1

**Ngày cập nhật:** 21/10/2026

**Phân loại:** Technical backlog / reliability improvement

**Không phải:** Product Backlog item, User Story hoặc cam kết chức năng mới với người dùng

## 1. Vấn đề cần giải quyết

Pipeline cũ chỉ ghi ChromaDB sau khi Gemini embedding thành công toàn bộ chunks. Nếu tài liệu có nhiều batch và batch cuối gặp `429`, lần retry phải gọi lại Gemini từ batch đầu. Cách này đúng về tính toàn vẹn nhưng lãng phí quota và làm thời gian retry dài.

Mục tiêu mức 1 là giữ lại từng batch embedding đã thành công, cho phép retry cùng tài liệu/cấu hình chỉ xử lý phần còn thiếu, nhưng không đưa dữ liệu chưa hoàn chỉnh vào kết quả RAG.

## 2. Thiết kế đã chọn

- Collection active vẫn là `flts_document_chunks`; toàn bộ retrieval/generation hiện hữu chỉ đọc collection này.
- Collection `flts_document_chunks_staging` lưu checkpoint sau từng batch embedding thành công.
- `checkpoint_id` là SHA-256 xác định từ document ID, embedding model, giới hạn trang và danh sách content hash của chunks. Cùng nguồn/cấu hình tạo cùng checkpoint; thay nội dung, model hoặc phạm vi trang tạo checkpoint khác.
- Khi retry, FastAPI kiểm tra các staging vector ID đã có và chỉ gọi Gemini cho chunks còn thiếu.
- Chỉ khi staging có đủ toàn bộ chunks, FastAPI mới upsert bản hoàn chỉnh sang active collection.
- Active vectors của lần xử lý trước được giữ lại cho đến khi Laravel đã commit extraction, chunks và vector references trong MySQL.
- Sau commit, Laravel gọi finalize để xóa active vectors cũ và checkpoint staging đã dùng.
- Nếu MySQL persistence thất bại, Laravel chỉ xóa active vectors của processing run mới; checkpoint staging và bản active cũ được giữ nguyên.
- Xóa document/course dọn cả active collection lẫn staging collection.

Không có migration MySQL mới. Dữ liệu MySQL, file upload và vectors active hiện có không bị reset hoặc chuyển đổi.

## 3. Bằng chứng kỹ thuật cần đạt

- Lỗi tại batch thứ hai để lại checkpoint của batch thứ nhất nhưng không thay đổi active vectors cũ.
- Retry cùng source/config bỏ qua batch đã có và chỉ embedding chunks còn thiếu.
- Promote chỉ xảy ra khi đủ tất cả chunks.
- Finalize xóa bản active cũ và staging checkpoint sau khi MySQL thành công.
- Xóa document dọn cả dữ liệu active và staging.
- API status có thể trả `ingestion_checkpoint` gồm tổng chunks, số chunks tái sử dụng và số chunks mới embedding để làm bằng chứng tiết kiệm quota.

## 4. Đánh đổi và giới hạn

- Trích xuất và chunking vẫn chạy lại khi retry; mức 1 chỉ tiết kiệm các lời gọi embedding tốn quota.
- Staging dùng thêm dung lượng ChromaDB tạm thời.
- Nếu bước finalize hiếm khi thất bại sau khi MySQL đã commit, run vẫn được coi là processed và được đánh dấu `ingestion_cleanup_pending`; dữ liệu mới vẫn dùng được nhưng có thể còn vectors/checkpoint cũ cho đến lần bảo trì hoặc xóa document.
- Chưa có màn hình quản trị checkpoint, lịch dọn staging định kỳ, distributed lock hoặc workflow engine. Các mục đó chỉ nên bổ sung khi tải production chứng minh là cần thiết.
- Không tuyên bố cơ chế này là Product Backlog/User Story đã hoàn thành nếu tài liệu nghiệp vụ chưa có acceptance criteria tương ứng.

## 5. Cấu hình

```env
CHROMA_COLLECTION=flts_document_chunks
CHROMA_STAGING_COLLECTION=flts_document_chunks_staging
```

Không dùng cùng một tên cho hai collection. Thay đổi `.env` cần recreate service `ai` để container nhận biến môi trường mới.

## 6. Kết quả kiểm chứng ngày 21/10/2026

- Docker build `api`, `ai`, `queue-worker`: thành công.
- Pytest: **41 passed**, gồm mô phỏng rate limit giữa tài liệu 81 chunks và kiểm chứng finalize trên ChromaDB thật.
- PHPUnit toàn bộ: **64 passed / 478 assertions**; nhóm `SprintTwoRagApiTest`: **9 passed / 35 assertions**.
- Docker Compose: đủ 8 services running; `api`, `ai`, `mysql`, `chroma`, `mailpit` healthy.
- Sau test, active collection `flts_document_chunks` có **1477 vectors** và staging collection có **0 vector**. Test dùng document ID cô lập và đã cleanup; không chạy reset hoặc xóa volume.
- Chưa gọi Gemini thật trong đợt kiểm chứng này; hành vi tiết kiệm quota được kiểm tra bằng provider giả lập xác định, còn Chroma lifecycle dùng container thật.
