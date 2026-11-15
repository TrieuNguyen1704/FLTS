# 20. Coverage và tiến độ phân tích

Cập nhật: 04/11/2026, mốc `201e37e`. Bảng này ghi **mức đã đọc thật**. "Đầy đủ" là đọc toàn bộ phần logic trong đợt khảo sát; không có nghĩa là đã chạy.

## 1. Tổng hợp

| Khu vực | File | Đầy đủ | Một phần | Chưa | Ghi chú |
|---|---|---|---|---|---|
| Backend `app/` | 51 | 32 | 19 | 0 | Đầy đủ: 16 controller, 2 middleware, 4 service, 5 job, 5 model. Một phần: 17 model nhỏ (quan hệ), 2 Mail |
| Backend routes, bootstrap | 2 | 2 | 0 | 0 | |
| Backend migrations | 31 | 31 | 0 | 0 | Phần `up()`; bỏ qua `down()` phần lớn |
| Backend seeder | 1 | 1 | 0 | 0 | Mật khẩu được che khi đọc |
| Backend config | 9 | 6 | 3 | 0 | Một phần: `app`, `database`, `mail` |
| Backend tests | 14 | 2 | 12 | 0 | Tên test; đọc thân test có chọn lọc |
| AI core (`main`, `rag_pipeline`, `app/**`) | 36 | 36 | 0 | 0 | |
| AI tests | 10 | 0 | 10 | 0 | Tên test; đọc một phần 2 file |
| Frontend script (`src/**`, không tính CSS) | 61 | 47 | 11 | 3 | Một phần: 9 service (endpoint), `CourseAnalyticsView` (90 dòng script), `MindmapViewer` (tên hàm). Chưa đọc: `AppToast`, `BaseButton`, `BaseInput` |
| Frontend template, CSS | 43 + 1 | 0 | 44 | 0 | **Chỉ grep**; chưa đọc từng dòng |
| Hạ tầng | 9 | 9 | 0 | 0 | Compose, 3 Dockerfile, `nginx.conf`, `ci.yml`, tên biến 2 file `.env.example`, `.dockerignore` |
| Markdown | 21 | 20 | 1 | 0 | `SPRINT_2_EXECUTION_PLAN` chỉ tiêu đề; một số dòng dài bị cắt khi đọc |
| DOCX tham chiếu | 3 | 0 | 3 | 0 | Proposal phần lớn; Plan, US có chọn lọc |
| XLSX | 2 | 0 | 2 | 0 | Tên sheet, phần đầu |
| Template | 1 | 0 | 1 | 0 | Xem 21 |

## 2. Theo yêu cầu

| Yêu cầu | Mức hoàn thành | Còn thiếu |
|---|---|---|
| 1. Backend | **Cao** | Thân từng model nhỏ, config phụ |
| 2. Frontend | **Trung bình–cao** | `<template>`, CSS, phần cuối `CourseAnalyticsView`, chi tiết `MindmapViewer`; **chưa chạy giao diện** |
| 3. AI Service | **Cao** | Prompt đã đọc; chưa chạy với Gemini |
| 4. Database | **Cao với schema**; chưa đối chiếu MySQL thật | Dữ liệu thực tế |
| 5. Infrastructure | **Cao** | Cấu hình thực tế trong `.env`, GitHub |
| 6. Testing | **Trung bình** | Thân test, kết quả chạy, coverage dòng |
| 7. Documentation | **Trung bình–cao** | Xem bảng trên |
| 8. Business Understanding | **Cao từ tài liệu và code**; chưa xác nhận với nhóm | Số đo NFR |
| Phase 2 Template | **Architecture: đầy đủ; 13 tài liệu khác: cấu trúc và mẫu đại diện** | Bố cục render |
| Phase 3 KB | **Đã tạo** | Cập nhật khi code đổi |
| Phase 4 Architecture | **Đã phân tích** | Chờ quyết định To-Be |
| Phase 5 Diagram | **Đã lập kế hoạch**, chưa vẽ | |
| Phase 6 Report | **Đề cương chờ duyệt** | DOCX chưa tạo theo yêu cầu |

## 3. Chưa phân tích được và lý do

| Phần | Lý do | Cách xử lý |
|---|---|---|
| Hành vi runtime | Không chạy theo quy tắc an toàn và phạm vi | Nhóm chạy hoặc cho phép chạy test |
| `.env` | Quy tắc bảo mật | Không đọc |
| Dữ liệu MySQL, Chroma | Không truy cập | Truy vấn chỉ đọc nếu được cho phép |
| Chất lượng nội dung AI | Chưa có dataset, chưa gọi Gemini | PB40–42 |
| Bố cục DOCX render | Không có Word, LibreOffice | Mở Word hoặc cài LibreOffice |
| 138 ảnh trong template | Không cần cho kiến trúc | Xem khi tạo tài liệu tương ứng |

## 4. Tiếp tục ở phiên sau

Ưu tiên nếu cần đào sâu:

1. Thân test PHPUnit, Pytest (khi viết Test Plan).
2. `<template>` các view (khi viết UI Design).
3. Toàn bộ `C1SE32-Project Plan`, `C1SE32_UserStory`, workbook (khi viết SRS, backlog).
4. Phần còn lại của template theo loại tài liệu cần tạo.
