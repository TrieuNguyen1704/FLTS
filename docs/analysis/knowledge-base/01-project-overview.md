# 01. Tổng quan dự án

## Định danh

| Mục | Nội dung | Nguồn |
|---|---|---|
| Tên hiện dùng | FLTS: A RAG-Based Learning Content Generation Platform for Flipped Learning | `PROJECT_CONTEXT.md` §2 |
| Tên khác đang tồn tại | Teaching And Learning Support System Based On The Flipped-Learning Method; Flipped Learning Teaching System | Project Plan, Proposal, `README.md` (xem 17) |
| Học phần | C1SE.32, Capstone Project 1, CMU-SE 450, International School, Đại học Duy Tân | `PROJECT_CONTEXT.md` §2 |
| Thời gian | 03/09/2026 – 05/12/2026 | Project Plan |
| Nhóm | 4 thành viên, Scrum. Phân vai và liên hệ: `PROJECT_CONTEXT.md` §3, `SESSION_HANDOVER.md` §2 | |

## Vấn đề

Theo Proposal §Registration: Flipped Learning yêu cầu sinh viên tự học trước giờ lên lớp, nhưng giảng viên tốn nhiều công lặp lại để chuyển tài liệu tĩnh thành học liệu tự học. Dùng trực tiếp LLM có thể sinh nội dung ngoài tài liệu nguồn, giảm khả năng truy vết và tăng chi phí token.

## Giải pháp

Nền tảng web sinh **bản nháp** học liệu từ tài liệu của giảng viên bằng RAG bám nguồn, có giảng viên kiểm duyệt trước khi xuất bản (Human-in-the-Loop). Bốn loại: Quiz, Flashcard, Mindmap, Interactive Slide.

Đóng góp mà Proposal §13 nêu: không phải việc sinh quiz đơn lẻ, mà là **tích hợp** RAG bám nguồn, 4 loại học liệu, kiểm duyệt, không gian học, analytics cơ bản và đánh giá thực nghiệm vào một quy trình.

Sản phẩm tương tự được Proposal đề cập: NotebookLM, Quizlet, LMS truyền thống.

## Tác nhân

| Tác nhân | Vai trò | Trạng thái |
|---|---|---|
| Lecturer | Chủ nội dung, kiểm duyệt | `IMPLEMENTED` |
| Student | Dùng học liệu đã xuất bản | `IMPLEMENTED` |
| Administrator | Tài khoản, role, giám sát | `IMPLEMENTED`; không sửa nội dung khóa học |
| Cloud AI Service | Embedding, LLM | `IMPLEMENTED` (Google Gemini) |
| Researcher | Dataset, ground truth, thí nghiệm | `DOCUMENTED_ONLY` |

## Phạm vi

**Trong phạm vi MVP** (`PROJECT_CONTEXT.md` §6): tài khoản, RBAC, khóa học, tài liệu PDF/DOC/DOCX, pipeline RAG, 4 loại học liệu, kiểm định đầu ra, quy trình duyệt, không gian học, sự kiện và analytics cơ bản, gói đánh giá nghiên cứu.

**Ngoài phạm vi:** PPT/PPTX, OCR nâng cao, nhận dạng chữ viết tay, multimodal phức tạp, huấn luyện mô hình, LLM cục bộ quy mô production, agentic AI, Knowledge Graph RAG, học tập thích ứng đầy đủ.

## Mốc thời gian

Theo Project Plan (qua `PROJECT_CONTEXT.md` §10):

| Giai đoạn | Thời gian | Nội dung |
|---|---|---|
| Start-up & Requirements | 03/09 – 24/09 | Plan, yêu cầu, kiến trúc, DB/API, UI, test strategy |
| Sprint 1 | 25/09 – 08/10 | Auth, RBAC, khóa học, upload |
| Sprint 2 | 09/10 – 22/10 | RAG vertical slice |
| Midterm | 27/10 – 30/10 | Báo cáo giữa kỳ |
| Sprint 3 | 23/10 – 05/11 | Quiz, Flashcard, duyệt, không gian sinh viên |
| Sprint 4 | 06/11 – 19/11 | Mindmap, Slide, analytics, dataset, đánh giá |
| QA & Stabilization | 20/11 – 29/11 | Kiểm thử, sửa lỗi, xác minh triển khai |
| Final Release | 30/11 – 05/12 | Xác nhận cuối, kết quả nghiên cứu, nộp |

**Quan sát:** code đi trước kế hoạch. Theo Git và tài liệu, phần lớn chức năng Sprint 3 và 4 đã có từ tháng 10. Phần chưa có là gói nghiên cứu (đến hạn Sprint 4).

Mốc khảo sát (04/11/2026) nằm trong Sprint 3 theo kế hoạch. Trạng thái Midterm: `UNKNOWN` (xem 19).

## Hiện trạng tóm tắt

| Nhóm | Trạng thái |
|---|---|
| Chức năng sản phẩm | Có code cho PB01–PB39; PB22, PB34 một phần (xem 02) |
| Nghiên cứu PB40–42 | Không có artifact |
| Kiểm thử tự động | 67 PHPUnit, 61 Pytest đếm tĩnh; không có test frontend |
| Triển khai production | Không có; chỉ Docker Compose local |
| Tài liệu thiết kế chính thức | Không có trong repo (SRS, SAD, DB Design, API Spec, Test Plan) |
