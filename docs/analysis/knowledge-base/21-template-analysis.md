# 21. Phân tích bộ mẫu tài liệu

> Nguồn: `sample_document/TemplateDocument.docx` (5,4 MB). Người dùng gọi là `TempleteDocument.docx`; **tên thực tế là `TemplateDocument.docx`**.
> Phương pháp: phân tích trực tiếp OOXML bằng thư viện chuẩn Python (`zipfile`, `xml.etree`). Máy không có python-docx, LibreOffice, Word, nên **chưa xem được bố cục đã render**.
> File này không chép thông tin cá nhân của nhóm tham chiếu.

## 1. Bản chất file

- Một file duy nhất ghép **14 tài liệu** của dự án tham chiếu KaizenStream (nhóm C2SE.44, "Capstone Project 2"). `SESSION_HANDOVER.md` §5 ghi 13 mẫu, đếm thực tế là 14.
- Đây là **tài liệu mẫu đã điền nội dung**, không phải template trống. Toàn bộ nội dung KaizenStream phải được thay thế, không được giữ lại.
- **Có dấu hiệu là bản chuyển đổi từ PDF sang Word** (suy luận từ cấu trúc, không có metadata xác nhận):

| Dấu hiệu | Số liệu |
|---|---|
| Field trong `document.xml` (TOC, SEQ, PAGE…) | **0** |
| Mục lục và danh sách hình | Text tĩnh, số trang gõ tay, bọc `w:hyperlink` tới `_bookmark*` |
| Caption | Không có style Caption, không có SEQ; đoạn thường, gõ tay "Figure 1:" |
| Style được định nghĩa | Chỉ 16; không có Caption, Header, Footer, TableGrid, TOC3 |
| Header, footer | Đặt trong textbox (`wps`) neo theo trang; 2 lớp text trùng do `mc:AlternateContent` |
| Section | **333**; tách trang bằng section |
| Table style | Không dùng; border và shading gán trực tiếp |
| Bảng dài | Bị cắt thành nhiều bảng rời theo trang (ví dụ QA01 gồm 2 bảng), không dùng hàng tiêu đề lặp lại |
| Khác | 201 drawing, 99 pict, 276 shape, 14 group, 0 chart gốc, 0 comment, 0 tracked change |

**Hệ quả:** không nên sao chép XML của template để làm báo cáo mới. Nên **dựng lại file Word sạch mô phỏng hình thức** của mẫu, dùng style, TOC, caption và số trang thật.

## 2. Danh mục tài liệu trong file

Vị trí tính theo chỉ số phần tử con của `w:body` (tổng 3.073).

| # | Tài liệu | Vị trí | Bảng | Đoạn có ảnh | Header | Khổ giấy |
|---|---|---|---|---|---|---|
| 0 | Bìa chung | 0–27 | 1 | 1 | Không | A4 |
| 1 | Proposal | 28–268 | 20 | 2 | Proposal Document v1.2 | A4 |
| 2 | Project Plan | 269–435 | 24 | 1 | Project Plan Document v1.2 | Letter |
| 3 | User Story | 436–692 | 38 | 0 | User Story Document v1.2 | A4 |
| 4 | Product Backlog | 693–737 | 12 | 2 | Product Backlog Document v1.2 | A4, phần bảng A3 ngang |
| 5 | Sprint Backlog | 738–795 | 13 | 6 | Sprint Backlog Document v1.2 | A4, phần bảng A3 ngang |
| 6 | **Architecture Design** | 796–1043 | 38 | 4 | Architecture Design Document v1.2 | A4, có trang A3 dọc và A4 ngang |
| 7 | Database Design | 1044–1352 | 36 | 2 | Database Design Document v1.2 | A4, có A3 ngang |
| 8 | UI Design | 1353–1640 | 50 | 24 | User Interface Design Document v1.2 | A4 |
| 9 | Test Plan | 1641–1838 | 23 | 0 | Test Plan Document v1.2 | A4 |
| 10 | Test Case | 1839–2009 | 79 | 0 | Test Case v1.2 | A4, phần bảng Letter |
| 11 | Code Standard | 2010–2491 | 4 | 60 | Code Standard Document v1.1 | A4 |
| 12 | Technologies Stack | 2492–2827 | 5 | 0 | Technologies Stack Document v1.1 | A4 |
| 13 | Team Meeting | 2828–2900 | 14 | 0 | Team Meeting Document v1.2 | Letter |
| 14 | Team Reflection | 2901–3073 | 9 | 0 | Team Reflection Document v1.2 | Letter |

## 3. Khung chung của mỗi tài liệu

