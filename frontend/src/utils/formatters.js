const EMPTY = '—'

const DATE_OPTIONS = {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric'
}

export function formatFileSize(bytes = 0) {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

export function formatDate(value) {
  if (!value) return EMPTY
  return new Intl.DateTimeFormat('vi-VN', {
    ...DATE_OPTIONS,
    hour: '2-digit',
    minute: '2-digit'
  }).format(new Date(value))
}

// Date only, e.g. "30/10/2026".
export function formatDateOnly(value) {
  if (!value) return EMPTY
  return new Intl.DateTimeFormat('vi-VN', DATE_OPTIONS).format(new Date(value))
}

// Vietnamese number format: 6.25 -> "6,25", 12500 -> "12.500".
export function formatNumber(value, { maxDigits = 2, minDigits = 0 } = {}) {
  if (value === null || value === undefined || value === '') return EMPTY
  const number = Number(value)
  if (Number.isNaN(number)) return EMPTY
  return new Intl.NumberFormat('vi-VN', {
    minimumFractionDigits: minDigits,
    maximumFractionDigits: Math.max(maxDigits, minDigits)
  }).format(number)
}

export function formatScore(value) {
  const text = formatNumber(value)
  return text === EMPTY ? EMPTY : `${text} điểm`
}

// Input is on a 0-100 scale (e.g. completion_rate): 68 -> "68%".
export function formatPercent(value, { maxDigits = 0 } = {}) {
  const text = formatNumber(value, { maxDigits })
  return text === EMPTY ? EMPTY : `${text}%`
}
