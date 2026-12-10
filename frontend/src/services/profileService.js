import { apiRequest } from './api'

// Profile pages: classmates, the course lecturer, and the students of a lecturer's courses.
export const profileService = {
  /** Lấy thông tin hồ sơ công khai của một người dùng. */
  get: (userId) => apiRequest(`/users/${userId}/profile`),
  /** Lấy danh sách thành viên trong khóa học. */
  members: (courseId) => apiRequest(`/courses/${courseId}/members`),
}
