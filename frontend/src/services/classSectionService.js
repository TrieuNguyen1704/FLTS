import { apiRequest } from './api'

// Epic "Lớp học phần": section endpoints added in C1 (see SESSION_HANDOVER.md, Phiên 14).
const base = (courseId) => `/courses/${courseId}/class-sections`

export const classSectionService = {
  list: (courseId) => apiRequest(base(courseId)),
  create: (courseId, payload) => apiRequest(base(courseId), { method: 'POST', body: JSON.stringify(payload) }),
  update: (courseId, sectionId, payload) =>
    apiRequest(`${base(courseId)}/${sectionId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  destroy: (courseId, sectionId) => apiRequest(`${base(courseId)}/${sectionId}`, { method: 'DELETE' }),
  regenerateCode: (courseId, sectionId) =>
    apiRequest(`${base(courseId)}/${sectionId}/enrollment-code/regenerate`, { method: 'POST' }),
  toggleEnrollment: (courseId, sectionId) =>
    apiRequest(`${base(courseId)}/${sectionId}/enrollment-code/toggle`, { method: 'PATCH' }),
  students: (courseId, sectionId) => apiRequest(`${base(courseId)}/${sectionId}/students`),
  addStudent: (courseId, sectionId, studentId) =>
    apiRequest(`${base(courseId)}/${sectionId}/students`, { method: 'POST', body: JSON.stringify({ student_id: studentId }) }),
  removeStudent: (courseId, sectionId, studentId) =>
    apiRequest(`${base(courseId)}/${sectionId}/students/${studentId}`, { method: 'DELETE' }),
}
