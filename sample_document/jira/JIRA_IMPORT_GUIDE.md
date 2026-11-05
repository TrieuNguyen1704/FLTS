# FLTS — Hướng dẫn import Product Backlog & Sprint Backlog vào Jira (bản nháp)

> Trạng thái: **DRAFT**, chờ anh Triều Nguyên duyệt. Tạo ngày 05/11/2026 trên nhánh `docs/jira-product-backlog`.

## 1. Các file trong thư mục này

| File | Dùng để |
|---|---|
| `FLTS_Jira_Import.csv` | File import chính: 309 issue gồm 9 Epic, 61 Story, 45 Task, 194 Sub-task. UTF-8, không có BOM. |
| `FLTS_Jira_Import_TEST.csv` | Import thử 5 dòng (EP01, PB01 và 3 sub-task) để kiểm tra mapping trước khi chạy file chính. |
| `FLTS_Jira_Backlog_Review.xlsx` | Bản để nhóm rà soát: sheet *All issues* có bộ lọc; sheet *Sprint summary* tổng hợp SP và giờ theo sprint/thành viên. |
| `build_jira_import.py` | Script sinh lại 3 file trên. Script đọc `docs/reference/` (User Story v1.1, Sprint 1/2 xlsx). Sửa dữ liệu trong script rồi chạy `python sample_document/jira/build_jira_import.py` từ thư mục gốc repo. |

## 2. Các quyết định đã áp dụng

1. **Sprint theo kế hoạch đã nộp; ngày thực tế ghi trong từng issue.** PB01–PB42 nằm đúng sprint của Product Backlog và Sprint xlsx. Ngày hoàn thành thực tế (theo git/PR) nằm ở trường `Resolved` và mục *Delivery evidence*. Issue xong trước khi sprint kế hoạch bắt đầu được gắn label `delivered-early`.
2. **9 Epic:** giữ 7 Epic của handover, mở rộng tên EP02/EP03 cho bao trùm phạm vi, và thêm **EP08 Research Evaluation**, **EP09 QA, Documentation & Final Release**. Như vậy số Epic khớp với "EP01–EP09" được nhắc trong Project Plan. Mã EP chỉ nằm trong tên và label; Jira tự sinh key.
3. **Ước lượng:** Story dùng **Story Points** quy đổi từ giờ của PB (giờ ÷ 3,5, làm tròn tới số Fibonacci gần nhất; trường hợp cách đều thì làm tròn lên). Sub-task và Task dùng **Original Estimate** theo giờ lấy từ Sprint xlsx (S1, S2) hoặc Project Plan mục 8.1 (S3 trở đi).
4. **Assignee:** S1, S2 lấy đúng người phụ trách ghi trong Sprint xlsx. S3, S4, QA, Release phân theo ma trận vai trò trong handover. Story được gán cho người có nhiều giờ sub-task nhất. Việc "All Members" được gán cho Scrum Master.
5. **Phạm vi bổ sung PB43–PB61** (19 story) có label `added-scope` và `retro-estimate`, xếp vào sprint có khung thời gian chứa ngày merge thực tế. Cần bổ sung các PB này vào Product Backlog / User Story v1.2.
6. **Sprint 3, 4 chưa có xlsx:** sub-task được dựng từ Project Plan mục 8.1. Sheet Actual của các workbook **không** được điền tự động.
7. **PB22 Re-ranking** chưa làm, chuyển sang **Sprint 4** để dùng làm một thành phần trong ablation của phần nghiên cứu.

## 3. Các bước trên Jira

### 3.1 Chuẩn bị (một lần)
1. Kiểm tra project `FLTS` là loại **Scrum, company-managed**. Nếu là team-managed: issue type tên `Subtask` và trường điểm tên `Story point estimate`; khi mapping chỉ cần chọn đúng tên đó.
2. Kiểm tra workflow có các trạng thái **Backlog, Selected for Development, In Progress, Code Review / PR, Testing / QA, Done**. Nếu chưa có, có thể dùng mặc định To Do / In Progress / Done và map giá trị ở bước 3.2.
3. Mời đủ 4 thành viên vào project để có thể map Assignee.
4. Trên board **FLTS Board**, tạo trước 6 sprint với **đúng tên**:
   - `FLTS Sprint 1 - Foundation` (25/09–08/10)
   - `FLTS Sprint 2 - RAG Vertical Slice` (09/10–22/10)
   - `FLTS Sprint 3 - MVP Learning Workflow` (23/10–05/11)
   - `FLTS Sprint 4 - Completion & Research` (06/11–19/11)
   - `FLTS QA & Stabilization` (20/11–29/11)
   - `FLTS Final Release` (30/11–05/12)

### 3.2 Import thử bằng file TEST
*Settings (⚙) → System → External System Import → CSV* (hoặc trong project: *… → Import issues*).

