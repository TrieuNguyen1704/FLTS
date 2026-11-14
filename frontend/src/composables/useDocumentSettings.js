import { reactive } from 'vue'
import { apiRequest } from '../services/api'

// Upload limits come from the API (backend/config/documents.php, DOCUMENT_MAX_MB) so the SPA,
// Nginx, PHP and Laravel validation always show and enforce the same number. Fetched once per page load.
const settings = reactive({ max_mb: 50, max_bytes: 50 * 1024 * 1024, extensions: ['pdf', 'doc', 'docx'], large_document_pages: 300, loaded: false })
let request = null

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

/** Page warnings of a processed document, or null: pages read by OCR (8b) and pages still without text (8a). */
export function skippedPagesWarning(summary) {
  const parts = []
  if (summary?.ocr_pages) parts.push(`${summary.ocr_pages} trang được đọc bằng OCR, cần duyệt kỹ trước khi publish`)
  if (summary?.skipped_pages) parts.push(`${summary.skipped_pages}/${summary.extracted_pages} trang không có chữ (có thể là ảnh), nội dung các trang này sẽ không được dùng`)
  return parts.join('. ') || null
}
