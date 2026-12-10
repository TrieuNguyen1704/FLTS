const ACTIVE_STATUSES = new Set(['pending', 'queued', 'processing', 'generating'])
const TERMINAL_STATUSES = new Set(['completed', 'processed', 'failed'])

/** Kiểm tra xem tác vụ có vừa chuyển từ trạng thái đang chạy sang trạng thái kết thúc hay không. */
export function isObservedTerminalTransition(previousStatus, currentStatus) {
  return ACTIVE_STATUSES.has(previousStatus) && TERMINAL_STATUSES.has(currentStatus)
}
