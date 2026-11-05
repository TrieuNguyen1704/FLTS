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
| `jira/build_jira_import.py` | Sinh lại CSV và file rà soát. Đọc User Story v1.1, 4 Sprint từ `docs/reference/C1SE32_FLTS_Sprint{1..4}.xlsx`. Chạy từ thư mục gốc repo: `python sample_document/jira/build_jira_import.py` |
| `jira/sprint_plan_s3_s4.py`, `jira/fill_sprint_workbook.ps1` | Dữ liệu task Sprint 3/4 và script Excel dùng để dựng hai workbook trên từ mẫu Sprint 2 (cần máy có Excel). |

## 2. Các quyết định đã áp dụng

1. **Sprint theo kế hoạch đã nộp.** PB01–PB42 nằm đúng sprint của Product Backlog và Sprint xlsx. Ngày hoàn thành thực tế (theo git/PR) nằm trong mục *Delivery evidence* của từng Story. Story xong trước khi sprint kế hoạch bắt đầu có label `delivered-early`.
2. **9 Epic:** 7 Epic của handover, thêm **EP08 Research Evaluation** và **EP09 QA, Documentation & Final Release**.
3. **Ước lượng:** Story dùng **Story Points** (giờ PB ÷ 3,5, làm tròn tới số Fibonacci gần nhất). Sub-task và Task dùng **Original Estimate** theo giờ của Sprint xlsx.
4. **Sub-task của Sprint 1–4 lấy từ 4 Sprint xlsx.** Sprint 3/4 tách nhỏ từng task của Project Plan 8.1 nhưng giữ tổng giờ từng nhóm (phương án A), nên mỗi sprint đúng 128h.
   Quy ước ô vàng *On Time* trên sheet Estimate (giống Sprint 1): ô vàng là **ngày đầu tiên giờ còn lại bằng 0**, tức ngày hoàn thành theo kế hoạch.
5. **Start date / Due date = lịch kế hoạch.** Với sub-task và task trong sprint, lấy từ cột ngày của sheet Estimate: ngày đầu và ngày cuối có giờ giảm. Story và Epic lấy ngày sớm nhất và muộn nhất của các con. Task QA (20–29/11) và Release (30/11–05/12) được chia liên tiếp trong giai đoạn theo tỷ lệ giờ (phương án 2).
6. **Phạm vi bổ sung PB43–PB61** (19 story, label `added-scope`, `retro-estimate`) không có kế hoạch, nên Start/Due bằng **ngày hoàn thành thực tế**.
7. **Project Plan v1.1** (`docs/reference/C1SE32-Project Plan_FLTS_ver1.1.docx`): PB22 Re-ranking chuyển sang Sprint 4 (5h, thuộc phương pháp đề xuất); PB29 có 2 task ở Sprint 3; Plan 4.7.2 (10h) dành cho PB42 Ablation & Reproducibility; demo Midterm chuẩn bị 25–26/10, trước đợt báo cáo 27–30/10. Mỗi sprint vẫn 128h.
   **Việc ngoài kế hoạch nằm ở Backlog** (label `out-of-plan`, không thuộc sprint, không có ngày): tài liệu Midterm, Jira setup, Sprint 4 Test Plan, E2E regenerate, rotate Gemini key.
8. **Phân bổ theo thành viên** (tính bằng công thức của mẫu, đã gồm phần All Members): mỗi sprint Nguyên khoảng 35h, Khoa/Hưng/Vương khoảng 31h (S1 35/31/31/31, S2 36/31/30/31, S3 35/31/32/30, S4 35/31/31/31). Chỉ đổi người cho 16 task, đúng vai trò (FE: Hưng/Nguyên; BE: Khoa/Nguyên/Vương; AI: Vương/Nguyên/Khoa; QA: ai cũng được). Script: `jira/rebalance_members.py`.
9. **Assignee:** theo người phụ trách trong Sprint xlsx. Story giao cho người có nhiều giờ sub-task nhất. 18 việc "All Members" chia hai nhóm:
   - **Ceremony** (Sprint Planning, Create/Build Sprint Backlog, Sprint Review & Retrospective; 12 việc): giao cho Scrum Master (Nguyên), label `ceremony` + `all-members`.
   - **Việc kỹ thuật chung** (Integrate modules, Run regression tests, Prepare midterm demo; 6 việc): **để trống Assignee** (Unassigned), label `team-activity` + `all-members`. Lọc bằng JQL `project = FLTS AND labels = team-activity`.

