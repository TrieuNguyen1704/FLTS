# Trạng thái Admin Control Center — Package B

Ngày cập nhật: 21/10/2026
Nhánh triển khai: `feat/admin-control-center`

## Phạm vi đã triển khai

Package B bám theo PB08/US-08 và PB09/US-09 trong Product Backlog: kiểm soát truy cập theo vai trò và quản lý tài khoản. Phạm vi không mở rộng Admin thành người chỉnh sửa khóa học hoặc học liệu của Giảng viên.

- Dashboard Admin lấy số liệu thật về tài khoản, khóa học, ghi danh, tài liệu, học liệu và tình trạng tác vụ nền.
- Danh sách tài khoản hỗ trợ tìm kiếm, lọc vai trò/trạng thái, phân trang và hiển thị phạm vi dữ liệu liên quan.
- Chi tiết tài khoản cung cấp số khóa học sở hữu/tham gia, tài liệu tải lên, học liệu đã tạo, lượt Quiz và hoạt động học.
- Admin có thể đổi vai trò hoặc trạng thái của tài khoản khác. Backend vẫn chặn tự thay đổi quyền và chặn vô hiệu hóa Admin hoạt động cuối cùng.
- Khi vai trò thay đổi hoặc tài khoản bị tạm khóa, bearer token hiện tại bị thu hồi để quyền mới có hiệu lực ở lần đăng nhập tiếp theo.
- Mỗi thay đổi vai trò/trạng thái được ghi vào `admin_audit_logs`, gồm người thực hiện, tài khoản bị tác động, giá trị trước/sau, IP, user-agent và thời điểm.
- Màn hình lịch sử quản trị hỗ trợ tìm kiếm, lọc loại hành động, khoảng ngày và phân trang.

## Luồng kỹ thuật

1. Vue gọi `adminService` từ các route `/admin/dashboard`, `/admin/users`, `/admin/audit-logs`.
2. Laravel `auth.token` xác thực bearer token và `role:admin` chặn vai trò khác.
3. `AdminDashboardController` tổng hợp read model; `AdminUserController` quản lý tài khoản; `AdminAuditLogController` cung cấp nhật ký.
4. Cập nhật quyền và ghi audit được thực hiện trong cùng transaction.
5. Vue chỉ hiển thị kết quả từ API; việc ẩn nút không được dùng thay cho phân quyền backend.

## Migration và an toàn dữ liệu

- Migration tăng dần: `2026_10_21_000029_create_admin_audit_logs_table.php`.
- Không reset MySQL, không xóa Docker volume và không thay đổi ChromaDB.
- Khi tài khoản Admin hoặc tài khoản đích bị xóa, khóa ngoại audit dùng `nullOnDelete` để giữ lại lịch sử thay đổi.

## Kiểm thử trọng tâm

`AdminControlCenterApiTest.php` xác minh:

- Lecturer không thể truy cập dashboard hoặc audit API của Admin.
- Dashboard, bộ lọc tài khoản và chi tiết phạm vi sử dụng phản ánh dữ liệu database thật.
- Đổi vai trò tạo audit log với dữ liệu trước/sau và thu hồi token cũ.

Kết quả đã chạy ngày 21/10/2026 (số liệu tại thời điểm đó; số test toàn dự án hiện tại xem `README.md` mục Kiểm thử):

- PHPUnit local và Docker: **64 tests / 476 assertions**, pass.
- Pytest trong container AI: **39 tests**, pass; còn một dependency deprecation warning từ Starlette/AnyIO.
- Frontend production build local và Docker: **116 modules**, pass. Vite còn cảnh báo bundle lớn hơn 500 kB; đây là cảnh báo tối ưu tải trang, không phải lỗi build.
- Route inspection: đủ 5 route `/api/admin/*` mới.
- Migration `000029` có trạng thái `Ran`; 8 Compose services đều running, các service có health check đều healthy.
- Browser E2E đăng nhập Admin, mở Dashboard, danh sách/chi tiết tài khoản và Audit Log; dữ liệu thật hiển thị đúng và không có console error/warning.
- ChromaDB vẫn có **645 vectors**; Package B không ghi/xóa vector.

## Chưa triển khai trong Package B

- Admin chỉnh sửa/xóa khóa học hoặc học liệu thay Lecturer.
- Impersonation/đăng nhập dưới danh nghĩa người dùng khác.
- Export audit log, SIEM, retention policy hoặc cảnh báo bảo mật tự động.
- Quản lý permission chi tiết ngoài ba role hiện tại (`admin`, `lecturer`, `student`).
