import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'

const LEAVE_MESSAGE = 'Bạn có thay đổi chưa lưu. Rời trang sẽ mất các thay đổi này. Bạn vẫn muốn rời trang?'

/**
 * Cảnh báo người dùng khi rời trang hoặc đóng tab mà còn thay đổi chưa lưu trong biểu mẫu.
 *
 * @param {object} form Biểu mẫu phản ứng (reactive) đang được chỉnh sửa.
 * @param {import('vue').Ref} object Ref được thay thế mỗi khi dữ liệu từ máy chủ được tải hoặc lưu.
 */
export function useUnsavedChanges(form, object) {
  const snapshot = ref(null)
  let bypass = false

  /** Tuần tự hóa trạng thái biểu mẫu hiện tại để so sánh thay đổi. */
  const serialize = () => JSON.stringify(form)
  const isDirty = computed(() => snapshot.value !== null && serialize() !== snapshot.value)

  /** Đánh dấu trạng thái hiện tại của biểu mẫu là đã lưu (sạch). */
  function markClean() {
    snapshot.value = serialize()
  }

  // Let a deliberate navigation through (e.g. after deleting the object).
  /** Cho phép điều hướng rời trang mà không hiện hộp thoại xác nhận. */
  function allowLeave() {
    bypass = true
  }

  watch(object, () => nextTick(markClean))

  onBeforeRouteLeave(() => {
    if (bypass || !isDirty.value) return true
    return window.confirm(LEAVE_MESSAGE)
  })

  /** Chặn đóng hoặc tải lại tab trình duyệt khi biểu mẫu còn dữ liệu chưa lưu. */
  function onBeforeUnload(event) {
    if (bypass || !isDirty.value) return
    event.preventDefault()
    event.returnValue = ''
  }
  onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

  return { isDirty, markClean, allowLeave }
}
