# FLTS — Hướng dẫn import Product Backlog & Sprint Backlog vào Jira (bản nháp)

> Trạng thái: **DRAFT**, chờ anh Triều Nguyên duyệt. Cập nhật 05/11/2026 trên nhánh `docs/jira-product-backlog`.
> Jira: `https://shellingofficial.atlassian.net`, space **Flipped Learning Teaching System**, key **FLTS**, company-managed Scrum.

## 1. Các file

| File | Dùng để |
|---|---|
| `jira/FLTS_Jira_Import.csv` | File import chính: **329 issue** gồm 9 Epic, 61 Story, 45 Task, 214 Sub-task. UTF-8, không BOM. |
| `jira/FLTS_Jira_Import_TEST.csv` | Import thử 5 dòng (EP01, PB01 và 3 sub-task). |
| `jira/FLTS_Jira_Backlog_Review.xlsx` | Bản rà soát: sheet *All issues* có bộ lọc; sheet *Sprint summary* tổng hợp SP và giờ theo sprint/thành viên. |
| `C1SE32_FLTS_Sprint3_Capstone.xlsx`, `C1SE32_FLTS_Sprint4_Capstone.xlsx` (bản mới cần chép đè `docs/reference/C1SE32_FLTS_Sprint3.xlsx`, `...Sprint4.xlsx`) | Sprint Backlog Sprint 3 (48 task) và Sprint 4 (44 task). Cùng mẫu với Sprint 1/2 (Estimate, Actual, Chart burndown/burnup). Mỗi task của Project Plan 8.1 được tách nhỏ, giữ nguyên tổng giờ từng nhóm; mỗi sprint 128h, giờ nguyên theo ngày. Sheet Actual để trống. |
| `C1SE32_FLTS_Sprint1_Capstone.xlsx` | Bản Sprint 1 điều chỉnh người phụ trách 4 task để cân tải. Chờ duyệt để thay bản trong `docs/reference/`. |
| `C1SE32_FLTS_Sprint2_Capstone.xlsx` | Bản Sprint 2 sửa vị trí ô vàng On Time, thay cột Estimate theo thành viên (trước ghi cứng 32h) bằng công thức như Sprint 1, và điều chỉnh người phụ trách 7 task. (bản gốc lệch 28/35 dòng và còn ô vàng ở 13 dòng trống). Chờ duyệt để thay bản trong `docs/reference/`. |
| `jira/build_jira_import.py` | Sinh lại CSV và file rà soát. Đọc User Story v1.1, Sprint 1/2 từ `docs/reference/C1SE32_FLTS_Sprint{1,2}.xlsx`, Sprint 3/4 từ bản nháp trong `sample_document/`. Chạy từ thư mục gốc repo: `python sample_document/jira/build_jira_import.py` |
| `jira/sprint_plan_s3_s4.py`, `jira/fill_sprint_workbook.ps1` | Dữ liệu task Sprint 3/4 và script Excel dùng để dựng hai workbook trên từ mẫu Sprint 2 (cần máy có Excel). |

## 2. Các quyết định đã áp dụng

1. **Sprint theo kế hoạch đã nộp.** PB01–PB42 nằm đúng sprint của Product Backlog và Sprint xlsx. Ngày hoàn thành thực tế (theo git/PR) nằm trong mục *Delivery evidence* của từng Story. Story xong trước khi sprint kế hoạch bắt đầu có label `delivered-early`.
2. **9 Epic:** 7 Epic của handover, thêm **EP08 Research Evaluation** và **EP09 QA, Documentation & Final Release**.
3. **Ước lượng:** Story dùng **Story Points** (giờ PB ÷ 3,5, làm tròn tới số Fibonacci gần nhất). Sub-task và Task dùng **Original Estimate** theo giờ của Sprint xlsx.
4. **Sub-task của Sprint 1–4 lấy từ 4 Sprint xlsx.** Sprint 3/4 tách nhỏ từng task của Project Plan 8.1 nhưng giữ tổng giờ từng nhóm (phương án A), nên mỗi sprint đúng 128h.
   Quy ước ô vàng *On Time* trên sheet Estimate (giống Sprint 1): ô vàng là **ngày đầu tiên giờ còn lại bằng 0**, tức ngày hoàn thành theo kế hoạch.
5. **Start date / Due date = lịch kế hoạch.** Với sub-task và task trong sprint, lấy từ cột ngày của sheet Estimate: ngày đầu và ngày cuối có giờ giảm. Story và Epic lấy ngày sớm nhất và muộn nhất của các con. Task QA (20–29/11) và Release (30/11–05/12) được chia liên tiếp trong giai đoạn theo tỷ lệ giờ (phương án 2).
6. **Phạm vi bổ sung PB43–PB61** (19 story, label `added-scope`, `retro-estimate`) không có kế hoạch, nên Start/Due bằng **ngày hoàn thành thực tế**.
7. **Project Plan v1.1** (`sample_document/C1SE32-Project Plan_FLTS_ver1.1.docx`, bản nháp): PB22 Re-ranking chuyển sang Sprint 4 (5h, thuộc phương pháp đề xuất); PB29 có 2 task ở Sprint 3; Plan 4.7.2 (10h) dành cho PB42 Ablation & Reproducibility; demo Midterm chuẩn bị 25–26/10, trước đợt báo cáo 27–30/10. Mỗi sprint vẫn 128h.
   **Việc ngoài kế hoạch nằm ở Backlog** (label `out-of-plan`, không thuộc sprint, không có ngày): tài liệu Midterm, Jira setup, Sprint Review/Retro S3/S4, Sprint 4 Test Plan, E2E regenerate, rotate Gemini key.
