import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'

const LEAVE_MESSAGE = 'Bạn có thay đổi chưa lưu. Rời trang sẽ mất các thay đổi này. Bạn vẫn muốn rời trang?'

/**
 * Warns before leaving an editor with unsaved edits (in-app navigation and closing the tab).
 *
 * The editors reload `form` through hydrate(), which always replaces `object`; each replacement is
 * the new saved state, so the snapshot is taken right after it.
 *
 * @param {object} form reactive form edited by the user
 * @param {import('vue').Ref} object ref replaced whenever the server state is loaded or saved
 */
export function useUnsavedChanges(form, object) {
  const snapshot = ref(null)
  let bypass = false

  const serialize = () => JSON.stringify(form)
  const isDirty = computed(() => snapshot.value !== null && serialize() !== snapshot.value)

  function markClean() {
    snapshot.value = serialize()
  }

  // Let a deliberate navigation through (e.g. after deleting the object).
  function allowLeave() {
    bypass = true
  }

  watch(object, () => nextTick(markClean))

  onBeforeRouteLeave(() => {
    if (bypass || !isDirty.value) return true
    return window.confirm(LEAVE_MESSAGE)
  })

  function onBeforeUnload(event) {
    if (bypass || !isDirty.value) return
    event.preventDefault()
    event.returnValue = ''
  }
  onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

  return { isDirty, markClean, allowLeave }
}
