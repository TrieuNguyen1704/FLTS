import { apiRequest } from './api'

export const studentProgressService = {
  dashboard: () => apiRequest('/student/progress'),
  course: (courseId) => apiRequest(`/student/courses/${courseId}/progress`),
}
