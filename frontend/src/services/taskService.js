import { apiRequest } from './api'

export const taskService = {
  /** Lấy danh sách các tác vụ nền của giảng viên hiện tại. */
  getTasks: () => apiRequest('/background-tasks'),
  /** Gửi yêu cầu thử lại tác vụ xử lý tài liệu. */
  retryDocumentTask: (courseId, documentId) =>
    apiRequest(`/courses/${courseId}/documents/${documentId}/processing-runs/retry`, {
      method: 'POST',
    }),
  /** Gửi yêu cầu thử lại tác vụ tạo học liệu. */
  retryGenerationTask: (courseId, learningObjectId) =>
    apiRequest(`/courses/${courseId}/learning-objects/${learningObjectId}/generation-runs/retry`, {
      method: 'POST',
    }),
}
