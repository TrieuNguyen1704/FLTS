import { reactive } from 'vue'
import { apiRequest } from '../services/api'

// Upload limits come from the API (backend/config/documents.php, DOCUMENT_MAX_MB) so the SPA,
// Nginx, PHP and Laravel validation always show and enforce the same number. Fetched once per page load.
const settings = reactive({ max_mb: 50, max_bytes: 50 * 1024 * 1024, extensions: ['pdf', 'doc', 'docx'], loaded: false })
let request = null

/** Lấy và lưu đệm cấu hình giới hạn tải lên tài liệu từ API dùng chung toàn ứng dụng. */
export function useDocumentSettings() {
  if (!request) {
    request = apiRequest('/settings/documents')
      .then((result) => Object.assign(settings, result, { loaded: true }))
      .catch(() => {
        // Keep the defaults; the server still enforces its own limit.
        request = null
      })
  }
  return settings
}

/** Giải thích ngắn cho cảnh báo số trang bị bỏ qua bên dưới; hiển thị dạng tooltip. */
export const SKIPPED_PAGES_HINT = 'Các trang này không có chữ đọc được (có thể là ảnh) nên nội dung của chúng không được dùng để tạo học liệu.'

/** Trả về chuỗi cảnh báo số trang không đọc được chữ (ví dụ: `"12/40 trang không đọc được chữ"`) hoặc `null`. */
// Pages read by OCR (8b) get no warning: the term means nothing to lecturers and their content is used.
export function skippedPagesWarning(summary) {
  if (!summary?.skipped_pages) return null
  return `${summary.skipped_pages}/${summary.extracted_pages} trang không đọc được chữ`
}