1. **PROJECT INFORMATION**: bảng 4 cột, 13 hàng (Project acronym, Project Title, Start/End Date, Lead Institution, Project Mentor, Scrum master & liên hệ, Partner Organization, Project Web URL, Team members).
2. **DOCUMENT NAME**: bảng (Document Title, Author(s), Role, Date, File name).
3. **REVISION HISTORY**: bảng (Version, Author(s), Date, Description).
4. **DOCUMENT APPROVALS**: câu dẫn "The following signatures are required for approval of this document." và bảng 3 cột (Tên/ID/vai trò, Signature, Date).
5. **TABLE OF CONTENTS**; tùy tài liệu có thêm **LIST OF FIGURES**, **LIST OF TABLES**.
6. Nội dung, đánh số trang từ 1 tại phần nội dung.
7. Quy ước tên file: `C2SE.44_<Tên>_KS_ver1.2.docx`; với FLTS, mẫu tương ứng là `C1SE32_<Tên>_FLTS_ver<x>.docx` (`docs/reference/` đang dùng dạng gần như vậy).

## 4. Định dạng

| Thành phần | Quy cách đo được |
|---|---|
| Font | Times New Roman toàn tài liệu; Calibri chỉ ở Heading2, Heading3 (mảnh thừa từ Excel) |
| Tiêu đề bìa (Title) | 20 pt đậm, canh giữa |
| Heading1 (TABLE OF CONTENTS…) | 16 pt đậm, canh giữa |
| Heading4 (PROJECT INFORMATION…) | 13 pt đậm, canh giữa |
| Heading5 (mục cấp 1, 2) | 13 pt đậm |
| Heading6 (mục cấp 3) | 13 pt đậm nghiêng |
| Thân bài (BodyText) | 13 pt; thường canh đều |
| TOC | 12 pt đậm, tab phải có dấu chấm |
| Numbering | `%1.`, `%1.%2.`, `%1.%2.%3.`; cấp 4 gạch đầu dòng `-`, cấp 5 `•` |
| Caption | 13 pt; "Figure n:" đậm, nội dung nghiêng, canh giữa, **nằm dưới hình** |
| Bảng | Viền đơn đen 0,5 pt; bố cục fixed; ô tiêu đề nền xám `ADAAAA`, chữ đậm 13 pt |
| Lề (Architecture) | Trái khoảng 2,75 cm, phải khoảng 1,25 cm, trên khoảng 2,33 cm, dưới khoảng 2 cm |
| Header | "Capstone project 2 - Architecture Design Document v1.2 - KaizenStream", phía trên trang |
| Footer | Số trang canh giữa |

Lề khác nhau giữa các tài liệu là hệ quả của chuyển đổi, không phải yêu cầu có chủ đích. Chữ thẳng hàng phải và lề phải hẹp không thấy được giải thích trong mẫu.

## 5. Architecture Design Document: phân tích chi tiết

### 5.1. Cấu trúc

```text
1. Introduction
   1.1 Purpose
   1.2 Documents references          (bảng: No., Reference)
2. Project Statement
   2.1 Project definition
   2.2 Business needs / User needs
   2.3 Project Goal
3. Architecture Drivers
   3.1 High-level requirements        (trỏ sang Product Backlog)
   3.2 System Overview
       3.2.1 System Context           (Figure 1)
       3.2.2 System Context description (actor, luồng tương tác)
   3.3 Quality Attributes             (QA01..QA06)
4. Constraints
   4.1 Business Constraints           (BC01..BC09)
   4.2 Technical Constraints          (TC01..TC08)
5. High-Level Architecture
   5.1 Component and Connector view   (Figure 2, Prose, bảng Role/Responsibility)
   5.2 Module view                    (Figure 3, Prose, bảng Role/Responsibility)
   5.3 Allocation View                (Figure 4, Prose, bảng Role & Responsibilities)
6. References
7. Attachment                         (bảng: No., File Name)
```

Có LIST OF FIGURES, không có LIST OF TABLES.

### 5.2. Biểu mẫu Quality Attribute (bảng 2 cột)

`ID`, `Title`, `Quality Attribute`, `Stakeholder Role`, `Source(s) of Stimulus`, `Stimulus`, `Relevant Environment Conditions`, `Architectural Elements`, `System Response`, `Response Measure(s)`, `Associated Risks`.

Đây là dạng **kịch bản chất lượng** kiểu SEI. Sáu QA trong mẫu: Performance, Scalability, Reliability, Security, Maintainability, Usability.

### 5.3. Biểu mẫu Constraint (bảng 2 cột)

`ID`, `Title`, `Description`. Mã `BC..` cho nghiệp vụ, `TC..` cho kỹ thuật.

### 5.4. Khung mỗi view

Hình → caption → **"Prose:"** (giải thích) → bảng `Role | Responsibility`.

### 5.5. Ký pháp diagram

| Hình | Ký pháp | Ghi chú |
|---|---|---|
| System Context (Figure 1) | Hình tròn = hệ thống; chữ nhật = actor; mũi tên có nhãn; có legend | `image2.png` (chính sơ đồ) + `image54.png` (legend) |
| C&C view (Figure 2) | Component UML kiểu draw.io; container có tab cam; đường liền có nhãn, có legend | `image55.png` |
| Module view (Figure 3) | Module biểu tượng component; container tab cam; **đường đứt "Use"**; có legend | `image56.png` |
| Allocation view (Figure 4) | UML Deployment: node 3D, cloud, cổng từng service, external services | `image57.png` |

