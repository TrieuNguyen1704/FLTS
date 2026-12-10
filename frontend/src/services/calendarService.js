import { apiDownload, apiRequest } from './api'

// Teaching calendar (L1–L3).
export const calendarService = {
  /** Lấy danh sách buổi học trong khoảng thời gian từ `from` đến `to`. */
  list: (from, to) => apiRequest(`/calendar?from=${from}&to=${to}`),
  /** Lấy các buổi học sắp diễn ra. */
  upcoming: () => apiRequest('/calendar/upcoming'),
  /** Xuất lịch giảng dạy/học tập ra tệp `.ics`. */
  exportIcs: () => apiDownload('/calendar/export.ics', 'flts-lich.ics'),
  /** Tạo liên kết đăng ký lịch (ICS feed) cá nhân. */
  createFeed: () => apiRequest('/calendar/feed', { method: 'POST' }),
  /** Thu hồi liên kết đăng ký lịch cá nhân hiện tại. */
  revokeFeed: () => apiRequest('/calendar/feed', { method: 'DELETE' }),
  /** Tạo buổi học mới cho khóa học. */
  create: (courseId, payload) => apiRequest(`/courses/${courseId}/sessions`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Cập nhật thông tin một buổi học. */
  update: (courseId, sessionId, payload) => apiRequest(`/courses/${courseId}/sessions/${sessionId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  /** Xóa buổi học theo phạm vi (`this`, `future`, hoặc `all`). */
  remove: (courseId, sessionId, scope = 'this') => apiRequest(`/courses/${courseId}/sessions/${sessionId}`, { method: 'DELETE', body: JSON.stringify({ scope }) }),
  /** Gắn một học liệu vào buổi học. */
  attach: (courseId, sessionId, objectId) => apiRequest(`/courses/${courseId}/sessions/${sessionId}/learning-objects/${objectId}`, { method: 'POST' }),
}
