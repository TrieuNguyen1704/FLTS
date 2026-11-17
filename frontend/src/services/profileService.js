import { apiRequest } from './api'

// Profile pages: classmates, the course lecturer, and the students of a lecturer's courses.
export const profileService = {
  get: (userId) => apiRequest(`/users/${userId}/profile`),
  members: (courseId) => apiRequest(`/courses/${courseId}/members`),
}
