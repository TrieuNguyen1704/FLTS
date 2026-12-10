import { apiRequest } from './api'

export const authService = {
  /** Đăng ký tài khoản người dùng mới. */
  register: (payload) => apiRequest('/auth/register', { method: 'POST', body: JSON.stringify(payload) }),
  /** Đăng nhập và nhận token xác thực cùng thông tin người dùng. */
  login: (credentials) => apiRequest('/auth/login', { method: 'POST', body: JSON.stringify(credentials) }),
  /** Gửi yêu cầu đặt lại mật khẩu qua email. */
  requestPasswordReset: (email) => apiRequest('/auth/password-reset/request', { method: 'POST', body: JSON.stringify({ email }) }),
  /** Gửi lại email xác thực tài khoản. */
  resendVerification: (email) => apiRequest('/auth/verify-email/resend', { method: 'POST', body: JSON.stringify({ email }) }),
  /** Đặt lại mật khẩu mới bằng mã xác nhận. */
  resetPassword: (payload) => apiRequest('/auth/password-reset', { method: 'POST', body: JSON.stringify(payload) }),
  /** Đăng xuất khỏi phiên làm việc hiện tại trên máy chủ. */
  logout: () => apiRequest('/auth/logout', { method: 'POST' }),
  /** Lấy thông tin tài khoản đang đăng nhập. */
  me: () => apiRequest('/auth/me'),
  /** Cập nhật thông tin hồ sơ cá nhân. */
  updateProfile: (payload) => apiRequest('/auth/me', { method: 'PATCH', body: JSON.stringify(payload) }),
  /** Đổi mật khẩu tài khoản hiện tại. */
  changePassword: (payload) => apiRequest('/auth/password', { method: 'PUT', body: JSON.stringify(payload) }),
  /** Tải lên ảnh đại diện mới cho người dùng. */
  uploadAvatar: (file) => {
    const formData = new FormData()
    formData.append('avatar', file)
    return apiRequest('/auth/avatar', { method: 'POST', body: formData })
  },
  /** Xóa ảnh đại diện hiện tại của người dùng. */
  removeAvatar: () => apiRequest('/auth/avatar', { method: 'DELETE' }),
  /** Tải lên ảnh bìa mới cho hồ sơ người dùng. */
  uploadCover: (file) => {
    const formData = new FormData()
    formData.append('cover', file)
    return apiRequest('/auth/cover', { method: 'POST', body: formData })
  },
  /** Xóa ảnh bìa hiện tại của người dùng. */
  removeCover: () => apiRequest('/auth/cover', { method: 'DELETE' }),
}
