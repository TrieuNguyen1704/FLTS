# 16. Tài liệu hiện có

Độ tin cậy đánh giá khi đối chiếu với code tại `201e37e`.

## 1. Tài liệu tham chiếu chính thức (`docs/reference/`)

| File | Nội dung | Mức đã đọc | Ghi chú |
|---|---|---|---|
| `C1SE32-Proposal_FLTS_ver1.1.docx` | Đề xuất, ràng buộc, rủi ro, registration, AI disclosure | Phần lớn | Nguồn chính cho NFR, ràng buộc; có phần cũ (xem 17) |
| `C1SE32-Project Plan_FLTS_ver1.0.docx` | Kế hoạch, mốc, rủi ro, chi phí | Tìm từ khóa, các mục rủi ro, deliverables | Mapping PB–US cũ từ PB15 |
| `C1SE32_UserStory_FTLS_ver1.1.docx` | PB, US, AC | Qua `PROJECT_CONTEXT.md` §12–13; mục kiến trúc đọc trực tiếp | Nguồn ưu tiên cho PB–US |
| `C1SE32_FLTS_Sprint1_Capstone.xlsx` | Sprint 1: Estimate, Actual, Chart | Tên sheet, phần đầu | Sheet `Actual`: theo tài liệu chưa có số liệu |
| `C1SE32_FLTS_Sprint2_Capstone.xlsx` | Sprint 2: như trên | Tên sheet, phần đầu | |

## 2. Tài liệu nêu trong kế hoạch nhưng không có trong repo

SRS; Architectural Drivers; SAD; Database Design; UI Design; API Contract đầy đủ; Test Plan, Test Cases, Test Report, Bug Report; Sprint backlog 3, 4 dạng workbook; Technical/Final Report; biên bản họp; AI Usage Log; `docs/architecture.md`, `docs/decisions/ADR-*`, `docs/research/*`, `docs/testing/*` (`PROJECT_CONTEXT.md` §23 chỉ gợi ý). Chúng có thể nằm ngoài repo: `UNKNOWN`.

## 3. Tài liệu trong repo

| File | Nội dung | Tin cậy |
|---|---|---|
| `docs/CODEBASE_GUIDE_VI.md` | Hướng dẫn đọc code, cập nhật 04/11 | Cao |
| `docs/LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md` | Kiến trúc chất lượng RAG; có lịch sử sự cố | Cao |
| `docs/RAG_INGESTION_RELIABILITY.md` | Ingestion | Cao |
| `docs/ADMIN_CONTROL_CENTER_STATUS.md` | Admin | Cao |
| `docs/STUDENT_PROGRESS_EXPERIENCE_STATUS.md` | Tiến độ sinh viên | Cao |
| `docs/PRIORITY_3_4_EXECUTION_STATUS.md` | Regenerate, analytics | Cao |
| `docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md` | Quiz có giờ, FSRS | Trung bình; §5 về PB32 đã cũ |
| `README.md` | Cách chạy, trạng thái | Trung bình; dòng 37 đã cũ |
| `PROJECT_CONTEXT.md` | Bối cảnh, backlog, nhật ký §24–§53 | Trung bình; §7, §21 đã cũ, cần đọc cùng các mục sau; ngày đầu file đã cũ |
| `SESSION_HANDOVER.md` | Phân vai, Jira, quy trình tài liệu | Quy trình: cao; kỹ thuật: thấp (17) |
| `docs/DEVELOPMENT.md` | Quy ước Sprint 1 | Trung bình |
| `docs/SPRINT_1_CLOSEOUT_STATUS.md` | Bằng chứng Sprint 1 | Lịch sử, trung thực |
| `docs/SPRINT_2_EXECUTION_PLAN.md` | Kế hoạch Sprint 2, API contract ban đầu | Lịch sử; **mới đọc tiêu đề** |
| `docs/SPRINT_2_E2E_EVIDENCE.md` | Runbook E2E | Lịch sử; **bảng Completion record còn trống** |
| `docs/SPRINT_3_EXECUTION_STATUS.md` | Bằng chứng Sprint 3 | Lịch sử; nhiều mục "hoàn hảo" nên đọc thận trọng |
| `docs/SPRINT_4_EXECUTION_PLAN.md` | Kế hoạch Sprint 4 | Lịch sử; ngày trong kế hoạch tuần 3, 4 sau mốc khảo sát nhưng đã đánh dấu xong |
| `docs/SPRINT_4_PHASE1_EVIDENCE.md`, `SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md` | Bằng chứng | Lịch sử; lệnh `main.chroma_collection()` đã cũ |
| `docs/DEMO_2026-09-28.md` | Kịch bản demo | Lịch sử |
| `docs/PROJECT_PROGRESS.md` | Tiến độ 10/10 | **Thấp** |
| `AntigravityTask.md` | Nhật ký bàn giao tới 17/10 | Lịch sử |
| `sample_document/TemplateDocument.docx` | 14 mẫu tài liệu | Xem 21 |
| `docs/analysis/PROJECT_ANALYSIS.md` | Báo cáo khảo sát đợt 1 | Có đính chính ở 17 |

## 4. Quy tắc do `SESSION_HANDOVER.md` đặt ra

- Tài liệu mới lưu nháp ở `sample_document/`, được duyệt mới vào `docs/`.
- Người duyệt được nêu: Scrum Master.
- Không commit lên `main`, không tự merge; nhánh `docs/...`; commit không gắn nhãn AI.
- Agent cập nhật nhật ký phiên trong file đó. **Yêu cầu hiện tại của người dùng cấm cập nhật file này trong đợt khảo sát.**

## 5. Thứ tự ưu tiên nguồn (đề xuất dùng cho các báo cáo)

1. Source code.
2. `CODEBASE_GUIDE_VI.md`, các tài liệu chuyên đề mức cao.
3. User Story v1.1, cho yêu cầu.
4. Proposal, Project Plan, cho mục tiêu và ràng buộc.
5. Các mục mới nhất của `PROJECT_CONTEXT.md`.
6. Tài liệu lịch sử, chỉ dùng làm bằng chứng tại thời điểm đó.
