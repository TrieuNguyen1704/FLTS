import { apiRequest } from './api'

function withQuery(path, params = {}) {
  const query = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, value)
  })
  const suffix = query.toString()
  return suffix ? `${path}?${suffix}` : path
}

export const adminService = {
  dashboard: () => apiRequest('/admin/dashboard'),
  listUsers: (params = {}) => apiRequest(withQuery('/admin/users', params)),
  getUser: (userId) => apiRequest(`/admin/users/${userId}`),
  updateUser: (userId, payload) => apiRequest(`/admin/users/${userId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  auditLogs: (params = {}) => apiRequest(withQuery('/admin/audit-logs', params)),
}
