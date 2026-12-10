// crypto.randomUUID() exists only in secure contexts (HTTPS or localhost). Opening FLTS through a LAN
// address such as http://192.168.1.20:8080 would otherwise break every request that sends a request_id.
// crypto.getRandomValues() is available in every context, so build an RFC 4122 version 4 UUID from it.
/** Tạo UUID v4 ngẫu nhiên làm `request_id`, hoạt động cả trong ngữ cảnh HTTP không bảo mật. */
export function createRequestId() {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID()
  const bytes = crypto.getRandomValues(new Uint8Array(16))
  bytes[6] = (bytes[6] & 0x0f) | 0x40
  bytes[8] = (bytes[8] & 0x3f) | 0x80
  const hex = Array.from(bytes, (value) => value.toString(16).padStart(2, '0')).join('')
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`
}
