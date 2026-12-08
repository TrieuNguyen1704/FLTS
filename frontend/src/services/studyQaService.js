import { apiRequest } from './api'

export const studyQaService = {
  ask: (courseId, payload) => apiRequest(`/courses/${courseId}/study-qa`, {
    method: 'POST',
    body: JSON.stringify(payload),
  }),
  quota: () => apiRequest('/me/ai-quota'),
}
