<script setup>
import { reactive, ref } from 'vue'
import AppModal from './AppModal.vue'
import AppState from './AppState.vue'
import BaseButton from './BaseButton.vue'
import BaseInput from './BaseInput.vue'
import { classSectionService } from '../services/classSectionService'
import { toast } from '../stores/toast'

const props = defineProps({
  courseId: { type: [Number, String], required: true },
  sections: { type: Array, required: true },
  selectedId: { type: Number, default: null },
})
const emit = defineEmits(['changed', 'select'])

const showForm = ref(false)
const editing = ref(null)
const saving = ref(false)
const form = reactive({ name: '', code: '' })
const formErrors = reactive({ name: '', code: '' })
const sectionToDelete = ref(null)
const deleting = ref(false)
const sectionToRegenerate = ref(null)
const regenerating = ref(false)
const togglingId = ref(null)

/**
 * Mở biểu mẫu tạo mới lớp học phần và đặt lại dữ liệu nhập.
 */
function openCreate() {
  editing.value = null
  Object.assign(form, { name: '', code: '' })
  Object.assign(formErrors, { name: '', code: '' })
  showForm.value = true
}

/**
 * Mở biểu mẫu chỉnh sửa với thông tin của lớp học phần được chọn.
 */
function openEdit(section) {
  editing.value = section
  Object.assign(form, { name: section.name, code: section.code })
  Object.assign(formErrors, { name: '', code: '' })
  showForm.value = true
}

/**
 * Kiểm tra hợp lệ và lưu lớp học phần (tạo mới hoặc cập nhật).
 */
async function save() {
  formErrors.name = form.name.trim() ? '' : 'Vui lòng nhập tên lớp.'
  formErrors.code = form.code.trim() ? '' : 'Vui lòng nhập mã lớp.'
  if (formErrors.name || formErrors.code) return
  saving.value = true
  try {
    const payload = { name: form.name.trim(), code: form.code.trim() }
    const result = editing.value
      ? await classSectionService.update(props.courseId, editing.value.id, payload)
      : await classSectionService.create(props.courseId, payload)
    toast.show(result.message || 'Đã lưu lớp học phần.')
    showForm.value = false
    emit('changed', editing.value ? null : result.class_section?.id)
  } catch (requestError) {
    const errors = requestError.errors || {}
    formErrors.name = errors.name?.[0] || ''
    formErrors.code = errors.code?.[0] || (errors.name ? '' : requestError.message)
  } finally {
    saving.value = false
  }
}

/**
 * Xác nhận và thực hiện xóa lớp học phần đang chọn.
 */
async function confirmDelete() {
  if (!sectionToDelete.value) return
  deleting.value = true
  try {
    const result = await classSectionService.destroy(props.courseId, sectionToDelete.value.id)
    toast.show(result.message || 'Đã xóa lớp học phần.')
    sectionToDelete.value = null
    emit('changed')
  } catch (requestError) {
    // The API explains in Vietnamese why a section cannot go (students, learning objects, last section).
    toast.show(requestError.message || 'Không thể xóa lớp học phần.', 'error')
    sectionToDelete.value = null
  } finally {
    deleting.value = false
  }
}

/**
 * Xác nhận và tạo lại mã tham gia mới cho lớp học phần.
 */
async function confirmRegenerate() {
  if (!sectionToRegenerate.value) return
  regenerating.value = true
  try {
    await classSectionService.regenerateCode(props.courseId, sectionToRegenerate.value.id)
    toast.show(`Đã tạo mã tham gia mới cho ${sectionToRegenerate.value.name}.`)
    sectionToRegenerate.value = null
    emit('changed')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể tạo mã mới.', 'error')
  } finally {
    regenerating.value = false
  }
}

/**
 * Bật hoặc tắt trạng thái cho phép sinh viên tham gia lớp học phần.
 */
async function toggle(section) {
  togglingId.value = section.id
  try {
    const result = await classSectionService.toggleEnrollment(props.courseId, section.id)
    toast.show(result.message || 'Đã cập nhật trạng thái tham gia.')
    emit('changed')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể cập nhật trạng thái tham gia.', 'error')
  } finally {
    togglingId.value = null
  }
}

/**
 * Sao chép mã tham gia của lớp học phần vào bộ nhớ tạm.
 */
async function copyCode(section) {
  try {
    await navigator.clipboard.writeText(section.enrollment_code)
    toast.show(`Đã sao chép mã tham gia của ${section.name}.`)
  } catch {
    toast.show('Không thể sao chép mã vào bộ nhớ tạm.', 'error')
  }
}
</script>

