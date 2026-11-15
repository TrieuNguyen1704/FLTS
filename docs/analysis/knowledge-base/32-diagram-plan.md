# 32. Kế hoạch diagram

Nguyên tắc: mỗi hình trả lời một câu hỏi mà bảng không trả lời được. Cơ sở chính là Architecture Design Document trong `sample_document/TemplateDocument.docx`: mục 5 gồm **5.1 C&C view, 5.2 Module view, 5.3 Allocation View**, mỗi view theo khung Hình → Prose → bảng Role/Responsibility. Không bắt buộc mọi hình theo C4.

| Hình | Loại | Vị trí | Trạng thái |
|---|---|---|---|
| D1 | System Context | Mục 3.2.1, Hình 1 | Dùng lại Figure 1 của Proposal |
| D2-CC | Component and Connector View | **Mục 5.1, Hình 2** | Đã có |
| D3 | Module View | **Mục 5.2, Hình 3** | Đã có (D3 v2) |
| D4 | Allocation View | **Mục 5.3, Hình 4** | Chưa tạo |
| D2 | C4 Container | Phụ lục, bổ trợ | Đã có, không thay thế view nào ở trên |

## Bắt buộc theo mẫu

### D1. System Context

| Mục | Nội dung |
|---|---|
| Mục đích | FLTS tương tác với ai, hệ thống ngoài nào |
| Nguồn | **Dùng lại** Figure 1 mục 4.1 của `sample_document/C1SE32-Proposal_FLTS_ver1.0.docx`. Không vẽ lại |
| Thành phần | SYSTEM, Lecturer, Student, Administrator, Cloud AI Services |
| Khác với code | Figure 1 không có email; ghi trong prose mục 3.2.2 |
| Chuẩn | Ký pháp của mẫu (hình tròn và chữ nhật) |
| Vị trí | Mục 3.2.1, Hình 1 |

### D2-CC. Component and Connector View

| Mục | Nội dung |
|---|---|
| Mục đích | Lúc chạy, thành phần nào tương tác với nhau, qua connector nào |
| Phạm vi | Thành phần runtime theo phân hệ; không phải sơ đồ Docker hay C4 |
| Thành phần | Presentation (SPA, Web Server); Backend (API, 2 Worker, Document Files); AI Subsystem (Ingestion, Retrieval, Generation, FSRS trong một tiến trình Uvicorn; Chroma; Gen Cache); MySQL (Job Queue, Business Tables); Gemini; Email Service |
| Quan hệ | HTTP đồng bộ, hàng đợi trong MySQL, polling, gọi trong tiến trình, SMTP, HTTPS |
| Bằng chứng | Đặc tả từng connector: `/mnt/e/NCKH/FLTS_diagrams/CC-view/v2/CC-view-spec.md` |
| Chuẩn | C&C View theo ký pháp Figure 2 của mẫu (component, tab cam, connector có nhãn, legend). Không sao chép thành phần KaizenStream |
| Vị trí | Mục 5.1, Hình 2 |

### D3. Module View

| Mục | Nội dung |
|---|---|
| Mục đích | Tổ chức code và phụ thuộc "use" |
| Phạm vi | 3 codebase |
| Thành phần | 18 module. Vue: App Shell, Router, Views, Components, Stores, Services. Laravel: Routing, Middleware, Controllers, Jobs, Services, Mail, Models. FastAPI: API Layer, Generators, Services, Schemas, Foundation (nhóm logic gồm RAG pipeline, config, security) |
| Quan hệ | 31 phụ thuộc tĩnh `«use»`, gồm phụ thuộc ngược `grounding → mindmap_structure`; 2 quan hệ HTTP giữa các codebase. Không mô tả hành vi runtime |
| Bằng chứng | `15-dependencies.md` |
| Chuẩn | UML Package, đường đứt `«use»`, tab cam như mẫu. Mẫu dùng ký hiệu Component ở Figure 3; FLTS chọn Package vì module là thư mục và namespace. Không phải C4 Component |
| Vị trí | Mục 5.2, Hình 3; một hình tổng, chưa tách hình con |

### D4. Allocation View (As-Is)