| Bước trong wizard | Chọn |
|---|---|
| File encoding | `UTF-8` |
| CSV delimiter | `,` |
| Date format | `yyyy-MM-dd HH:mm` |
| Project | FLTS |

Mapping cột:

| Cột CSV | Trường Jira | Ghi chú |
|---|---|---|
| Issue ID | Issue ID | Chỉ dùng để nối quan hệ cha–con, không phải key Jira |
| Parent | Parent | Epic → Story/Task và Story → Sub-task |
| Issue Type | Issue Type | Epic / Story / Task / Sub-task |
| Summary, Description, Priority | cùng tên | Description dùng wiki markup (`h4.`, `*`) |
| Status, Resolution | Status, Resolution | Tick **Map field value** nếu tên trạng thái khác |
| Assignee, Reporter | Assignee, Reporter | Tick **Map field value** và chọn từng người cho 4 tên |
| Story Points | Story Points / Story point estimate | |
| Original Estimate | Original Estimate | Giá trị tính bằng **giây** (1h = 3600) |
| Created, Resolved | Date Created, Date Resolved | Bỏ qua nếu wizard báo lỗi ngày |
| Sprint (2 cột) | Sprint | Cột thứ hai dành cho story carry-over (PB04, PB13) |
| Labels (3 cột) | Labels | |

Sau khi import thử, mở PB01 và kiểm tra:
- Nằm dưới EP01.
- Có 3 sub-task.
- Original Estimate hiển thị **2h** cho từng sub-task. Nếu hiện 2m hoặc 2s thì đơn vị của Jira khác; báo em để sinh lại file.
- Sprint là Sprint 1.

Kiểm tra xong thì xóa 5 issue thử, rồi import file chính với cùng cấu hình. Có thể lưu cấu hình ở cuối wizard để dùng lại.

### 3.3 Sau khi import
- **Sprint 1, 2:** Start sprint với ngày bắt đầu/kết thúc như trên (được chọn ngày trong quá khứ), rồi Complete sprint. Burndown của Jira cho các sprint này không có ý nghĩa vì dữ liệu nhập một lần; burndown chính thức vẫn nằm trong file Sprint xlsx.
- **Sprint 3:** Start với ngày 23/10–05/11. Các task Midterm đang *In Progress*; khi Complete sprint thì chuyển chúng sang Sprint 4.
- **Sprint 4** bắt đầu ngày 06/11.

## 4. Những mục nhóm cần rà trước khi import

1. **Assignee:** mặc định lấy theo kế hoạch (xlsx và ma trận vai trò). Cần sửa lại cho đúng **người thực sự làm** từng việc, nhất là các việc đã Done. Git hiện chỉ ghi nhận một tác giả commit; nếu thực tế công việc được chia khác thì nên ghi rõ trong issue (pair, review, test) để Jira và Git không mâu thuẫn. Từ Sprint 4, mỗi người nên commit phần mình làm và ghi key Jira (ví dụ `FLTS-123`) trong tên nhánh hoặc commit message.
2. **Label `confirm-status`:** các ceremony và task chung của S1, S2, S3 đang để *Done*. Chỉ giữ Done nếu buổi họp hoặc việc đó thực sự đã diễn ra.
3. **Label `retro-estimate`:** SP của PB43–PB61 là ước lượng hồi tố, cả nhóm cần xác nhận.
4. **PB40 / PB41:** tổng giờ sub-task theo Project Plan 8.1 (24h mỗi PB) lớn hơn ước lượng PB (12h, 16h). Cần ước lượng lại ở Sprint 4 Planning.
5. **Email:** tài liệu ghi `shellingofficical@gmail.com`, còn `AntigravityTask.md` ghi `shellingofficial@gmail.com`. CSV dùng họ tên nên không bị ảnh hưởng, nhưng các tài liệu chính thức nên thống nhất một email.

## 5. Tổng hợp theo sprint (từ `FLTS_Jira_Backlog_Review.xlsx`)

| Sprint | SP baseline | SP bổ sung | Tổng giờ | Giờ còn mở |
|---|---|---|---|---|
| Sprint 1 - Foundation | 34 | 25 | 128 | 0 |
| Sprint 2 - RAG Vertical Slice | 35 | 53 | 128 | 0 |
| Sprint 3 - MVP Learning Workflow | 39 | 18 | 174 | 22 |
| Sprint 4 - Completion & Research | 34 | 0 | 176 | 97 |
| QA & Stabilization | 0 | 0 | 92 | 92 |
| Final Release | 0 | 0 | 56 | 56 |

Sprint 3 và 4 có tổng giờ vượt 128 vì các story đã xong sớm vẫn nằm trong sprint kế hoạch. Giờ còn mở của Sprint 4 là 97h (Nguyên 36, Khoa 22, Hưng 14, Vương 25), nằm trong capacity 128h.
