const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || '/api'
const TOKEN_KEY = 'flts_token'

export class ApiError extends Error {
  /** Khởi tạo lỗi API kèm mã trạng thái, chi tiết lỗi và mã lỗi tùy chọn. */
  constructor(message, status, errors = {}, code = '') {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
    this.code = code
  }
}

export const SESSION_EXPIRED_EVENT = 'flts:session-expired'
const SESSION_EXPIRED_MESSAGE = 'Phiên đăng nhập đã hết hoặc tài khoản vừa đăng nhập ở nơi khác. Vui lòng đăng nhập lại.'

// A 401 on a request that carried a token means the session is gone (expired, or replaced by a
// login on another device: each account keeps one token). The app shell listens for this event
// and sends the user back to the login page instead of leaving English API errors on screen.
/** Phát sự kiện hết hạn phiên đăng nhập khi yêu cầu có token bị trả về 401. */
function reportSessionExpired(hadToken, path) {
  if (hadToken && !path.startsWith('/auth/login')) window.dispatchEvent(new CustomEvent(SESSION_EXPIRED_EVENT))
}

/** Gửi yêu cầu HTTP tới API backend kèm token xác thực và xử lý lỗi chuẩn hóa. */
export async function apiRequest(path, options = {}) {
  const token = localStorage.getItem(TOKEN_KEY)
  const headers = new Headers(options.headers || {})

  if (token) headers.set('Authorization', `Bearer ${token}`)
  // Browsers add the multipart boundary for FormData; forcing JSON here would break document uploads.
  if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }

  const response = await fetch(`${API_BASE_URL}${path}`, { ...options, headers })
  const data = await response.json().catch(() => ({}))

  if (response.status === 401) {
    reportSessionExpired(Boolean(token), path)
    throw new ApiError(token ? SESSION_EXPIRED_MESSAGE : (data.message || 'Vui lòng đăng nhập.'), 401, {})
  }

  if (!response.ok) {
    const fallbackMessage = response.status === 413
      ? 'Tệp tin đã chọn vượt quá giới hạn tải lên của hệ thống.'
      : response.status === 429
        ? 'Bạn thao tác quá nhanh. Vui lòng chờ một lát rồi thử lại.'
        : `Yêu cầu thất bại (${response.status})`
    throw new ApiError(data.message || fallbackMessage, response.status, data.errors || {}, data.code || '')
  }

  return data
}

/** Tải xuống tệp nhị phân từ API và kích hoạt lưu tệp trên trình duyệt. */
export async function apiDownload(path, fallbackFilename) {
  const token = localStorage.getItem(TOKEN_KEY)
  const headers = new Headers()
  if (token) headers.set('Authorization', `Bearer ${token}`)
  const response = await fetch(`${API_BASE_URL}${path}`, { headers })

  if (response.status === 401) {
    reportSessionExpired(Boolean(token), path)
    throw new ApiError(SESSION_EXPIRED_MESSAGE, 401, {})
  }

  if (!response.ok) {
    const data = await response.json().catch(() => ({}))
    throw new ApiError(data.message || `Tải xuống thất bại (${response.status})`, response.status, data.errors || {})
  }

  const blob = await response.blob()
  const contentDisposition = response.headers.get('content-disposition') || ''
  const matchedName = contentDisposition.match(/filename\*?=(?:UTF-8''|\")?([^\";]+)/i)
  const filename = matchedName ? decodeURIComponent(matchedName[1].replace(/\"/g, '')) : fallbackFilename
  const objectUrl = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = objectUrl
  anchor.download = filename
  document.body.appendChild(anchor)
  anchor.click()
  anchor.remove()
  URL.revokeObjectURL(objectUrl)
}
