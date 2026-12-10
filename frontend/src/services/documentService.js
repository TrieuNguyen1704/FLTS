import { apiDownload, apiRequest } from './api'

export const documentService = {
  /** Lấy danh sách tài liệu của khóa học theo từ khóa tìm kiếm tùy chọn. */
  list: (courseId, query = '') => apiRequest(`/courses/${courseId}/documents${query ? `?q=${encodeURIComponent(query)}` : ''}`),
  /** Tải lên một tệp tài liệu mới vào khóa học. */
  upload: (courseId, file) => {
    const formData = new FormData()
    // The key must match Laravel's `document` validation rule; changing only UI text would not be enough.
    formData.append('document', file)
    return apiRequest(`/courses/${courseId}/documents`, { method: 'POST', body: formData })
  },
  /** Xóa tài liệu khỏi khóa học. */
  remove: (courseId, documentId) => apiRequest(`/courses/${courseId}/documents/${documentId}`, { method: 'DELETE' }),
  /** Tải xuống tệp tài liệu gốc về máy. */
  download: (courseId, document) => apiDownload(`/courses/${courseId}/documents/${document.id}/download`, document.original_name),
}
