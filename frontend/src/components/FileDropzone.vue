<script setup>
import { ref } from 'vue'

const props = defineProps({
  // From /api/settings/documents (useDocumentSettings); the server enforces the same limit.
  maxMb: { type: Number, default: 50 },
})
const emit = defineEmits(['selected'])
const dragging = ref(false)
const input = ref(null)
const error = ref('')

/**
 * Kiểm tra định dạng (PDF, DOC, DOCX) và dung lượng tối đa của tệp tin.
 */
function validate(file) {
  const extension = file?.name?.split('.').pop()?.toLowerCase()
  if (!file || !['pdf', 'doc', 'docx'].includes(extension)) {
    return 'Vui lòng chọn tệp tin có định dạng PDF, DOC hoặc DOCX.'
  }
  if (file.size > props.maxMb * 1024 * 1024) {
    return `Dung lượng tệp tin vượt quá giới hạn tối đa ${props.maxMb} MB.`
  }
  return ''
}

// Emits the valid files of one pick or drop (Ctrl/Shift-click selects several); invalid ones are named in the error.
/**
 * Lọc danh sách tệp được chọn hoặc kéo thả, hiển thị lỗi cho tệp không hợp lệ và phát các tệp đạt yêu cầu.
 */
function select(fileList) {
  const files = Array.from(fileList || [])
  const rejected = files.map((file) => ({ file, reason: validate(file) })).filter((item) => item.reason)
  error.value = files.length === 1
    ? rejected[0]?.reason || ''
    : rejected.map((item) => `${item.file.name}: ${item.reason}`).join(' ')
  const accepted = files.filter((file) => !rejected.some((item) => item.file === file))
  if (accepted.length) emit('selected', accepted)
}

/**
 * Nhận danh sách tệp từ thẻ input và xóa giá trị input để cho phép chọn lại cùng tệp.
 */
function fromInput(event) {
  select(event.target.files)
  event.target.value = ''
}

/**
 * Xử lý sự kiện thả tệp vào vùng dropzone.
 */
function drop(event) {
  dragging.value = false
  select(event.dataTransfer.files)
}
</script>

<template>
  <div
    class="dropzone"
    :class="{ 'dropzone--active': dragging }"
    @dragover.prevent="dragging = true"
    @dragleave="dragging = false"
    @drop.prevent="drop"
    @click="input.click()"
  >
    <input
      ref="input"
      class="sr-only"
      type="file"
      multiple
      accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
      @change="fromInput"
    />
    <div class="dropzone__icon">
      <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
        <polyline points="17 8 12 3 7 8" />
        <line x1="12" y1="3" x2="12" y2="15" />
      </svg>
    </div>
    <h3>Tải lên tài liệu giáo trình</h3>
    <p>
      Kéo thả một hoặc nhiều tệp vào đây, hoặc
      <button type="button" class="link-button" @click.stop="input.click()">chọn tệp từ máy tính</button>
    </p>
    <small>Hỗ trợ tài liệu: PDF, DOC, DOCX · Tối đa: {{ maxMb }} MB</small>
    <small class="dropzone-note">
      Slide nên xuất ra PDF từ PowerPoint. Trang scan hoặc ảnh chụp có chữ vẫn được đọc tự động.
    </small>
    <p v-if="error" class="field__error">{{ error }}</p>
  </div>
</template>
