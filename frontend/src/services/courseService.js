import { apiRequest } from './api'

export const courseService = {
  /** Lấy danh sách khóa học của người dùng hiện tại. */
  list: () => apiRequest('/courses'),
  /** Lấy thông tin chi tiết một khóa học. */
  get: (courseId) => apiRequest(`/courses/${courseId}`),
  /** Tạo khóa học mới. */
  create: (payload) => apiRequest('/courses', { method: 'POST', body: JSON.stringify(payload) }),
  /** Cập nhật thông tin khóa học. */
  update: (courseId, payload) => apiRequest(`/courses/${courseId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  /** Xóa khóa học sau khi xác nhận. */
  destroy: (courseId, confirmation) => apiRequest(`/courses/${courseId}`, { method: 'DELETE', body: JSON.stringify({ confirmation }) }),
  /** Lấy danh sách sinh viên đã ghi danh vào khóa học. */
  getStudents: (courseId) => apiRequest(`/courses/${courseId}/students`),
  /** Tìm kiếm sinh viên khả dụng để thêm vào khóa học. */
  getAvailableStudents: (courseId, search = '') =>
    apiRequest(`/courses/${courseId}/students/available${search ? `?q=${encodeURIComponent(search)}` : ''}`),
  /** Ghi danh một sinh viên vào khóa học. */
  enrollStudent: (courseId, studentId) =>
    apiRequest(`/courses/${courseId}/enrollments`, { method: 'POST', body: JSON.stringify({ student_id: studentId }) }),
  /** Hủy ghi danh một sinh viên khỏi khóa học. */
  unenrollStudent: (courseId, studentId) =>
    apiRequest(`/courses/${courseId}/enrollments/${studentId}`, { method: 'DELETE' }),
  /** Tham gia khóa học bằng mã ghi danh. */
  joinCourse: (code) =>
    apiRequest('/courses/join', { method: 'POST', body: JSON.stringify({ code }) }),
  /** Tạo lại mã ghi danh mới cho khóa học. */
  regenerateEnrollmentCode: (courseId) =>
    apiRequest(`/courses/${courseId}/enrollment-code/regenerate`, { method: 'POST' }),
  /** Bật hoặc tắt trạng thái cho phép ghi danh của khóa học. */
  toggleEnrollment: (courseId) =>
    apiRequest(`/courses/${courseId}/enrollment-code/toggle`, { method: 'PATCH' }),
}
