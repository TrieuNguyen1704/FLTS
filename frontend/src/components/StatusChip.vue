<script setup>
defineProps({
  tone: {
    type: String,
    default: 'neutral',
    validator: (value) => ['neutral', 'info', 'success', 'warning', 'danger', 'draft'].includes(value),
  },
  label: { type: String, required: true },
  ai: { type: Boolean, default: false },
})
</script>

<template>
  <span class="status-chip" :class="`status-chip--${tone}`">
    <span>{{ label }}</span>
    <span v-if="ai" class="status-chip__tag">AI</span>
  </span>
</template>
