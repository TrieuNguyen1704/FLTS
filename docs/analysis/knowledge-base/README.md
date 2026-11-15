# FLTS Project Knowledge Base

Bộ tri thức dùng lại cho việc viết tài liệu và báo cáo của dự án FLTS. Mục tiêu: phiên sau tìm được thông tin chính xác mà không phải phân tích lại toàn bộ repository.

| Thuộc tính | Giá trị |
|---|---|
| Mốc mã nguồn | `main` tại `201e37e` (PR #31), khảo sát ngày 04/11/2026 |
| Phương pháp | Đọc tĩnh. **Không** chạy ứng dụng, Docker, migration hay bộ test. Ngoại lệ duy nhất: chạy riêng biểu thức regex của `clean_text` để kiểm chứng R29 |
| Bảo mật | Không đọc `.env`; không ghi secret, mật khẩu, thông tin liên hệ cá nhân |
| Trạng thái | Bản làm việc. Chưa được nhóm xác nhận |

## Quy ước nhãn

| Nhãn | Ý nghĩa |
|---|---|
| `IMPLEMENTED` | Có code. **Không** đồng nghĩa đã đạt acceptance criteria hay chạy đúng |
| `DOCUMENTED_ONLY` | Có trong tài liệu, không tìm thấy trong code |
| `CODE_ONLY` | Có trong code, chưa có đặc tả hoặc User Story |
| `UNKNOWN` | Chưa đủ bằng chứng |

Về mức xác minh:

| Mức | Ý nghĩa |
|---|---|
| **Đọc code** | Suy ra từ source, chưa chạy |
| **Tài liệu ghi nhận** | Tài liệu của nhóm ghi đã chạy; đợt khảo sát này không chạy lại |
| **Đã kiểm chứng** | Đợt khảo sát này đã chạy thử |

## Bản đồ tài liệu

| File | Nội dung | Dùng khi |
|---|---|---|
| [20-source-code-coverage.md](20-source-code-coverage.md) | **Coverage theo file, phần chưa đọc** | Đọc đầu tiên để biết độ tin cậy |
| [01-project-overview.md](01-project-overview.md) | Mục đích, tác nhân, phạm vi, mốc | Mở đầu mọi báo cáo |
| [02-business-requirements.md](02-business-requirements.md) | FR, NFR, business rule, phụ thuộc chức năng | SRS, Test Plan |
| [03-technology-stack.md](03-technology-stack.md) | Công nghệ, phiên bản, lý do đã ghi nhận | Tech Stack Document |
| [04-repository-structure.md](04-repository-structure.md) | Cấu trúc thư mục | Developer Guide |
| [05-system-architecture.md](05-system-architecture.md) | Kiến trúc tổng thể, ranh giới | Architecture |
| [06-frontend-architecture.md](06-frontend-architecture.md) | Vue, router, store, view | Architecture, UI |
| [07-backend-architecture.md](07-backend-architecture.md) | Laravel: controller, job, service | Architecture |
| [08-ai-service-architecture.md](08-ai-service-architecture.md) | FastAPI, RAG, generator, quality gate | Architecture, nghiên cứu |
| [09-database-design.md](09-database-design.md) | Schema, khóa, index, tính toàn vẹn | Database Design |
| [10-api-inventory.md](10-api-inventory.md) | 71 + 15 endpoint, validation, frontend gọi | API Specification |
| [11-auth-authorization.md](11-auth-authorization.md) | Xác thực, phân quyền | Security |
| [12-business-flows.md](12-business-flows.md) | Luồng nghiệp vụ | Sequence, SRS |
| [13-infrastructure-deployment.md](13-infrastructure-deployment.md) | Docker, mạng, lưu trữ, CI | Deployment |
| [14-testing-architecture.md](14-testing-architecture.md) | Test theo module, kịch bản còn thiếu | Test Plan |
| [15-dependencies.md](15-dependencies.md) | Thư viện, phụ thuộc module | Tech Stack |
| [16-existing-documentation.md](16-existing-documentation.md) | Danh mục tài liệu và độ tin cậy | Tra nguồn |
| [17-documentation-inconsistencies.md](17-documentation-inconsistencies.md) | Mâu thuẫn; **đính chính `PROJECT_ANALYSIS.md`** | Trước khi trích dẫn tài liệu cũ |
| [18-technical-risks.md](18-technical-risks.md) | Rủi ro R1–R43 | Architecture, QA |
| [19-open-questions.md](19-open-questions.md) | Câu hỏi cần nhóm trả lời | Lập kế hoạch |
| [21-template-analysis.md](21-template-analysis.md) | Phân tích `TemplateDocument.docx` | Trước khi tạo bất kỳ báo cáo DOCX nào |
| [22-future-documents.md](22-future-documents.md) | Tài liệu có thể xây dựng, mức sẵn sàng | Lập kế hoạch tài liệu |
| [30-architecture-analysis.md](30-architecture-analysis.md) | Phân tích kiến trúc As-Is, To-Be, driver, quyết định | Báo cáo kiến trúc |
| [31-report-outline.md](31-report-outline.md) | Đề cương báo cáo, **chờ duyệt** | Báo cáo kiến trúc |
| [32-diagram-plan.md](32-diagram-plan.md) | Kế hoạch diagram | Báo cáo kiến trúc |
| [33-docx-plan.md](33-docx-plan.md) | Cách tạo và kiểm tra DOCX | Khi xuất báo cáo |

## Khi source code thay đổi

1. Chạy `git log 201e37e..HEAD --stat` để xem file đổi.
2. Tra bảng dưới, kiểm tra lại các kết luận liên quan.
3. Cập nhật "Mốc mã nguồn" ở file đã kiểm tra.

| Nếu đổi | Kiểm tra lại |
|---|---|
| `backend/routes/api.php`, `app/Http/Controllers/*` | 07, 10, 11, 12 |
| `backend/database/migrations/*` | 09 |
| `ai-service/**` | 08, 18 |
| `frontend/src/**` | 06, 10 |
| `docker-compose.yml`, `Dockerfile`, `nginx.conf`, `ci.yml` | 13 |
| `backend/tests/**`, `ai-service/tests/**` | 14 |
| Tài liệu trong `docs/` hoặc root | 16, 17 |

**Rủi ro R1–R43 có thể đã được sửa:** luôn kiểm tra lại code trước khi đưa rủi ro vào báo cáo chính thức.
