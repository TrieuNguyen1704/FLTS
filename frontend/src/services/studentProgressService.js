import { apiRequest } from './api'

export const studentProgressService = {
  /** Lấy tổng quan tiến độ học tập của sinh viên trên mọi khóa học. */
  dashboard: () => apiRequest('/student/progress'),
  /** Lấy chi tiết tiến độ học tập của sinh viên trong một khóa học. */
  course: (courseId) => apiRequest(`/student/courses/${courseId}/progress`),
}
