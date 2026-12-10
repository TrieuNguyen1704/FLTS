<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { PhX } from '@phosphor-icons/vue'
import BaseButton from './BaseButton.vue'

const props = defineProps({
  // Views bind either a flag or the record the dialog is about (e.g. the document to delete);
  // any truthy value opens the dialog and closing emits false.
  modelValue: { type: [Boolean, Object], default: false },
  title: { type: String, required: true },
  confirmLabel: { type: String, default: 'Xác nhận' },
  cancelLabel: { type: String, default: 'Hủy' },
  // Dialogs that act through their own buttons (e.g. "Thêm vào lớp") have nothing to confirm.
  hideConfirm: Boolean,
  danger: Boolean,
  loading: Boolean
})
const emit = defineEmits(['update:modelValue', 'confirm'])

const open = computed(() => Boolean(props.modelValue))
const dialog = ref(null)
let returnFocusTo = null

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

/**
 * Đóng hộp thoại bằng cách phát sự kiện cập nhật modelValue về false.
 */
function close() {
  emit('update:modelValue', false)
}

/**
 * Lấy danh sách các phần tử có thể focus và đang hiển thị bên trong hộp thoại.
 */
function focusables() {
  return dialog.value ? [...dialog.value.querySelectorAll(FOCUSABLE)].filter((el) => el.offsetParent !== null) : []
}

// Esc closes; Tab and Shift+Tab stay inside the dialog while it is open.
/**
 * Xử lý phím Esc để đóng hộp thoại và giữ vòng lặp focus Tab bên trong dialog.
 */
function onKeydown(event) {
  if (event.key === 'Escape') {
    event.stopPropagation()
    close()
    return
  }
  if (event.key !== 'Tab') return
  const items = focusables()
  if (!items.length) {
    event.preventDefault()
    return
  }
  const first = items[0]
  const last = items[items.length - 1]
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

watch(open, async (isOpen) => {
  if (isOpen) {
    returnFocusTo = document.activeElement
    await nextTick()
    // Start on the first field when there is one, otherwise on the dialog itself.
    const field = dialog.value?.querySelector('.modal__body input, .modal__body textarea, .modal__body select')
    ;(field || dialog.value)?.focus()
  } else if (returnFocusTo && typeof returnFocusTo.focus === 'function') {
    returnFocusTo.focus()
    returnFocusTo = null
  }
}, { immediate: true })

onBeforeUnmount(() => {
  if (open.value && returnFocusTo && typeof returnFocusTo.focus === 'function') returnFocusTo.focus()
})
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="modal-backdrop" @click.self="close">
      <section ref="dialog" class="modal" role="dialog" aria-modal="true" :aria-label="title" tabindex="-1" @keydown="onKeydown">
        <header class="modal__header">
          <h2>{{ title }}</h2>
          <button class="icon-button" type="button" aria-label="Đóng" @click="close"><PhX :size="20" /></button>
        </header>
        <div class="modal__body"><slot /></div>
        <footer class="modal__footer">
          <BaseButton variant="secondary" @click="close">{{ cancelLabel }}</BaseButton>
          <BaseButton v-if="!hideConfirm" :variant="danger ? 'danger' : 'primary'" :loading="loading" @click="$emit('confirm')">
            {{ confirmLabel }}
          </BaseButton>
        </footer>
      </section>
    </div>
  </Teleport>
</template>
