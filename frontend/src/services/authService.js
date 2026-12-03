import { apiRequest } from './api'

export const authService = {
  register: (payload) => apiRequest('/auth/register', { method: 'POST', body: JSON.stringify(payload) }),
  login: (credentials) => apiRequest('/auth/login', { method: 'POST', body: JSON.stringify(credentials) }),
  requestPasswordReset: (email) => apiRequest('/auth/password-reset/request', { method: 'POST', body: JSON.stringify({ email }) }),
  resendVerification: (email) => apiRequest('/auth/verify-email/resend', { method: 'POST', body: JSON.stringify({ email }) }),
  resetPassword: (payload) => apiRequest('/auth/password-reset', { method: 'POST', body: JSON.stringify(payload) }),
  logout: () => apiRequest('/auth/logout', { method: 'POST' }),
  me: () => apiRequest('/auth/me'),
  updateProfile: (payload) => apiRequest('/auth/me', { method: 'PATCH', body: JSON.stringify(payload) }),
  changePassword: (payload) => apiRequest('/auth/password', { method: 'PUT', body: JSON.stringify(payload) }),
  uploadAvatar: (file) => {
    const formData = new FormData()
    formData.append('avatar', file)
    return apiRequest('/auth/avatar', { method: 'POST', body: formData })
  },
  removeAvatar: () => apiRequest('/auth/avatar', { method: 'DELETE' }),
  uploadCover: (file) => {
    const formData = new FormData()
    formData.append('cover', file)
    return apiRequest('/auth/cover', { method: 'POST', body: formData })
  },
  removeCover: () => apiRequest('/auth/cover', { method: 'DELETE' }),
}