| Mục | Nội dung |
|---|---|
| Mục đích | Phần mềm nằm ở đâu |
| Phạm vi | Một host Docker Compose local |
| Thành phần | Host, Docker Engine, 8 container kèm cổng, 4 volume, Internet, Gemini, SMTP |
| Bằng chứng | `docker-compose.yml` |
| Chuẩn | UML Deployment |
| Vị trí | Mục 5.3, Hình 4 |
| Lưu ý | **Ghi rõ là As-Is, môi trường local.** Không vẽ cloud khi chưa có quyết định |

## Bổ sung có lý do

Ưu tiên sau ba view chính của mẫu.

### D2. C4 Container (bổ trợ)

| Mục | Nội dung |
|---|---|
| Mục đích | Tổng quan đơn vị chạy, kho dữ liệu và công nghệ theo C4 Level 2 |
| Trạng thái | Đã duyệt (D2 v2). **Không thay thế C&C View** |
| Vị trí | Phụ lục hoặc Attachment |

### D5. Sequence: Xử lý tài liệu

| Mục | Nội dung |
|---|---|
| Mục đích | Nhất quán nhiều kho, tiếp tục từ checkpoint |
| Bằng chứng | `DocumentProcessingController`, `ProcessTeachingDocument`, `ingestion.py` |
| Chuẩn | UML Sequence; có nhánh lỗi `alt` |
| Vị trí | Mục 5.4, Hình 5 |
| Nguồn nháp | `12-business-flows.md` F4 |

### D6. Sequence: Sinh và xuất bản học liệu

| Mục | Nội dung |
|---|---|
| Mục đích | Bất đồng bộ, grounding, Human-in-the-Loop, hai chế độ |
| Bằng chứng | `LearningObjectController`, `Generate*`, `generators/*` |
| Chuẩn | UML Sequence; `alt` topic/whole_document |
| Vị trí | Mục 5.4, Hình 6 |
| Nguồn nháp | `12-business-flows.md` F5 |

### D7. ERD tổng quát

| Mục | Nội dung |
|---|---|
| Mục đích | Cụm dữ liệu chính, không liệt kê cột |
| Phạm vi | Khoảng 15 bảng chính; chi tiết để Database Design |
| Bằng chứng | Migrations |
| Chuẩn | Crow's foot |
| Vị trí | Mục 5.5, Hình 7 |
| Nguồn nháp | `09-database-design.md` mục 2 |

### D8. Trust Boundary

| Mục | Nội dung |
|---|---|
| Mục đích | Nơi kiểm soát bảo mật, dữ liệu rời hệ thống |
| Thành phần | Vùng trình duyệt; Docker host (web, api, workers, ai, stores); Cloud (Gemini). Đánh dấu cơ chế từng ranh giới và cổng publish |
| Bằng chứng | `11-auth-authorization.md`, `docker-compose.yml` |
| Chuẩn | Data-flow có ranh giới tin cậy (kiểu threat modeling) |
| Vị trí | Mục 5.6, Hình 8 |

### D9 (tùy chọn). Deployment To-Be

Chỉ vẽ nếu nhóm trả lời Q4. Nhãn **"Proposed"**. Mục 6.3.

## Không làm

| Diagram | Lý do |
|---|---|
| C4 Component riêng cho từng service | Trùng D3 |
| Activity Diagram | Trùng D5, D6; phù hợp SRS hơn |
| Data Flow Diagram riêng | Trùng D5, D8 và mục 5.5 |
| UML Package riêng | Gộp vào D3 |

## Công cụ

| Hình | Công cụ đề xuất | Lý do |
|---|---|---|
| D1 | Không vẽ | Dùng lại từ Proposal |
| D2, D2-CC, D3 | Skill `diagram-design`: HTML, SVG, PNG | Đã tạo; chưa cần draw.io |
| D4, D8 | Chọn khi thực hiện | Chưa làm |
| D5, D6 | **Mermaid** (`.mmd`) hoặc PlantUML | Text, dễ cập nhật khi code đổi |
| D7 | **Mermaid `erDiagram`** hoặc dbdiagram | Có sẵn nháp |

Môi trường hiện có Node, không có Graphviz, PlantUML, Java, Mermaid CLI. Việc render cần cài `@mermaid-js/mermaid-cli` (kéo Chromium) hoặc nhóm xuất từ draw.io. **Cần thử ở bước sản xuất**, chưa kiểm chứng.

Quy cách: nhúng PNG 2x, chữ tối thiểu tương đương 9 pt sau khi thu; hình rộng dùng trang ngang như mẫu. Lưu mã nguồn trong thư mục đính kèm để sửa được. Có legend như mẫu.
