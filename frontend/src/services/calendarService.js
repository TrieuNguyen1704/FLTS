import { apiDownload, apiRequest } from './api'

// Teaching calendar (L1–L3).
export const calendarService = {
  list: (from, to) => apiRequest(`/calendar?from=${from}&to=${to}`),
  upcoming: () => apiRequest('/calendar/upcoming'),
  exportIcs: () => apiDownload('/calendar/export.ics', 'flts-lich.ics'),
  createFeed: () => apiRequest('/calendar/feed', { method: 'POST' }),
  revokeFeed: () => apiRequest('/calendar/feed', { method: 'DELETE' }),
  create: (courseId, payload) => apiRequest(`/courses/${courseId}/sessions`, { method: 'POST', body: JSON.stringify(payload) }),
  update: (courseId, sessionId, payload) => apiRequest(`/courses/${courseId}/sessions/${sessionId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  remove: (courseId, sessionId, scope = 'this') => apiRequest(`/courses/${courseId}/sessions/${sessionId}`, { method: 'DELETE', body: JSON.stringify({ scope }) }),
  attach: (courseId, sessionId, objectId) => apiRequest(`/courses/${courseId}/sessions/${sessionId}/learning-objects/${objectId}`, { method: 'POST' }),
}
