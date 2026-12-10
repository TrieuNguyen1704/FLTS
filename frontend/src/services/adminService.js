import { apiDownload, apiRequest } from './api'

/** Ghép tham số truy vấn hợp lệ vào đường dẫn API. */
function withQuery(path, params = {}) {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, value)
  })
  const suffix = query.toString()
  return suffix ? `${path}?${suffix}` : path
}

export const adminService = {
  /** Lấy dữ liệu tổng quan hệ thống cho bảng điều khiển quản trị. */
  dashboard: (days = 14) => apiRequest(withQuery('/admin/dashboard', { days })),
  /** Lấy danh sách người dùng theo bộ lọc. */
  listUsers: (params = {}) => apiRequest(withQuery('/admin/users', params)),
  /** Lấy thông tin chi tiết của một người dùng. */
  getUser: (userId) => apiRequest(`/admin/users/${userId}`),
  /** Cập nhật thông tin hoặc trạng thái của người dùng. */
  updateUser: (userId, payload) => apiRequest(`/admin/users/${userId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  /** Lấy danh sách nhật ký kiểm toán hệ thống. */
  auditLogs: (params = {}) => apiRequest(withQuery('/admin/audit-logs', params)),
  /** Xuất nhật ký kiểm toán ra tệp CSV. */
  exportAuditLogs: (params = {}) => apiDownload(withQuery('/admin/audit-logs/export', params), 'flts-audit-logs.csv'),
  /** Lấy trạng thái vận hành và hàng đợi xử lý của hệ thống. */
  operations: (params = {}) => apiRequest(withQuery('/admin/operations', params)),
  /** Thử lại tiến trình xử lý tài liệu bị lỗi. */
  retryDocumentRun: (documentId) => apiRequest(`/admin/operations/documents/${documentId}/retry`, { method: 'POST' }),
  /** Thử lại một tác vụ nền bị lỗi theo UUID. */
  retryFailedJob: (uuid) => apiRequest(`/admin/operations/failed-jobs/${encodeURIComponent(uuid)}/retry`, { method: 'POST' }),
  /** Xóa một tác vụ nền bị lỗi khỏi danh sách. */
  deleteFailedJob: (uuid) => apiRequest(`/admin/operations/failed-jobs/${encodeURIComponent(uuid)}`, { method: 'DELETE' }),
  /** Lấy thông báo hệ thống hiện hành. */
  announcement: () => apiRequest('/system/announcement'),
  /** Lấy cấu hình quản trị hệ thống. */
  getSettings: () => apiRequest('/admin/settings'),
  /** Cập nhật cấu hình quản trị hệ thống. */
  updateSettings: (payload) => apiRequest('/admin/settings', { method: 'PATCH', body: JSON.stringify(payload) }),
  /** Gửi cảnh báo kiểm tra cấu hình thông báo. */
  testAlert: () => apiRequest('/admin/settings/test-alert', { method: 'POST' }),
  /** Lấy danh sách toàn bộ khóa học trên hệ thống. */
  listCourses: (params = {}) => apiRequest(withQuery('/admin/courses', params)),
  /** Thu hồi phiên đăng nhập hiện tại của người dùng. */
  revokeUserSession: (userId) => apiRequest(`/admin/users/${userId}/revoke-session`, { method: 'POST' }),
  /** Gửi lại email xác thực tài khoản cho người dùng. */
  resendUserVerification: (userId) => apiRequest(`/admin/users/${userId}/resend-verification`, { method: 'POST' }),
  /** Từ chối yêu cầu đăng ký giảng viên kèm lý do. */
  rejectLecturer: (userId, reason) => apiRequest(`/admin/users/${userId}/reject`, { method: 'POST', body: JSON.stringify({ reason }) }),
}
