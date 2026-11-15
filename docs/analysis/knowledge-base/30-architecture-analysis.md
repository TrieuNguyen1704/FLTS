# 30. Phân tích kiến trúc (chuẩn bị báo cáo)

> Tài liệu làm việc, là nguồn cho báo cáo Architecture Design. **As-Is** được chứng minh từ code tại `201e37e`. **To-Be** chỉ gồm điều đã có trong tài liệu, hoặc được đánh dấu rõ "Đề xuất, cần nhóm quyết định". Chưa có To-Be chính thức trong repo.

## 1. Tổng quan kiến trúc

FLTS là nền tảng web gồm SPA Vue, API Laravel, 2 queue worker cùng codebase, dịch vụ AI FastAPI, MySQL, ChromaDB, chạy bằng Docker Compose và dùng Google Gemini. Đặc trưng: tác vụ AI chạy bất đồng bộ; AI service tách biệt không biết người dùng; nội dung có version và phải được giảng viên xuất bản; citation do server ánh xạ.

## 2. Yêu cầu kiến trúc

Không có SRS. Yêu cầu có ý nghĩa kiến trúc rút từ User Story và Proposal:

| Yêu cầu | Nguồn | Hệ quả kiến trúc |
|---|---|---|
| Sinh học liệu chỉ từ tài liệu nguồn, có truy vết | US-15–19, US-38 | Pipeline RAG, citation theo chỉ số |
| Giảng viên duyệt trước khi sinh viên thấy | US-24, nguyên tắc HITL | Version, con trỏ publish |
| Tác vụ dài không chặn web | Proposal §8.1 | Queue, worker, polling |
| Xử lý PDF, DOC, DOCX | US-12, US-30, US-31 | Bộ trích xuất trong AI service |
| 3 role, truy cập theo khóa | US-08, US-11 | Middleware và kiểm tra tài nguyên |
| Lưu kết quả học và phân tích | US-28, US-39, US-26 | Bảng attempt, event |
| Đánh giá thực nghiệm RAG | US-40–42 | **Chưa có** |

## 3. Architectural Drivers

### 3.1. Business Drivers (Proposal, Project Plan)

| ID | Driver | Nguồn |
|---|---|---|
| BD1 | Giảm công lặp lại của giảng viên | Proposal §Registration |
| BD2 | Giữ giảng viên kiểm soát nội dung | Proposal §8.3 |
| BD3 | Bám nguồn, truy vết được | Proposal |
| BD4 | Đánh giá thực nghiệm, không mặc định AI đúng | Proposal §8.1 |
| BD5 | Chi phí sinh viên, ưu tiên free tier | Proposal Bảng 7 |
| BD6 | Hoàn thành trong 03/09–05/12/2026 | Project Plan |

### 3.2. Quality Attributes (theo biểu mẫu mẫu)

Proposal §8.1 chọn: Performance, Security & Privacy, Scalability, Cost, Maintainability, AI output quality. Biểu mẫu yêu cầu `Response Measure`; **tài liệu không có số đo mục tiêu**. Dưới đây chỉ nêu dữ liệu đã có; ô cần nhóm chốt ghi rõ.

