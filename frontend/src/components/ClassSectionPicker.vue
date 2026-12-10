<script setup>
defineProps({
  sections: { type: Array, required: true },
  modelValue: { type: Number, default: null },
  allowAll: Boolean,
  label: { type: String, default: 'Lớp học phần' },
})
const emit = defineEmits(['update:modelValue'])

/**
 * Xử lý sự kiện thay đổi lựa chọn lớp học phần và phát giá trị mới.
 */
function onChange(event) {
  const value = event.target.value
  emit('update:modelValue', value === '' ? null : Number(value))
}
</script>

<template>
  <label class="class-picker">
    <span class="class-picker__label">{{ label }}</span>
    <select :value="modelValue ?? ''" :aria-label="label" @change="onChange">
      <option v-if="allowAll" value="">Tất cả lớp</option>
      <option v-for="section in sections" :key="section.id" :value="section.id">
        {{ section.name }} ({{ section.code }})
      </option>
    </select>
  </label>
</template>

<style scoped>
.class-picker {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  min-width: 0;
}
.class-picker__label {
  color: var(--color-text-2);
  font-size: 0.85rem;
  font-weight: 600;
  white-space: nowrap;
}
.class-picker select {
  min-width: 0;
  max-width: 100%;
  padding: 8px 12px;
  border: 1px solid var(--color-input-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  color: var(--color-text);
  font-weight: 600;
}
@media (max-width: 640px) {
  .class-picker { display: flex; flex-direction: column; align-items: stretch; width: 100%; }
  .class-picker select { width: 100%; }
}
</style>
