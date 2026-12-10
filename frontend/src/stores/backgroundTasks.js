import { computed, reactive } from 'vue'
import { taskService } from '../services/taskService'
import { authStore } from './auth'
import { isObservedTerminalTransition } from './taskTransitions'
import { toast } from './toast'

const state = reactive({
  tasks: [],
  activeCount: 0,
  loading: false,
  retryingId: null,
  isDrawerOpen: false,
})

let pollTimeoutId = null
let isInitialized = false

// Keep every observed status, including active ones. A terminal task that first enters
// the limited history list is historical context, not evidence of a new transition.
const observedTaskStatuses = new Map()

/** Lấy danh sách tác vụ nền của giảng viên và phát thông báo khi có tác vụ vừa hoàn tất hoặc lỗi. */
async function fetchTasks() {
  const currentUser = authStore.user.value
  if (!currentUser || currentUser.role !== 'lecturer') {
    state.tasks = []
    state.activeCount = 0
    return
  }

  try {
    const data = await taskService.getTasks()
    const incomingTasks = data.tasks || []
    state.activeCount = data.active_count || 0

    if (!isInitialized) {
      // First run: register current states without spamming notifications
      for (const t of incomingTasks) {
        observedTaskStatuses.set(t.id, t.status)
      }
      isInitialized = true
    } else {
      // Notify only for a task this browser actually observed while it was active.
      // Deleting another object can move old terminal runs into the API's limited list;
      // those newly visible history rows must be registered silently.
      for (const t of incomingTasks) {
        const prevStatus = observedTaskStatuses.get(t.id)
        if (isObservedTerminalTransition(prevStatus, t.status)) {
          if (['completed', 'processed'].includes(t.status)) {
            toast.show(`Tác vụ "${t.title}" đã hoàn tất thành công.`, 'success')
          } else if (t.status === 'failed') {
            const msg = t.error_message ? `: ${t.error_message}` : ''
            toast.show(`Tác vụ "${t.title}" xử lý thất bại${msg}`, 'error')
          }
        }
        observedTaskStatuses.set(t.id, t.status)
      }
    }

    state.tasks = incomingTasks
  } catch (err) {
    // Silent fail during background polling to prevent disruption
    console.warn('Background task polling warning:', err)
  }
}

/** Lên lịch lần thăm dò tiếp theo tùy theo tab có đang hiển thị và có tác vụ chạy hay không. */
function scheduleNextPoll() {
  clearTimeout(pollTimeoutId)
  if (typeof document !== 'undefined' && document.visibilityState === 'hidden') {
    return // paused while tab is hidden
  }
  const currentUser = authStore.user.value
  if (!currentUser || currentUser.role !== 'lecturer') {
    return
  }

  // 3.5s if there are active jobs in flight, 15s when idle
  const delay = state.activeCount > 0 ? 3500 : 15000
  pollTimeoutId = setTimeout(async () => {
    await fetchTasks()
    scheduleNextPoll()
  }, delay)
}

/** Tạm dừng hoặc khôi phục thăm dò tác vụ nền khi người dùng chuyển tab trình duyệt. */
function handleVisibilityChange() {
  if (document.visibilityState === 'visible') {
    // Immediate refresh on return
    fetchTasks().then(() => scheduleNextPoll())
  } else {
    clearTimeout(pollTimeoutId)
  }
}

let listenerAttached = false

/** Bắt đầu vòng lặp thăm dò tác vụ nền và gắn sự kiện theo dõi hiển thị tab. */
function startPolling() {
  if (!listenerAttached && typeof document !== 'undefined') {
    document.addEventListener('visibilitychange', handleVisibilityChange)
    listenerAttached = true
  }
  fetchTasks().then(() => scheduleNextPoll())
}

/** Dừng vòng lặp thăm dò tác vụ nền và gỡ bỏ sự kiện theo dõi hiển thị tab. */
function stopPolling() {
  clearTimeout(pollTimeoutId)
  if (listenerAttached && typeof document !== 'undefined') {
    document.removeEventListener('visibilitychange', handleVisibilityChange)
    listenerAttached = false
  }
}

/** Gửi yêu cầu thử lại một tác vụ nền bị lỗi (xử lý tài liệu hoặc tạo học liệu). */
async function retryTask(task) {
  state.retryingId = task.id
  try {
    if (task.type === 'document_processing') {
      await taskService.retryDocumentTask(task.course_id, task.resource_id)
    } else if (typeof task.type === 'string' && task.type.endsWith('_generation')) {
      // quiz/flashcard/mindmap/slide all share LearningObjectController@retryGeneration.
      await taskService.retryGenerationTask(task.course_id, task.resource_id)
    } else {
      throw new Error(`Không hỗ trợ thử lại loại tác vụ "${task.type}".`)
    }
    toast.show(`Đã gửi lại yêu cầu xử lý cho "${task.title}".`, 'success')
    // Forget the old run so a reused identifier can be observed from its next active state.
    observedTaskStatuses.delete(task.id)
    await fetchTasks()
    scheduleNextPoll()
  } catch (err) {
    toast.show(err.message || 'Không thể thử lại tác vụ.', 'error')
  } finally {
    state.retryingId = null
  }
}

/** Đóng hoặc mở ngăn kéo danh sách tác vụ nền. */
function toggleDrawer() {
  state.isDrawerOpen = !state.isDrawerOpen
}

/** Đóng ngăn kéo danh sách tác vụ nền. */
function closeDrawer() {
  state.isDrawerOpen = false
}

export const backgroundTasks = {
  state,
  hasActiveTasks: computed(() => state.activeCount > 0),
  fetchTasks,
  startPolling,
  stopPolling,
  retryTask,
  toggleDrawer,
  closeDrawer,
}
