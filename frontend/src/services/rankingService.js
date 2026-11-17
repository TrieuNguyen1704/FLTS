import { apiRequest } from './api'

// Activity page (R2) and class leaderboard (R3).
export const rankingService = {
  activity: () => apiRequest('/me/activity'),
  courses: () => apiRequest('/ranking/courses'),
  ranking: (courseId, { period = 'week', classSectionId = null } = {}) => {
    const query = new URLSearchParams({ period })
    if (classSectionId) query.set('class_section_id', classSectionId)
    return apiRequest(`/courses/${courseId}/ranking?${query}`)
  },
}
