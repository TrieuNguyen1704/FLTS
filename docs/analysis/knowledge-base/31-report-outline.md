# 31. Đề cương báo cáo Architecture Design Document

> **Trạng thái: chờ duyệt. Chưa tạo DOCX.**
> Giữ nguyên khung 7 mục của mẫu (`21-template-analysis.md` §5). Các nội dung yêu cầu thêm được đặt thành **mục con trong mục 5 và một mục 6 mới**, để không phá thứ tự của mẫu. Các mục đánh dấu ➕ không có trong mẫu.

## Phần đầu (theo mẫu)

Bìa → PROJECT INFORMATION → DOCUMENT NAME → REVISION HISTORY → DOCUMENT APPROVALS → TABLE OF CONTENTS → LIST OF FIGURES → ➕ LIST OF TABLES.

| Thông tin | Đề xuất | Cần xác nhận |
|---|---|---|
| Tên file | `C1SE32_ArchitectureDesign_FLTS_ver1.0.docx` | |
| Header | `Capstone project 1 - Architecture Design Document v1.0 - FLTS` | |
| Bảng ký | Mentor, Scrum Master, 3 Developer | Q7 |
| Mã sinh viên | Chưa có trong repo | Nhóm cung cấp |

## Mục lục chi tiết và nội dung

### 1. Introduction

| Mục | Nội dung | Nguồn KB |
|---|---|---|
| 1.1 Purpose | Mục đích, đối tượng đọc, phạm vi | |
| 1.2 Documents references | Bảng: Proposal 1.1, Plan 1.0, User Story 1.1, Sprint workbook, tài liệu chuyên đề | 16 |
| ➕ 1.3 Evidence and conventions | Mốc `201e37e`; ý nghĩa As-Is, To-Be; nhãn mức xác minh | README |

### 2. Project Statement

| Mục | Nội dung | Nguồn |
|---|---|---|
| 2.1 Project definition | FLTS là gì | 01 |
| 2.2 Business needs / User needs | Giảng viên, sinh viên, quản trị | 01, Proposal |
| 2.3 Project Goal | Ba mục tiêu trong Proposal | Proposal |

### 3. Architecture Drivers

| Mục | Nội dung | Nguồn | Bảng, Hình |
|---|---|---|---|
| 3.1 High-level requirements | Tóm tắt nhóm chức năng, trỏ User Story; có cột trạng thái | 02 | Bảng 1 |
| ➕ 3.1.1 Architecturally significant requirements | Yêu cầu tác động kiến trúc | 30 §2 | Bảng 2 |
| 3.2 System Overview | | | |
| 3.2.1 System Context | Dẫn lại Figure 1 của Proposal, không vẽ lại | 32 D1 | Hình 1 |
| 3.2.2 System Context description | Tác nhân, luồng; theo cách viết của mẫu | 01, 05 | |
| 3.3 Quality Attributes | Mỗi QA một bảng 11 trường của mẫu | 30 §3.2 | Bảng QA01–QA07 |

### 4. Constraints

| Mục | Nội dung | Bảng |
|---|---|---|
| 4.1 Business Constraints | BC01–BC09, mỗi mục một bảng ID, Title, Description | 30 §4 |
| 4.2 Technical Constraints | TC01–TC14 | 30 §4 |

### 5. High-Level Architecture

Mỗi view theo khung của mẫu: Hình → Prose → Bảng Role/Responsibility.

| Mục | Nội dung | Nguồn | Hình |
|---|---|---|---|
| 5.1 Component and Connector view | Thành phần runtime, phân hệ, connector và kiểu giao tiếp; thêm bảng connector. Không dùng C4 Container thay thế | 05, 13, 32 D2-CC | Hình 2 |
| 5.2 Module view | Một hình tổng cho 3 codebase (D3 v2); prose ➕ tách 5.2.1 Frontend, 5.2.2 Backend, 5.2.3 AI Service | 06, 07, 08, 15, 32 D3 | Hình 3 |
| 5.3 Allocation View | Container, cổng, volume; As-Is | 13 | Hình 4 |
| ➕ 5.4 Runtime views | Xử lý tài liệu; sinh và xuất bản học liệu | 12 | Hình 5, 6 |
| ➕ 5.5 Data Architecture | Các kho, dòng dữ liệu, nhất quán, ERD tổng quát; chi tiết để Database Design | 09, 30 §9 | Hình 7, Bảng |
| ➕ 5.6 Security Architecture | Ranh giới, xác thực, phân quyền, ma trận quyền, khoảng trống | 11, 30 §7, §10 | Hình 8, Bảng |

