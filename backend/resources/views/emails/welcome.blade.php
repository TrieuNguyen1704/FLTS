<p>Xin chào <strong>{{ $user->name }}</strong>,</p>
<p>Bạn vừa đăng ký tài khoản trên hệ thống <strong>FLTS</strong> với vai trò: <strong>{{ $user->role === 'lecturer' ? 'Giảng viên' : 'Sinh viên' }}</strong>.</p>
<p>Vui lòng bấm vào liên kết sau để kích hoạt tài khoản (liên kết có hiệu lực trong 24 giờ):</p>
<p><a href="{{ $verifyUrl }}">Kích hoạt tài khoản</a></p>
<p>Nếu liên kết hết hạn, hãy mở trang đăng nhập, nhập email và mật khẩu rồi chọn "Gửi lại thư kích hoạt".</p>
<p>Nếu bạn không thực hiện yêu cầu đăng ký này, vui lòng bỏ qua email.</p>
