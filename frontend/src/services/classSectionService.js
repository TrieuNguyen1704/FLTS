import { apiRequest } from './api'

// Epic "Lớp học phần": section endpoints added in C1 (see SESSION_HANDOVER.md, Phiên 14).
/** Tạo đường dẫn API gốc cho lớp học phần của khóa học. */
const base = (courseId) => `/courses/${courseId}/class-sections`

export const classSectionService = {
  /** Lấy danh sách lớp học phần của khóa học. */
  list: (courseId) => apiRequest(base(courseId)),
  /** Tạo lớp học phần mới trong khóa học. */
  create: (courseId, payload) => apiRequest(base(courseId), { method: 'POST', body: JSON.stringify(payload) }),
  /** Cập nhật thông tin lớp học phần. */
  update: (courseId, sectionId, payload) =>
    apiRequest(`${base(courseId)}/${sectionId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  /** Xóa một lớp học phần khỏi khóa học. */
  destroy: (courseId, sectionId) => apiRequest(`${base(courseId)}/${sectionId}`, { method: 'DELETE' }),
  /** Tạo lại mã tham gia cho lớp học phần. */
  regenerateCode: (courseId, sectionId) =>
    apiRequest(`${base(courseId)}/${sectionId}/enrollment-code/regenerate`, { method: 'POST' }),
  /** Bật hoặc tắt cho phép ghi danh bằng mã vào lớp học phần. */
  toggleEnrollment: (courseId, sectionId) =>
    apiRequest(`${base(courseId)}/${sectionId}/enrollment-code/toggle`, { method: 'PATCH' }),
  /** Lấy danh sách sinh viên thuộc lớp học phần. */
  students: (courseId, sectionId) => apiRequest(`${base(courseId)}/${sectionId}/students`),
  /** Thêm sinh viên vào lớp học phần. */
  addStudent: (courseId, sectionId, studentId) =>
    apiRequest(`${base(courseId)}/${sectionId}/students`, { method: 'POST', body: JSON.stringify({ student_id: studentId }) }),
  /** Xóa sinh viên khỏi lớp học phần. */
  removeStudent: (courseId, sectionId, studentId) =>
    apiRequest(`${base(courseId)}/${sectionId}/students/${studentId}`, { method: 'DELETE' }),
}
