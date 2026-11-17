<script setup>
import { computed, useId } from 'vue'
import { PhCaretDown } from '@phosphor-icons/vue'

defineOptions({ inheritAttrs: false })

const props = defineProps({
  label: { type: String, required: true },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  required: Boolean,
  disabled: Boolean,
  hideLabel: Boolean,
})

const [model, modifiers] = defineModel({
  set(value) {
    if (modifiers.trim && typeof value === 'string') value = value.trim()
    if (modifiers.number) {
      const parsed = parseFloat(value)
      return Number.isNaN(parsed) ? value : parsed
    }
    return value
  },
})

const id = useId()
const describedBy = computed(() => {
  const ids = []
  if (props.hint) ids.push(`${id}-hint`)
  if (props.error) ids.push(`${id}-error`)
  return ids.length ? ids.join(' ') : undefined
})
</script>

<template>
  <div class="field">
    <label class="field__label" :class="{ 'sr-only': hideLabel }" :for="id">{{ label }} <em v-if="required" aria-hidden="true">*</em></label>
    <div class="field__control">
      <select :id="id" v-model="model" v-bind="$attrs" class="field__select" :required="required" :disabled="disabled" :aria-invalid="Boolean(error)" :aria-describedby="describedBy">
        <slot />
      </select>
      <PhCaretDown class="field__caret" :size="16" aria-hidden="true" />
    </div>
    <p v-if="hint" :id="`${id}-hint`" class="field__hint">{{ hint }}</p>
    <p v-if="error" :id="`${id}-error`" class="field__error">{{ error }}</p>
  </div>
</template>
