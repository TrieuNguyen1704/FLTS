<script setup>
import { onMounted, reactive, ref, watch } from 'vue'
import BaseButton from './BaseButton.vue'
import AppState from './AppState.vue'
import { learningObjectService } from '../services/learningObjectService'
import { toast } from '../stores/toast'
import { createRequestId } from '../utils/uuid'

const props = defineProps({ courseId: { required: true }, learningObject: { type: Object, required: true } })
const emit = defineEmits(['changed'])
const ITEM_UNITS = { quiz: 'câu hỏi', flashcard: 'thẻ', mindmap: 'nút', slide: 'slide' }
const versions = ref([]), loading = ref(true), working = ref(false), error = ref('')
const form = reactive({ topic: '', difficulty: 'medium' })

/**
 * Tải danh sách lịch sử phiên bản của học liệu và điền tham số sinh gần nhất vào biểu mẫu.
 */
async function load() {
  loading.value = true; error.value = ''
  try {
    versions.value = (await learningObjectService.versions(props.courseId, props.learningObject.id)).versions || []
    const params = versions.value[0]?.generation_params || {}
    form.topic = params.topic || ''
    form.difficulty = params.difficulty || 'medium'
  } catch (e) { error.value = e.message || 'Không thể tải lịch sử phiên bản.' }
  finally { loading.value = false }
}

/**
 * Gửi yêu cầu tạo lại một phiên bản nháp mới từ chủ đề và độ khó đã chọn.
 */
async function regenerate() {
  if (form.topic.trim().length < 3) { error.value = 'Chủ đề cần có ít nhất 3 ký tự.'; return }
  if (!window.confirm('Tạo một phiên bản nháp mới từ tài liệu hiện tại? Phiên bản đang xuất bản sẽ không bị thay đổi.')) return
  working.value = true; error.value = ''
  try {
    await learningObjectService.regenerate(props.courseId, props.learningObject.id, {
      request_id: createRequestId(), topic: form.topic.trim(), difficulty: form.difficulty,
    })
    toast.show('Đã đưa yêu cầu tạo lại vào hàng đợi. Phiên bản đang xuất bản vẫn được giữ nguyên.')
    emit('changed')
  } catch (e) { error.value = e.message || 'Không thể tạo lại học liệu.' }
  finally { working.value = false }
}

/**
 * Khôi phục một phiên bản cũ thành bản nháp mới và tải lại danh sách phiên bản.
 */
async function restore(version) {
  if (!window.confirm(`Khôi phục phiên bản ${version.version_number} thành một bản nháp mới?`)) return
  working.value = true; error.value = ''
  try {
    await learningObjectService.restoreVersion(props.courseId, props.learningObject.id, version.id)
    toast.show(`Đã khôi phục phiên bản ${version.version_number} thành bản nháp mới.`)
    await load(); emit('changed')
  } catch (e) { error.value = e.message || 'Không thể khôi phục phiên bản.' }
  finally { working.value = false }
}

watch(() => props.learningObject.current_version, load)
onMounted(load)
</script>

<template>
  <section class="version-panel">
    <header class="version-panel__header">
      <div><h2>Tạo lại và lịch sử phiên bản</h2><p>Tạo bản nháp mới mà không làm gián đoạn học liệu sinh viên đang dùng.</p></div>
    </header>
    <div class="regenerate-form">
      <label><span>Chủ đề</span><input v-model="form.topic" maxlength="500" /></label>
      <label><span>Độ khó</span><select v-model="form.difficulty"><option value="easy">Dễ</option><option value="medium">Trung bình</option><option value="hard">Khó</option></select></label>
      <BaseButton :loading="working" @click="regenerate">Tạo lại từ tài liệu</BaseButton>
    </div>
    <p v-if="error" class="form-error">{{ error }}</p>
    <AppState v-if="loading" type="loading" title="Đang tải phiên bản" message="Vui lòng chờ trong giây lát." />
    <div v-else class="version-table-wrap">
      <table class="version-table"><thead><tr><th>Phiên bản</th><th>Nguồn thay đổi</th><th>Nội dung</th><th>Ngày tạo</th><th></th></tr></thead>
        <tbody><tr v-for="version in versions" :key="version.id">
          <td><strong>v{{ version.version_number }}</strong> <span v-if="version.is_published" class="published-label">Đang phát hành</span></td>
          <td>{{ ({ generated: 'AI tạo', edited: 'Giảng viên chỉnh sửa', restored: 'Khôi phục', copied: 'Sao chép từ lớp khác' })[version.change_type] || version.change_type }}</td>
          <td>{{ version.item_count }} {{ ITEM_UNITS[learningObject.type] || 'mục' }}</td><td>{{ new Date(version.created_at).toLocaleString('vi-VN') }}</td>
          <td><BaseButton v-if="!version.is_published" variant="secondary" :disabled="working" @click="restore(version)">Khôi phục</BaseButton></td>
        </tr></tbody>
      </table>
    </div>
  </section>
</template>

<style scoped>
.version-panel{margin-top:24px;padding:24px;border:1px solid var(--color-border);background:var(--color-surface)}.version-panel__header h2{margin:0 0 4px}.version-panel__header p{margin:0;color:var(--color-text-2)}
.regenerate-form{display:grid;grid-template-columns:1fr 180px auto;gap:12px;align-items:end;margin:20px 0}.regenerate-form label{display:grid;gap:6px;font-weight:650;font-size:.84rem}.regenerate-form input,.regenerate-form select{height:42px;border:1px solid var(--color-border);padding:0 12px;background:var(--color-surface)}.form-error{color:var(--color-danger)}.version-table-wrap{overflow:auto}.version-table{width:100%;border-collapse:collapse}.version-table th,.version-table td{padding:12px;border-top:1px solid var(--color-border);text-align:left;font-size:.84rem}.published-label{display:inline-block;margin-left:6px;color:var(--color-success);background:var(--color-success-bg);padding:2px 7px;font-size:.72rem}.version-table :deep(.button){min-height:34px;padding:6px 10px}@media(max-width:760px){.regenerate-form{grid-template-columns:1fr}.version-table{min-width:680px}}
</style>