**Quan sát:** tên module trong `image56.png` (Job Page, Resume Builder, Gemini API…) không khớp đoạn Prose của KaizenStream, và nhãn container bị trống. Ảnh này có vẻ lấy từ dự án khác; **không nên coi là mẫu nội dung**, chỉ tham khảo ký pháp.

### 5.6. Khoảng trống của mẫu so với yêu cầu báo cáo FLTS

Yêu cầu của người dùng rộng hơn mẫu. Các phần chưa có khung sẵn: Architectural Design Decisions, Data Architecture, Security Architecture, As-Is/To-Be, Architecture Risks. Xem đề xuất ở `31-report-outline.md`.

## 6. Tóm tắt cấu trúc các tài liệu khác (để tái sử dụng)

| Tài liệu | Mục lớn | Biểu mẫu đặc trưng |
|---|---|---|
| Proposal | Project Title, Overview, Background, Proposed Solution (context diagram), Related Works, Objectives & Deliverables, Methodology & Tools, Timeline, Team, Risk, Budget, Constraints, Conclusion, References, Product requirements | Figure Scrum Process; "Guidelines for Acceptance" |
| Project Plan | Introduction, Team Organization (role, communication), Development Process, Schedule & Cost (Resources, Total Cost), Project Risk, Deliverables | Bảng Role/Responsibility/Name; Audience/Topic/Frequency/Method; rủi ro + Mitigation |
| User Story | Mỗi story một mục | Bảng: ID, As a/I want/so that, tên + Priority, Actor + Acceptance Criteria; caption "Table n." |
| Product Backlog | Scrum Project, Product Backlog | Bảng ngang A3 11 cột: Id, Heading, As a, I want to, so that, Acceptance Criteria, Priority, Sprint No, Estimate… |
| Sprint Backlog | Sprint Backlog, Burn up Chart | Bảng ngang 40 cột theo ngày; burn-up; tỷ lệ đóng góp |
| Database Design | Purpose, Scope, giới thiệu DBMS, lý do chọn, Database Diagram (ERD, Table Relationship), Database Design for Sprint (mỗi bảng một mục), Hardware/software Requirements | Bảng: Id, Field, Type, Constrain, Description; LIST OF TABLES |
| UI Design | Purpose, Interface Design (mỗi màn hình một mục) | Ảnh + bảng: ID, Condition, Control Type, Target, Notes |
| Test Plan | Purpose, Limit, References, Test outline, requirement, strategy, type, tools, Pass/fail, Test source, schedule | Bảng Id, Function, Test case type, Note |
| Test Case | Mỗi module một cụm | Thông tin module; bảng 8 cột: Test Case ID, Description, Precondition, Test Steps, Test Data, Expected, Actual, Status; bảng tổng Pass/Fail/Pending/Total |
| Code Standard | Classes, Naming, Alignment, Props, Methods, Imports, TypeScript… (React/TS) | Chủ yếu ảnh ví dụ code; cần viết lại cho Laravel, Python, Vue |
| Technologies Stack | Introduction (Purpose, Objectives, Audience, Acronyms), Main Decisions, Programming Language, Databases, Development Stack, Version Control, Deployment | Mỗi công nghệ một mục có lý do chọn |
| Team Meeting | Mỗi cuộc họp một mục | Bảng "Meeting Information" 4 cột |
| Team Reflection | Mỗi thành viên một mục | 5 câu hỏi cố định về bài học, phần làm tốt nhất, phần thích và không thích, đề xuất cải tiến |

## 7. Giới hạn của phân tích

| Nội dung | Mức kiểm tra | Cách kiểm tra đầy đủ |
|---|---|---|
| Thân tài liệu | **Trích xuất tự động 100%** vào bản tạm; **đọc từng dòng** chỉ phần Architecture, các phần khác đọc mục lục, thống kê và mẫu đại diện | Đọc thêm khi cần tạo loại tài liệu tương ứng |
| Bố cục đã render, ngắt trang, vị trí textbox | **Chưa kiểm tra** | Mở bằng Word và xuất PDF, hoặc cài LibreOffice để render |
| Nội dung ảnh | Đã xem 5 ảnh của Architecture; 138 ảnh còn lại chưa xem | Trích `word/media/` |
| Text trong textbox ở thân bài | Có thể gộp vào đoạn chứa nó (ví dụ text của biểu đồ burn-up) | Tách theo `w:txbxContent` |
| Có phải chuyển từ PDF không | Suy luận từ cấu trúc | Hỏi người tạo file |
| Lề và header có phải quy định bắt buộc không | **UNKNOWN** | Hỏi mentor hoặc đề cương môn học |
