<script setup>
import { toast } from '../stores/toast'
</script>

<template>
  <!-- Live regions stay mounted so screen readers announce each new message. -->
  <div class="toast-region" aria-live="polite" aria-atomic="true">
    <Transition name="toast" mode="out-in">
      <button
        v-if="toast.current.value"
        :key="toast.current.value.id"
        type="button"
        class="toast"
        :class="`toast--${toast.current.value.tone}`"
        :role="toast.current.value.tone === 'error' ? 'alert' : 'status'"
        title="Bấm để đóng"
        @click="toast.hide"
      >
        <strong>{{ toast.current.value.tone === 'error' ? 'Cần kiểm tra' : 'Đã cập nhật' }}</strong>
        <span>{{ toast.current.value.message }}</span>
        <small v-if="toast.pending.value" class="toast__more">Còn {{ toast.pending.value }} thông báo · bấm để xem tiếp</small>
      </button>
    </Transition>
  </div>
</template>

<style scoped>
.toast__more { color: var(--color-text-3); font-size: 0.75rem; }
</style>