## 3. Import lại (thay bản 309 issue đã import trước đó)

### 3.1 Xóa toàn bộ issue cũ (bản 309 issue)
Cần quyền **Delete work items** (đã cấp trong permission scheme khi xóa FLTS-1, FLTS-2) và quyền **Make bulk changes** (global permission, admin site mặc định có).

1. Đợi Jira index xong (hết thông báo "refreshing your work items").
2. Thanh trên cùng: **Filters → View all work items** (hoặc gõ vào ô Search rồi bấm **View all work items**).
3. Chuyển sang **JQL** (nút cạnh ô tìm kiếm), nhập `project = FLTS ORDER BY key ASC`, Enter. Phải thấy **309** kết quả (đếm ở góc dưới danh sách).
4. Góc phải trên: **••• (More actions) → Bulk change all work items**. (Ở chế độ List có thể tick ô chọn tất cả ở đầu cột rồi chọn **Bulk change**.)
5. **Step 1 – Choose work items:** tick ô trên cùng để chọn tất cả → **Next**.
6. **Step 2 – Choose operation:** **Delete work items** → **Next**.
7. **Step 3:** **bỏ tick** "Send mail for this update" (tránh gửi 309 email cho cả nhóm) → **Next**.
8. **Step 4 – Confirmation:** kiểm tra con số 309 → **Confirm**. Chờ thanh tiến trình chạy hết → **Acknowledge**.
9. Chạy lại JQL `project = FLTS`; phải còn **0** kết quả. Nếu còn sót (ví dụ sub-task), lặp lại bước 4–8.

Lưu ý:
- Xóa trong Jira **không khôi phục được** (không có thùng rác cho bản Free/Standard). Nếu muốn giữ bản cũ, trước khi xóa bấm **••• → Export → Export CSV (all fields)**.
- **Sprint không bị xóa** cùng issue. Giữ nguyên 6 sprint đã tạo, không cần tạo lại.
- Key cũ không được dùng lại, nên issue mới sẽ bắt đầu từ khoảng **FLTS-312** trở đi. Điều này bình thường.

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
| Summary, Description, Priority, Status | cùng tên |
| Resolution | Resolution (tick, nhưng bộ import bỏ qua giá trị này; xem 3.2.1) |
| Assignee, Reporter | Assignee, Reporter |
| Story Points | Story Points |
| Original Estimate | Original estimate (giá trị tính bằng giây; đã kiểm tra hiển thị đúng 2h) |
| Created | Created |
| Resolved | **bỏ tick**. Đây là cột *ngày*, khác với **Resolution** ở trên; giao diện mới không có trường này |
| **Start date** | **Start date** |
| **Due date** | **Due date** |
| Sprint | Sprint |
| Labels | Labels |

**Map values**
- Work types: Epic, Story, Task, Sub-task ánh xạ vào loại trùng tên.
- Statuses: Done → Done; In Progress → In Progress; **Selected for Development → To Do; Backlog → To Do**.
- Resolutions (nếu có mục này): Done → Done. Bộ import vẫn bỏ qua giá trị này; xem 3.2.1.

> **Lưu ý (đã kiểm chứng 05/11/2026):** bộ import CSV bản mới **bỏ qua giá trị Resolution**, kể cả khi đã map Resolution → Resolution. Sau import, mọi issue Done đều *Unresolved*. Không cần xóa và import lại vì sẽ ra kết quả giống hệt; sửa bằng bước 3.2.1 bên dưới. Cột **Resolved** (cột ngày) vẫn bỏ tick.

**Move users:** điền email tài khoản Jira của 4 người. 6 việc `team-activity` có Assignee trống; nếu màn hình hỏi giá trị trống thì để **Unassigned** (không map vào ai).