### ➕ 6. Architectural Decisions, Risks and Evolution

| Mục | Nội dung | Nguồn |
|---|---|---|
| 6.1 Architectural Design Decisions | Bảng AD01–AD20, có lý do, hệ quả, nguồn | 30 §5 |
| 6.2 As-Is Architecture Summary | Tóm tắt, điểm mạnh | 30 §1, 05 §5 |
| 6.3 To-Be Architecture | Bảng so sánh; nhãn "Proposed" | 30 §13 |
| 6.4 Architecture Risks and Limitations | Bảng rủi ro: mô tả, tác động, biện pháp đề xuất, trạng thái | 18, 30 §12 |

### 7. References

Theo mẫu (danh sách). Đề xuất dùng IEEE như Proposal: Docker, Laravel, Vue, FastAPI, ChromaDB, Gemini, FSRS, Lewis et al. về RAG, C4 hoặc SEI nếu trích dẫn.

### 8. Attachment

Bảng No., File Name: Database Design, Product Backlog, mã nguồn diagram, C4 Container Diagram (D2, hình bổ trợ).

> Mẫu đánh số References là 6, Attachment là 7. Vì thêm mục 6, chúng thành 7, 8. **Phương án thay thế** để giữ đúng số của mẫu: đưa toàn bộ mục 6 thành 5.7–5.10. Khuyến nghị giữ mục 6 riêng cho dễ đọc.

## Bảng biểu dự kiến

| # | Bảng | Mục |
|---|---|---|
| 1 | Tài liệu tham chiếu | 1.2 |
| 2 | Yêu cầu chức năng cấp cao | 3.1 |
| 3 | Yêu cầu có ý nghĩa kiến trúc | 3.1.1 |
| 4–10 | Quality Attribute QA01–QA07 | 3.3 |
| 11–19 | Business Constraint | 4.1 |
| 20–33 | Technical Constraint | 4.2 |
| 34 | Thành phần C&C | 5.1 |
| 35 | Connector | 5.1 |
| 36–38 | Module Frontend, Backend, AI | 5.2 |
| 39 | Phân bổ container | 5.3 |
| 40 | Kho dữ liệu | 5.5 |
| 41 | Ma trận quyền | 5.6 |
| 42 | Ranh giới tin cậy | 5.6 |
| 43 | Quyết định kiến trúc | 6.1 |
| 44 | As-Is, To-Be | 6.3 |
| 45 | Rủi ro | 6.4 |

Có thể gộp Constraint thành một bảng để giảm độ dài; mẫu tách từng bảng. **Khuyến nghị gộp mỗi nhóm thành 1 bảng** để gọn, cần duyệt.

## Những nội dung cần xác minh thêm trước khi xuất

| Nội dung | Vì sao | Cách làm |
|---|---|---|
| Response Measure của QA | Mẫu yêu cầu, tài liệu không có | Nhóm chốt, hoặc ghi "To be measured" kèm dữ liệu quan sát |
| Lý do các quyết định "Suy ra" | Không suy đoán | Nhóm xác nhận AD17, AD19 |
| Kết quả test tại `201e37e` | Dẫn số liệu | Chạy, hoặc ghi rõ ngày và nguồn |
| Có giữ R7, R29, R31… | Có thể được sửa trước khi nộp | Q8 |
| To-Be | Không có tài liệu | Q4 |
| Thông tin nhóm, mã sinh viên, chữ ký | Không có trong repo | Nhóm |
| Ngôn ngữ | | Q2 |

## Độ dài ước tính

25–35 trang A4 (mẫu Architecture 22 trang). Đây là ước lượng, chưa render.
