<script setup>
import { PhCircleNotch, PhTray, PhWarningCircle } from '@phosphor-icons/vue'
import BaseButton from './BaseButton.vue'

defineProps({
  type: { type: String, default: 'empty' },
  title: { type: String, required: true },
  message: { type: String, required: true },
  actionLabel: String,
})
defineEmits(['action'])
</script>

<template>
  <div class="app-state" :class="`app-state--${type}`" :role="type === 'error' ? 'alert' : undefined" :aria-busy="type === 'loading' ? 'true' : undefined">
    <div class="app-state__icon" aria-hidden="true">
      <PhCircleNotch v-if="type === 'loading'" :size="22" weight="bold" class="spinner" />
      <PhWarningCircle v-else-if="type === 'error'" :size="22" />
      <PhTray v-else :size="22" />
    </div>

    <h3>{{ title }}</h3>
    <p>{{ message }}</p>

    <BaseButton v-if="actionLabel" variant="secondary" @click="$emit('action')">
      {{ actionLabel }}
    </BaseButton>
  </div>
</template>

<style scoped>
.spinner {
  animation: spin 0.9s linear infinite;
}

@media (prefers-reduced-motion: reduce) {
  .spinner {
    animation-duration: 3s;
  }
}
</style>
