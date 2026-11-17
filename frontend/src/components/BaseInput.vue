<script setup>
import { useId } from 'vue'

defineProps({
  modelValue: { type: String, default: '' },
  label: { type: String, required: true },
  type: { type: String, default: 'text' },
  placeholder: { type: String, default: '' },
  error: { type: String, default: '' },
  required: Boolean,
  disabled: Boolean,
})
defineEmits(['update:modelValue'])

const id = useId()
</script>

<template>
  <div class="field">
    <label class="field__label" :for="id">{{ label }} <em v-if="required" aria-hidden="true">*</em></label>
    <input :id="id" :value="modelValue" :type="type" :placeholder="placeholder" :aria-invalid="Boolean(error)" :aria-describedby="error ? `${id}-error` : undefined" :aria-required="required || undefined" :disabled="disabled" @input="$emit('update:modelValue', $event.target.value)" />
    <p v-if="error" :id="`${id}-error`" class="field__error">{{ error }}</p>
  </div>
</template>
