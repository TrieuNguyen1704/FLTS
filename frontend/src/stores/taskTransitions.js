const ACTIVE_STATUSES = new Set(['pending', 'queued', 'processing', 'generating'])
const TERMINAL_STATUSES = new Set(['completed', 'processed', 'failed'])

export function isObservedTerminalTransition(previousStatus, currentStatus) {
  return ACTIVE_STATUSES.has(previousStatus) && TERMINAL_STATUSES.has(currentStatus)
}