| ID | Thuộc tính | Stimulus | Architectural Elements | System Response (đọc code) | Response Measure |
|---|---|---|---|---|---|
| QA01 | **AI Output Quality, Groundedness** | Giảng viên yêu cầu sinh học liệu | `grounding.py`, `citations.py`, `quality.py`, `LearningObjectController@publish` | Chỉ nhận citation trong phạm vi nguồn; sửa tối đa 1 lần; từ chối nếu quality gate không đạt; giảng viên duyệt | **Cần nhóm chốt.** Nghiên cứu sẽ đo (PB41). Quy tắc có thật: 100% citation trong phạm vi |
| QA02 | **Performance, Responsiveness** | Yêu cầu xử lý tài liệu hoặc sinh học liệu | Queue, 2 worker, polling | Trả 202 ngay; tách queue | **Cần nhóm chốt.** Tài liệu ghi 135 ms cho request, 16 giây cho 3 câu (06/10). Giới hạn cấu hình: 600, 1.800 giây |
| QA03 | **Reliability, Recoverability** | 429, 503, lỗi giữa chừng | `ingestion.py`, `grounding.py`, retry, run | Checkpoint; retry giới hạn; cache theo batch; lưu lỗi; thử lại thủ công | **Cần nhóm chốt.** Có thật: retry không embed lại batch đã xong |
| QA04 | **Security, Access Control** | Truy cập trái quyền | `AuthenticateToken`, `EnsureRole`, kiểm tra tài nguyên, `require_service_token` | Từ chối 401, 403; ẩn đáp án; không lộ chẩn đoán | **Cần nhóm chốt.** Hiện có R1–R4, R6 |
| QA05 | **Privacy, Data Protection** | Tài liệu gửi ra cloud | `clean_text`, chỉ Laravel lưu file | Che email; chỉ gửi nội dung cần thiết | **Cần nhóm chốt**, R18 |
| QA06 | **Scalability** | Tăng người dùng, tài liệu | Tách service, queue | Tách được theo container; có giới hạn R12, R13, R41 | **Cần nhóm chốt.** Chưa đo tải |
| QA07 | **Cost Efficiency** | Quota Gemini giới hạn | Batch, checkpoint, cache, FSRS không dùng LLM | Giảm gọi lặp; **không có code đo token** | **Cần nhóm chốt** |
| QA08 | **Maintainability** | Thay đổi tính năng, model | Lớp `RagService`, schema, cấu hình model qua biến | Đổi model bằng biến; AI service đã tách module (PR #30) | **Cần nhóm chốt.** 67 + 61 test; hạn chế R27 |
| QA09 | **Usability** | Đợi tác vụ dài, xem nội dung lớn | Task Center, `MindmapViewer` | Trạng thái nền; mở dần sơ đồ | **Cần nhóm chốt** |

Mẫu có 6 QA. Đề xuất giữ 6–7 QA quan trọng nhất, ưu tiên QA01–QA04, QA06–QA08; gộp QA05 vào QA04 nếu muốn gọn.

## 4. Ràng buộc

### Business Constraints

| ID | Tiêu đề | Nội dung | Nguồn | Trạng thái |
|---|---|---|---|---|
| BC01 | Thời gian | 03/09–05/12/2026 | Plan | Rõ |
| BC02 | Nhân lực | 4 thành viên, 860 giờ | Plan | Rõ; Proposal có chỗ ghi 5 và 1.080 giờ |
| BC03 | Ngân sách | 2.120 USD | Plan, Context §15 | Proposal ghi 2.560 USD |
| BC04 | Kiểm duyệt bắt buộc | AI chỉ tạo nháp | Context §0 | Rõ |
| BC05 | Phạm vi MVP | Không PPT, OCR nâng cao, agent… | Context §6 | Rõ |
| BC06 | Quy trình | Scrum, 2 tuần | Plan | Rõ |
| BC07 | Bằng chứng | Mỗi thành viên có đóng góp code và bằng chứng | Context §0 | Rõ |
| BC08 | Sở hữu trí tuệ | Chỉ dùng tài liệu được phép | Proposal §8.3 | Không có kiểm soát kỹ thuật |
| BC09 | Dữ liệu nghiên cứu | Tài liệu DTU được phép dùng | Context §8 | Chờ tài liệu hóa |

### Technical Constraints

| ID | Tiêu đề | Nội dung | Nguồn |
|---|---|---|---|
| TC01 | Frontend | Vue 3, Vite | Proposal, code |
| TC02 | Backend | Laravel, PHP | Proposal, code |
| TC03 | AI service | Python, FastAPI | Proposal, code |
| TC04 | CSDL quan hệ | MySQL | Proposal, code |
| TC05 | CSDL vector | ChromaDB local | Context §28, code |
| TC06 | AI ngoài | Google Gemini | Context §28, code |
| TC07 | Vector | 768 chiều; đổi model phải re-index | README, `gemini.embed` |
| TC08 | Container | Docker Compose | Proposal, code |
| TC09 | Đầu vào | PDF, DOC, DOCX; PDF scan không hỗ trợ | Proposal, `rag_pipeline` |
| TC10 | Upload | 10 MB | `nginx.conf`, `backend/Dockerfile` |
| TC11 | Trình duyệt | Chrome, Edge, CocCoc, Firefox | Proposal §4.3; chưa kiểm chứng |
| TC12 | Giao tiếp | REST/HTTP, JSON, multipart; không gọi FastAPI từ trình duyệt | Code |
| TC13 | Quota | Gemini free tier | Context §48 |
| TC14 | Cấu hình cổng | 8080, 8000, 8001, 8002, 3306, 8025 | `docker-compose.yml` |

## 5. Quyết định kiến trúc

**Chỉ các quyết định có ghi nhận** được coi là đã xác minh. "Suy ra từ code" nghĩa là thấy kết quả, chưa thấy tài liệu quyết định; **cần nhóm xác nhận lý do trước khi đưa vào báo cáo**.

| ID | Quyết định | Lý do được ghi | Hệ quả | Nguồn | Trạng thái |
|---|---|---|---|---|---|
| AD01 | Tách Laravel và FastAPI | Tách nghiệp vụ và AI, cho phép phát triển độc lập | Cần token nội bộ, hợp đồng ngầm | Proposal §8.1, §9 | Ghi nhận |
| AD02 | Dùng Gemini thay OpenAI | Quyết định project lead; lý do chi tiết không ghi | Phụ thuộc quota | Context §26, §28 | Ghi nhận |
| AD03 | Dùng ChromaDB local | Vertical slice | Không có xác thực trong Compose | Context §28 | Ghi nhận |
| AD04 | Model `gemini-3.5-flash-lite` | Tương thích free tier, qua kiểm thử JSON schema; **không phải cam kết** | Cần benchmark nếu đổi | Context §48 | Ghi nhận |
| AD05 | Hàng đợi database, 2 worker | Tránh timeout cURL 600 giây; xử lý tài liệu không chặn Quiz | Không cần Redis; hiệu năng queue hạn chế | Context §33, `AntigravityTask` §12 | Ghi nhận |
| AD06 | Trả 202 và polling, không WebSocket | Như trên; danh sách "chưa có" nêu WebSocket | Độ trễ thấp yêu cầu poll | Context §33, Guide §9 | Ghi nhận |
| AD07 | Citation bằng chỉ số do server ánh xạ | Sửa lỗi `UNGROUNDABLE_CITATION` | Model không tự tạo nguồn | Context §31 | Ghi nhận |
| AD08 | Lớp staging Chroma cho checkpoint | Tiết kiệm quota khi retry | Tốn thêm dung lượng, khóa trong tiến trình | `RAG_INGESTION_RELIABILITY` | Ghi nhận |
| AD09 | Map-reduce có cache cho toàn tài liệu | Top-K không phủ đủ giáo trình | Nhiều lượt gọi, chậm | `LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE`, Context §49 | Ghi nhận |
| AD10 | Contract Mindmap dạng path phẳng | Model nhẹ trả `children` rỗng với schema đệ quy | Server dựng cây | `LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE`, Context §51 | Ghi nhận |
| AD11 | Con trỏ `published_version_id`, Quiz materialize theo version | Publish không ảnh hưởng bài làm cũ | Quiz hai dạng lưu trữ | `PRIORITY_3_4` | Ghi nhận |
| AD12 | FSRS qua FastAPI, thư viện `fsrs` | Thuật toán xác định, không dùng quota | Flashcard review phụ thuộc AI service | Context §38 | Ghi nhận |
| AD13 | Token tự quản lý, một token mỗi tài khoản | **Lựa chọn demo tạm thời**, không phải quyết định production | R14 | Context §24, README | Ghi nhận là tạm thời |
| AD14 | Upload 10 MB | **Lựa chọn demo** | R33 liên quan | Context §24 | Ghi nhận là tạm thời |
| AD15 | Tách `ai-service/main.py` thành package | Khoảng 2.300 dòng; không đổi hành vi | Dễ bảo trì | `SESSION_HANDOVER` phiên 02 | Ghi nhận |
| AD16 | Quiz chuẩn hóa; Flashcard, Mindmap, Slide lưu JSON | Xem `SPRINT_4_EXECUTION_PLAN` "polymorphic" | Khó truy vấn nội dung | Plan Sprint 4 | Ghi nhận một phần |
| AD17 | Vue không dùng Pinia, UI framework | Không thêm package ngoài phạm vi (Context, Sprint 4) | Store tự viết | `SPRINT_4_EXECUTION_PLAN` §7 | Suy ra |
| AD18 | Admin không sửa nội dung | Giữ quyền giảng viên | | `ADMIN_CONTROL_CENTER_STATUS` | Ghi nhận |
| AD19 | Dùng cùng codebase cho API, worker | Thấy trong Compose | Dễ triển khai, chung CSDL | `docker-compose.yml` | Suy ra |
| AD20 | Một tiến trình Uvicorn, khóa trong tiến trình | Tài liệu nêu giới hạn này | Không mở rộng ngang | `RAG_INGESTION_RELIABILITY` §4 | Ghi nhận |

## 6. Cấu trúc hệ thống

Xem `05-system-architecture.md` mục 2, 3. Ba mức view theo mẫu:

- **C&C:** thành phần runtime và connector theo `32-diagram-plan.md` mục D2-CC, đặc tả ở `/mnt/e/NCKH/FLTS_diagrams/CC-view/v2/CC-view-spec.md`. C4 Container (D2) chỉ là hình bổ trợ, không thay thế C&C View.
- **Module:** Vue (views, components, stores, services), Laravel (controllers, middleware, jobs, services, models), FastAPI (routers, generators, services, schemas, pipeline).
- **Allocation:** 8 container trên một máy, 4 volume.

## 7. Ranh giới ứng dụng và dịch vụ

| Ranh giới | Kiểm soát | Bằng chứng |
|---|---|---|
| Trình duyệt ↔ Web | HTTP local; không TLS | `nginx.conf` |
| Web ↔ API | Proxy; bearer | `nginx.conf`, `AuthenticateToken` |
| API ↔ AI | Token nội bộ; không truyền thông tin người dùng | `RagService`, `security.py` |
| AI ↔ Chroma | Không xác thực | `vector_store.py` |
| AI ↔ Gemini | API key; nội dung tài liệu đi ra ngoài | `gemini.py` |
| Worker ↔ dữ liệu | Chung MySQL, volume | Compose |

## 8. Tương tác thành phần

Xem `12-business-flows.md`: F4 (xử lý tài liệu), F5 (sinh học liệu), F6 (duyệt), F7, F8 (học).

## 9. Kiến trúc dữ liệu

Xem `09-database-design.md`. Điểm cần nêu trong báo cáo:

- 3 kho: MySQL (nguồn sự thật), Chroma (phục vụ truy xuất), file (nguồn gốc); thêm SQLite (cache).
- Dòng dữ liệu: File → text → chunk → (MySQL + Chroma) → prompt → JSON → version → Quiz chuẩn hóa → bài làm, sự kiện → báo cáo.
- Nhất quán nhiều kho: staging, promote, commit MySQL, finalize, bù trừ.
- Version bất biến theo nguyên tắc, chỉ thêm mới.
- Lưu giữ: run cũ không dọn; cache không TTL; không có chính sách xóa.

## 10. Kiến trúc bảo mật

Xem `11-auth-authorization.md`. As-Is gồm: bearer + hash, RBAC 3 role, kiểm tra tài nguyên, token nội bộ fail-closed, che email, thông điệp lỗi an toàn, audit.

Khoảng trống: TLS, rate limit, xác minh email, hạn token, CSRF không áp dụng do dùng bearer, bảo vệ cổng nội bộ, quản lý secret, sao lưu.

## 11. Kiến trúc triển khai

**As-Is:** `13-infrastructure-deployment.md`. Một máy, Docker Compose, cấu hình local.

**To-Be:** repo **không có** thiết kế triển khai thật; Project Plan chỉ yêu cầu link hosting và QA có "Deployment Verification". Xem mục 13.

## 12. Rủi ro và giới hạn

Xem `18-technical-risks.md`. Rủi ro kiến trúc nên đưa vào báo cáo:

| Nhóm | Mục |
|---|---|
| Triển khai, bảo mật | R1–R4, R14 |
| Điểm lỗi đơn, mở rộng | R12, R13, R41; một máy |
| Phụ thuộc bên ngoài | R16 |
| Chất lượng AI, đánh giá | R5, R36, R10, R9 |
| Nhất quán dữ liệu | R11, R24, R29 |
| Bảo trì | R15, R27, R39; hợp đồng ngầm (`15` mục 6) |

**Lỗi hành vi cục bộ** (R7, R30–R32, R34) nên được báo riêng trong danh sách lỗi, không phải rủi ro kiến trúc; trừ khi nhóm muốn nêu.

## 13. As-Is và To-Be

| Khía cạnh | As-Is (có bằng chứng) | To-Be đã có trong tài liệu | Đề xuất, **cần nhóm quyết định** |
|---|---|---|---|
| Triển khai | Compose local | "Final Web Application, Link Hosting/Deployment" (Plan §11); hosting TBD | Chọn VPS hoặc cloud; TLS qua reverse proxy; chỉ mở 80/443 |
| Bảo mật | Bearer tự quản lý, không rate limit | README, Context §24 nêu đây không phải production | Sanctum hoặc token có hạn; `throttle`; bỏ seed demo ở production; secret từ môi trường |
| Thực thi | `artisan serve`, 1 Uvicorn | | PHP-FPM hoặc tương đương |
| Mở rộng worker | 1 worker mỗi queue, khóa trong tiến trình | `RAG_INGESTION_RELIABILITY` §4: nhiều worker cần distributed lock | Redis hoặc database lease; chỉnh `retry_after` |
| Vector | Chroma local | Proposal nêu có thể khác; hiện đã chốt Chroma | Giữ |
| Model | `gemini-3.5-flash-lite` | Context §48: benchmark khi có billing | Theo kết quả nghiên cứu |
| Truy xuất | Đa dạng + lân cận | US-37: có cơ chế so sánh | Thêm re-ranker nếu nghiên cứu cho thấy cần |
| Đánh giá | Không có | PB40–42 | Module thí nghiệm, log cấu hình |
| Thông báo | Polling | Guide §9: chưa có WebSocket | Giữ, nếu không cần thiết |
| Tài liệu scan | Không hỗ trợ | Ngoài phạm vi MVP | Future work |
| Giám sát | Log file | QA & Stabilization | Theo mức triển khai |
| CI/CD | CI 3 job | "CI/CD foundation" | Thêm Pytest; CD nếu có môi trường |

Báo cáo nên trình bày To-Be **ngắn, gắn nhãn đề xuất**, tránh tạo ấn tượng đó là cam kết.