**Review details:** phải hiện **329 work items**, 4 work types, 4 users.

#### 3.2.1 Gán Resolution cho các issue Done (bắt buộc ngay sau import)
Workflow của space là *Software Simplified Workflow for Project FLTS*: khi chuyển issue sang Done, Jira tự gán Resolution = Done. Vì vậy chỉ cần chuyển các issue Done ra khỏi Done rồi chuyển vào lại. Mọi thao tác bulk đều **bỏ tick "Send mail for this update"**.

1. JQL `project = FLTS AND statusCategory = Done AND resolution = Unresolved`, phải ra **268**. Chọn **••• → Bulk change all work items** → chọn tất cả → **Edit work items** → **Change Labels**: *Add to existing*, thêm `fix-resolution`.
2. JQL `labels = fix-resolution` → Bulk change → **Transition work items** → **To Do**.
3. JQL `labels = fix-resolution` → Bulk change → **Transition work items** → **Done**.
4. Kiểm tra bằng JQL:

| JQL | Kết quả đúng |
|---|---|
| `project = FLTS` | 329 |
| `project = FLTS AND statusCategory = Done AND resolution = Unresolved` | **0** |
| `project = FLTS AND resolution = Done` | 268 |
| `project = FLTS AND statusCategory != Done AND resolution is not EMPTY` | 0 |

5. JQL `labels = fix-resolution` → Bulk change → **Edit work items** → **Change Labels**: **Find and remove these**, chọn `fix-resolution`. Không chọn *Clear field* hay *Replace all with*, vì sẽ xóa luôn các label thật. Chạy lại JQL, phải ra 0.

Ngày Resolved của các issue này là ngày sửa, vì bộ import không nhận ngày đó. Ngày thực tế vẫn nằm trong Start/Due date và các file Sprint xlsx.

### 3.3 Sau khi import
Workflow Simplified tự gán Resolution khi chuyển sang Done (đã kiểm chứng ở bước 3.2.1), nên việc kéo thả trên board từ Sprint 4 trở đi không cần cấu hình thêm.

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
6. Nguồn dữ liệu là 4 file `docs/reference/C1SE32_FLTS_Sprint{1..4}.xlsx` và Project Plan v1.1. Sửa các file đó thì chạy lại `python sample_document/jira/build_jira_import.py` để sinh lại CSV.

## 5. Tổng hợp theo sprint

Giờ lấy từ Original Estimate của sub-task/task, tính theo Assignee trong Jira (cột "Team" là việc `team-activity` để Unassigned).

| Sprint | SP baseline | SP bổ sung | Nguyên | Khoa | Hưng | Vương | Team | Tổng giờ | Giờ còn mở |
|---|---|---|---|---|---|---|---|---|---|
| Sprint 1 - Foundation | 34 | 25 | 40 | 28 | 27 | 27 | 6 | 128 | 0 |
| Sprint 2 - RAG | 35 | 53 | 43 | 28 | 26 | 27 | 6 | 130 | 0 |
| Sprint 3 - MVP | 39 | 18 | 40 | 28 | 27 | 27 | 6 | 128 | 6 |
| Sprint 4 - Completion | 34 | 0 | 41 | 29 | 28 | 30 | 0 | 128 | 72 |
| QA & Stabilization | 0 | 0 | 20 | 28 | 14 | 30 | 0 | 92 | 92 |
| Final Release | 0 | 0 | 20 | 10 | 12 | 14 | 0 | 56 | 56 |

Giờ của Nguyên trong Jira cao hơn file Sprint xlsx (khoảng 35h) vì Jira chỉ cho một Assignee: toàn bộ giờ ceremony (8–10h/sprint) tính cho Scrum Master, trong khi file xlsx chia đều phần All Members cho 4 người. Số liệu phân công chính thức vẫn theo file Sprint xlsx.
Sprint 2 là 130h vì có 2h carry-over từ Sprint 1. Giờ còn mở của Sprint 3 (6h) là phần midterm demo / tích hợp đang chạy.
