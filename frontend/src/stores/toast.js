import { computed, reactive } from 'vue'

// Messages are queued so a burst (e.g. two background tasks finishing together) does not
// overwrite one another. Errors stay on screen longer; repeating the current message is ignored.
const SUCCESS_MS = 4200
const ERROR_MS = 7000
const MAX_QUEUED = 5

const state = reactive({ queue: [] })
let timeoutId
let nextId = 1

const current = computed(() => state.queue[0] || null)

/** Lên lịch tự động ẩn thông báo hiện tại theo thời lượng tương ứng với mức độ. */
function schedule() {
  clearTimeout(timeoutId)
  if (!current.value) return
  timeoutId = window.setTimeout(hide, current.value.tone === 'error' ? ERROR_MS : SUCCESS_MS)
}

/** Thêm thông báo mới vào hàng đợi hiển thị (bỏ qua nếu trùng thông báo cuối cùng). */
function show(message, tone = 'success') {
  if (!message) return
  const last = state.queue[state.queue.length - 1]
  if (last && last.message === message && last.tone === tone) return
  state.queue.push({ id: nextId++, message, tone })
  if (state.queue.length > MAX_QUEUED) state.queue.splice(1, 1)
  if (state.queue.length === 1) schedule()
}

/** Ẩn thông báo đang hiển thị và chuyển sang thông báo kế tiếp trong hàng đợi. */
function hide() {
  state.queue.shift()
  schedule()
}

export const toast = {
  state,
  current,
  pending: computed(() => Math.max(0, state.queue.length - 1)),
  show,
  hide,
}
