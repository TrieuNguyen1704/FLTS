import { apiRequest } from './api'

// Activity page (R2) and class leaderboard (R3).
export const rankingService = {
  /** Lấy lịch sử hoạt động và chuỗi ngày học của người dùng hiện tại. */
  activity: () => apiRequest('/me/activity'),
  /** Lấy danh sách khóa học khả dụng để xem bảng xếp hạng. */
  courses: () => apiRequest('/ranking/courses'),
  /** Lấy bảng xếp hạng học tập của khóa học theo kỳ và lớp học phần tùy chọn. */
  ranking: (courseId, { period = 'week', classSectionId = null } = {}) => {
    const query = new URLSearchParams({ period })
    if (classSectionId) query.set('class_section_id', classSectionId)
    return apiRequest(`/courses/${courseId}/ranking?${query}`)
  },
}
