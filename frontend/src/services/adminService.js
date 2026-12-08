import { apiDownload, apiRequest } from './api'

function withQuery(path, params = {}) {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, value)
  })
  const suffix = query.toString()
  return suffix ? `${path}?${suffix}` : path
}

export const adminService = {
  dashboard: (days = 14) => apiRequest(withQuery('/admin/dashboard', { days })),
  listUsers: (params = {}) => apiRequest(withQuery('/admin/users', params)),
  getUser: (userId) => apiRequest(`/admin/users/${userId}`),
  updateUser: (userId, payload) => apiRequest(`/admin/users/${userId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  auditLogs: (params = {}) => apiRequest(withQuery('/admin/audit-logs', params)),
  exportAuditLogs: (params = {}) => apiDownload(withQuery('/admin/audit-logs/export', params), 'flts-audit-logs.csv'),
  operations: (params = {}) => apiRequest(withQuery('/admin/operations', params)),
  retryDocumentRun: (documentId) => apiRequest(`/admin/operations/documents/${documentId}/retry`, { method: 'POST' }),
  retryFailedJob: (uuid) => apiRequest(`/admin/operations/failed-jobs/${encodeURIComponent(uuid)}/retry`, { method: 'POST' }),
  deleteFailedJob: (uuid) => apiRequest(`/admin/operations/failed-jobs/${encodeURIComponent(uuid)}`, { method: 'DELETE' }),
  announcement: () => apiRequest('/system/announcement'),
  getSettings: () => apiRequest('/admin/settings'),
  updateSettings: (payload) => apiRequest('/admin/settings', { method: 'PATCH', body: JSON.stringify(payload) }),
  testAlert: () => apiRequest('/admin/settings/test-alert', { method: 'POST' }),
  listCourses: (params = {}) => apiRequest(withQuery('/admin/courses', params)),
  revokeUserSession: (userId) => apiRequest(`/admin/users/${userId}/revoke-session`, { method: 'POST' }),
  resendUserVerification: (userId) => apiRequest(`/admin/users/${userId}/resend-verification`, { method: 'POST' }),
  rejectLecturer: (userId, reason) => apiRequest(`/admin/users/${userId}/reject`, { method: 'POST', body: JSON.stringify({ reason }) }),
}