8. **Phân bổ theo thành viên** (tính bằng công thức của mẫu, đã gồm phần All Members): mỗi sprint Nguyên khoảng 35h, Khoa/Hưng/Vương khoảng 31h (S1 35/31/31/31, S2 36/31/30/31, S3 35/31/32/30, S4 35/31/31/31). Chỉ đổi người cho 16 task, đúng vai trò (FE: Hưng/Nguyên; BE: Khoa/Nguyên/Vương; AI: Vương/Nguyên/Khoa; QA: ai cũng được). Script: `jira/rebalance_members.py`.
9. **Assignee:** theo người phụ trách trong Sprint xlsx. Story giao cho người có nhiều giờ sub-task nhất; việc "All Members" giao cho Scrum Master.

## 3. Import lại (thay bản 309 issue đã import trước đó)

### 3.1 Xóa toàn bộ issue cũ (bản 309 issue)
1. Đợi Jira index xong (hết thông báo "refreshing your work items").
2. **Filters → View all work items**, chuyển sang chế độ JQL, nhập `project = FLTS`. Phải thấy đủ 309 kết quả.
3. **••• → Bulk change** → tick chọn tất cả → **Delete work items** → bỏ chọn gửi email thông báo → **Confirm**. Bulk change xử lý tối đa 1000 issue một lần.
4. Chạy lại JQL; phải còn 0 kết quả.

### 3.2 Import file mới
**⚙ Settings → System → External System Import → CSV**

| Bước | Chọn |
|---|---|
| Set up space | Space có sẵn **Flipped Learning Teaching System (FLTS)** |
| Upload CSV | `FLTS_Jira_Import.csv`, UTF-8, delimiter `,` |
| Date and time format | `yyyy-MM-dd HH:mm`, timezone Asia/Ho_Chi_Minh |

**Map fields**

| Cột CSV | Jira field |
|---|---|
| Issue ID | Work item id |
| Parent | Parent |
| Issue Type | Work Type |
| Summary, Description, Priority, Status, Resolution | cùng tên |
| Assignee, Reporter | Assignee, Reporter |
| Story Points | Story Points |
| Original Estimate | Original estimate (giá trị tính bằng giây; đã kiểm tra hiển thị đúng 2h) |
| Created | Created |
| Resolved | **bỏ tick**, giao diện mới không có trường này |
| **Start date** | **Start date** |
| **Due date** | **Due date** |
| Sprint | Sprint |
| Labels | Labels |

**Map values**
- Work types: Epic, Story, Task, Sub-task ánh xạ vào loại trùng tên.
- Statuses: Done → Done; In Progress → In Progress; **Selected for Development → To Do; Backlog → To Do**.

**Move users:** điền email tài khoản Jira của 4 người.

**Review details:** phải hiện **329 work items**, 4 work types, 4 users.

### 3.3 Sau khi import
| Sprint | Thao tác |
|---|---|
| Sprint 1 | Start sprint 25/09/2026 – 08/10/2026, rồi Complete |
| Sprint 2 | Start 09/10/2026 – 22/10/2026, rồi Complete |
| Sprint 3 | Start 23/10/2026 – 05/11/2026. Khi Complete, chuyển việc chưa xong sang Sprint 4 |
| Sprint 4 | Start ngày 06/11/2026 (06/11 – 19/11) |

Burndown trong Jira của Sprint 1–3 không phản ánh tiến độ vì dữ liệu nhập một lần. Burndown chính thức nằm trong các Sprint xlsx.

## 4. Những mục nhóm cần rà

1. **Assignee** phải đúng người thực sự làm, nhất là các việc đã Done. Từ Sprint 4, mỗi người nên commit phần mình làm và ghi key Jira (ví dụ `FLTS-400`) trong tên nhánh hoặc commit message.
2. **Label `confirm-status`:** ceremony S1–S3 đang để Done. Chỉ giữ nếu buổi họp đã diễn ra thật.
3. **Label `retro-estimate`:** SP của PB43–PB61 là ước lượng hồi tố, cả nhóm cần xác nhận.
4. **PB40 / PB41:** giờ sub-task theo Project Plan 8.1 (24h mỗi PB) lớn hơn ước lượng PB (12h, 16h). Cần ước lượng lại ở Sprint 4 Planning.
5. **PB29, PB37, PB42** không có sub-task vì Project Plan 8.1 không chia nhỏ; nên tách task ở buổi planning.
6. Các Sprint 1, 2 (đã điều chỉnh), 3, 4 xlsx là bản nháp trong `sample_document/`; đưa vào `docs/reference/` sau khi được duyệt.

## 5. Tổng hợp theo sprint

| Sprint | SP baseline | SP bổ sung | Tổng giờ | Giờ còn mở |
|---|---|---|---|---|
| Sprint 1 - Foundation | 34 | 25 | 128 | 0 |
| Sprint 2 - RAG | 35 | 53 | 128 | 0 |
| Sprint 3 - MVP | 39 | 18 | 128 | 8 |
| Sprint 4 - Completion | 31 | 0 | 128 | 72 |
| QA & Stabilization | 0 | 0 | 92 | 92 |
| Final Release | 0 | 0 | 56 | 56 |

Giờ còn mở của Sprint 4 là 72h: Nguyên 20, Khoa 10, Hưng 8, Vương 34. Phần lớn là PB40/PB41 (dataset, ground truth, baseline/proposed, evaluation). Vương đang gánh nhiều nhất, nên cân lại ở buổi Sprint 4 Planning.