<template>
  <header class="section-header">
    <div>
      <h2>Lớp học phần</h2>
      <p>Mỗi lớp có mã tham gia, danh sách sinh viên và bộ học liệu riêng. Tài liệu nguồn dùng chung cho mọi lớp.</p>
    </div>
    <BaseButton @click="openCreate">+ Tạo lớp</BaseButton>
  </header>

  <div v-if="sections.length" class="document-table-wrap">
    <table class="document-table section-table">
      <thead>
        <tr>
          <th>Lớp</th>
          <th>Mã tham gia</th>
          <th>Trạng thái</th>
          <th>Sinh viên</th>
          <th>Học liệu</th>
          <th aria-label="Thao tác" />
        </tr>
      </thead>
      <tbody>
        <tr v-for="section in sections" :key="section.id" :class="{ 'section-row--selected': section.id === selectedId }">
          <td>
            <strong>{{ section.name }}</strong>
            <span class="subtext">Mã lớp {{ section.code }}</span>
          </td>
          <td>
            <button type="button" class="code-chip" :title="`Sao chép mã ${section.enrollment_code}`" @click="copyCode(section)">
              {{ section.enrollment_code }}
            </button>
          </td>
          <td>
            <span class="status-chip" :class="section.is_enrollment_open ? 'status-chip--active' : 'status-chip--inactive'">
              {{ section.is_enrollment_open ? 'Đang mở' : 'Đã đóng' }}
            </span>
          </td>
          <td>{{ section.students_count ?? 0 }}</td>
          <td>{{ section.learning_objects_count ?? 0 }}</td>
          <td class="table-actions section-actions">
            <BaseButton v-if="section.id !== selectedId" variant="secondary" @click="emit('select', section.id)">Chọn</BaseButton>
            <span v-else class="count-chip">Đang chọn</span>
            <BaseButton variant="secondary" @click="openEdit(section)">Sửa</BaseButton>
            <BaseButton variant="secondary" :loading="togglingId === section.id" @click="toggle(section)">
              {{ section.is_enrollment_open ? 'Đóng tham gia' : 'Mở tham gia' }}
            </BaseButton>
            <BaseButton variant="secondary" @click="sectionToRegenerate = section">Đổi mã</BaseButton>
            <BaseButton variant="danger-ghost" @click="sectionToDelete = section">Xóa</BaseButton>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
  <AppState v-else title="Khóa học chưa có lớp" message="Hãy tạo lớp học phần đầu tiên." action-label="Tạo lớp" @action="openCreate" />

  <AppModal
    v-model="showForm"
    :title="editing ? `Sửa ${editing.name}` : 'Tạo lớp học phần'"
    :confirm-label="editing ? 'Lưu thay đổi' : 'Tạo lớp'"
    :loading="saving"
    @confirm="save"
  >
    <form class="section-form" @submit.prevent="save">
      <BaseInput v-model="form.name" label="Tên lớp" placeholder="Ví dụ: SE-K27 Sáng thứ 2" :error="formErrors.name" required />
      <BaseInput v-model="form.code" label="Mã lớp" placeholder="Ví dụ: SE01" :error="formErrors.code" required />
      <p class="modal-notice">Mã lớp chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới. Tên và mã không được trùng với lớp khác trong khóa.</p>
    </form>
  </AppModal>

  <AppModal
    :model-value="Boolean(sectionToDelete)"
    title="Xác nhận xóa lớp"
    confirm-label="Xóa lớp"
    :danger="true"
    :loading="deleting"
    @update:model-value="sectionToDelete = null"
    @confirm="confirmDelete"
  >
    <p>Bạn có chắc chắn muốn xóa <strong>{{ sectionToDelete?.name }}</strong>?</p>
    <p class="modal-notice">Chỉ xóa được lớp không còn sinh viên và học liệu. Khóa học luôn cần ít nhất một lớp.</p>
  </AppModal>

  <AppModal
    :model-value="Boolean(sectionToRegenerate)"
    title="Đổi mã tham gia"
    confirm-label="Đổi mã mới"
    :danger="true"
    :loading="regenerating"
    @update:model-value="sectionToRegenerate = null"
    @confirm="confirmRegenerate"
  >
    <p>Tạo mã tham gia mới cho <strong>{{ sectionToRegenerate?.name }}</strong>?</p>
    <p class="modal-notice">Mã cũ (<code>{{ sectionToRegenerate?.enrollment_code }}</code>) hết hiệu lực ngay. Sinh viên đã ở trong lớp không bị ảnh hưởng.</p>
  </AppModal>
</template>

<style scoped>
.subtext { display: block; color: var(--color-text-3); font-size: 0.8rem; }
.code-chip {
  padding: 4px 10px;
  border: 1px dashed var(--color-accent-border);
  border-radius: var(--radius-sm);
  background: var(--color-accent-subtle);
  color: var(--color-accent);
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-weight: 700;
  cursor: pointer;
}
.section-row--selected { background: var(--color-accent-subtle); }
.section-actions { display: flex; flex-wrap: wrap; gap: var(--space-2); justify-content: flex-end; }
.section-form { display: grid; gap: 14px; }
.modal-notice { color: var(--color-text-3); font-size: 0.85rem; }
@media (max-width: 760px) {
  .section-actions { justify-content: flex-start; }
}
</style>
