<script setup>
import { PhX } from '@phosphor-icons/vue'
import BaseButton from './BaseButton.vue'

defineProps({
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
defineEmits(['update:modelValue', 'confirm'])
</script>

<template>
  <Teleport to="body">
    <div v-if="Boolean(modelValue)" class="modal-backdrop" @click.self="$emit('update:modelValue', false)">
      <section class="modal" role="dialog" aria-modal="true" :aria-label="title">
        <header class="modal__header">
          <h2>{{ title }}</h2>
          <button class="icon-button" type="button" aria-label="Đóng" @click="$emit('update:modelValue', false)"><PhX :size="20" /></button>
        </header>
        <div class="modal__body"><slot /></div>
        <footer class="modal__footer">
          <BaseButton variant="secondary" @click="$emit('update:modelValue', false)">{{ cancelLabel }}</BaseButton>
          <BaseButton v-if="!hideConfirm" :variant="danger ? 'danger' : 'primary'" :loading="loading" @click="$emit('confirm')">
            {{ confirmLabel }}
          </BaseButton>
        </footer>
      </section>
    </div>
  </Teleport>
</template>
