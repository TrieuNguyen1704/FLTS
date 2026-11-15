# 11. Xác thực và phân quyền

> Đọc code. Chưa kiểm thử xâm nhập. `README.md:114` tự nhận cơ chế token là "lựa chọn tối thiểu cho demo, không phải production".

## 1. Xác thực người dùng

| Hạng mục | Hiện thực | Bằng chứng |
|---|---|---|
| Cơ chế | Bearer token tự quản lý, 64 ký tự ngẫu nhiên | `AuthController@login` |
| Lưu trữ phía server | SHA-256 trong `users.api_token_hash` | `AuthController@login` |
| Lưu trữ phía client | `localStorage` (`flts_token`, `flts_user`) | `stores/auth.js` |
| Số phiên | Một token mỗi tài khoản | Cột duy nhất |
| Hết hạn | Không | `AuthenticateToken` |
| Thu hồi | Đăng xuất, đăng nhập lại, đặt lại mật khẩu, đổi role, tạm khóa | `AuthController`, `AdminUserController@update`, `AuthenticateToken` |
| Mật khẩu | `Hash::make`; tối thiểu 8; không có độ phức tạp | `AuthController@register` |
| Đặt lại mật khẩu | Token hash, 1 giờ, một lần; phản hồi trung lập | `requestPasswordReset`, `resetPassword` |
| Xác minh email | Không có | |
| MFA, khóa khi sai nhiều lần, rate limit | Không có (grep `throttle`, `RateLimiter` không thấy) | |

## 2. Phân quyền

| Lớp | Cơ chế | Vai trò |
|---|---|---|
| Route | `auth.token`, `role:*` | Ranh giới bảo mật |
| Tài nguyên | `ensureOwner`, `ensureCourseOwner`, `ensureCourseAccess`, `ensureCanAccess`, `ensureObjectCourse`, `ensureAttemptOwner`, `ensureTestOwner`, `ensureStudentAccess`, `authorizeOwner`, `cardsForStudent` | Ranh giới bảo mật; **lặp lại ở từng controller** |
| Dữ liệu trả về | `detail(studentView)`, `slidePayload`, `studentQuiz`, `publicTestQuestions` | Ẩn trường nhạy cảm |
| Giao diện | `router.beforeEach`, sidebar | Chỉ trải nghiệm |

## 3. Ma trận quyền

| Hành động | Admin | Lecturer | Student |
|---|---|---|---|
| Quản lý tài khoản, audit | ✓ | | |
| Xem danh sách khóa học | Tất cả | Của mình | Đã ghi danh |
| Xem chi tiết khóa học | ✓ | Chủ | Ghi danh |
| Tạo khóa học | | ✓ | |
| Sửa, xóa khóa học; quản lý ghi danh | | Chủ | |
| Tự ghi danh bằng mã | | | ✓ |
| Tài liệu, xử lý RAG | | Chủ | |
| Sinh, sửa, xuất bản, xóa học liệu | | Chủ | |
| Xem học liệu | | Chủ, cả nháp | Ghi danh, chỉ published |
| Làm Quiz, học Flashcard, gửi sự kiện | | | Ghi danh |
| Kết quả Quiz, analytics | | Chủ | |
| Tiến độ cá nhân | | | ✓ |
| Tác vụ nền | | Của mình | |

Admin **không** có quyền trên nội dung; đây là chủ đích (`ADMIN_CONTROL_CENTER_STATUS.md`).

## 4. Dịch vụ với dịch vụ

- `require_service_token` so sánh chuỗi với `AI_SERVICE_TOKEN`; rỗng thì từ chối. So sánh bằng `!=`, không phải so sánh thời gian hằng.
- Toàn bộ router nghiệp vụ dùng dependency này; `/health` không cần và trả tên model, trạng thái có key hay không.
- Không phân quyền theo khóa học ở FastAPI: ai có token có thể truy vấn mọi khóa.
- Chroma không cấu hình xác thực; cổng được publish ra host.

## 5. Bảo vệ dữ liệu

| Biện pháp | Bằng chứng |
|---|---|
| Ẩn `password`, `api_token_hash` | `User::$hidden` |
| Tên file lưu là UUID | `DocumentController@store` |
| Lỗi nội bộ không tới trình duyệt | `RagService::unwrap`, `RagServiceException` |
| Audit thay đổi quyền | `AdminUserController@update` |
| Escape HTML khi hiển thị công thức | `MathText::escapeHtml`; đây là nơi duy nhất dùng `v-html` |
| Che email trong văn bản | `clean_text` |

## 6. Điểm yếu

Xem `18-technical-risks.md`: R1 (tài khoản demo), R2 (`APP_KEY`, debug), R3 (cổng mở), R4 (không rate limit), R6 (lộ metadata nháp), R8 (citation từ client), R14 (token), R21 (đặt lại mật khẩu), R23 (`enrollment_code`).

Các endpoint đã rà soát có kiểm tra quyền tài nguyên; không phát hiện lỗ hổng truy cập chéo khóa trong phần đã đọc. Đây là nhận xét từ đọc code, **không thay thế kiểm thử bảo mật**.
