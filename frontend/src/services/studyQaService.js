import { apiRequest } from './api'

export const studyQaService = {
  /** Gửi câu hỏi học tập tới trợ lý AI của khóa học. */
  ask: (courseId, payload) => apiRequest(`/courses/${courseId}/study-qa`, {
    method: 'POST',
    body: JSON.stringify(payload),
  }),
  /** Lấy hạn mức sử dụng AI hỏi đáp còn lại của người dùng. */
  quota: () => apiRequest('/me/ai-quota'),
}
