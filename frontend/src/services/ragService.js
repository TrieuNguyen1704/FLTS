import { apiRequest } from './api'

// Browser code only calls Laravel. The internal FastAPI token and Gemini key never reach Vue.
export const ragService = {
  /** Kích hoạt tiến trình trích xuất và lập chỉ mục tài liệu. */
  startProcessing: (courseId, documentId, payload = {}) => apiRequest(`/courses/${courseId}/documents/${documentId}/processing-runs`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Thử lại tiến trình xử lý tài liệu bị lỗi. */
  retryProcessing: (courseId, documentId, payload = {}) => apiRequest(`/courses/${courseId}/documents/${documentId}/processing-runs/retry`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Lấy trạng thái xử lý RAG hiện tại của tài liệu. */
  processingStatus: (courseId, documentId) => apiRequest(`/courses/${courseId}/documents/${documentId}/processing`),
  /** Tìm kiếm ngữ nghĩa thử nghiệm trên kho tri thức của khóa học. */
  search: (courseId, payload) => apiRequest(`/courses/${courseId}/retrieval-tests`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Tạo bản nháp dẫn chứng từ nguồn tài liệu truy xuất được. */
  generateEvidence: (courseId, payload) => apiRequest(`/courses/${courseId}/evidence-prototypes`, { method: 'POST', body: JSON.stringify(payload) })
}
