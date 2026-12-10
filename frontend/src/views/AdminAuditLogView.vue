<script setup>
import { onMounted, reactive, ref } from 'vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import { adminService } from '../services/adminService'
import { toast } from '../stores/toast'

const logs = ref([])
const actions = ref([])
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const loading = ref(true)
const exporting = ref(false)
const error = ref('')
const filters = reactive({ q: '', action: '', from: '', to: '', page: 1, per_page: 20 })

/** Tải danh sách nhật ký quản trị theo bộ lọc và trang hiện tại. */
async function loadLogs(page = 1) {
  filters.page = page
  loading.value = true
  error.value = ''
  try {
    const response = await adminService.auditLogs(filters)
    logs.value = response.audit_logs
    actions.value = response.actions
    pagination.value = response.pagination
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải lịch sử quản trị.'
  } finally {
    loading.value = false
  }
}

/** Xuất danh sách nhật ký quản trị theo bộ lọc hiện tại ra tệp CSV. */
async function exportCsv() {
  exporting.value = true
  try {
    await adminService.exportAuditLogs({
      q: filters.q,
      action: filters.action,
      from: filters.from,
      to: filters.to,
    })
    toast.show('Đã xuất tệp CSV lịch sử quản trị.')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể xuất lịch sử quản trị.', 'error')
  } finally {
    exporting.value = false
  }
}

/** Chuyển đổi mã hành động quản trị sang nhãn hiển thị tiếng Việt. */
function actionLabel(action) {
  return {
    account_role_changed: 'Đổi vai trò',
    account_status_changed: 'Đổi trạng thái',
    account_role_and_status_changed: 'Đổi vai trò và trạng thái',
    account_session_revoked: 'Thu hồi phiên đăng nhập',
    account_verification_resent: 'Gửi lại email xác minh',
    lecturer_rejected: 'Từ chối giảng viên',
    document_run_retried: 'Thử lại xử lý tài liệu',
    failed_job_retried: 'Thử lại tác vụ hàng đợi',
    failed_job_deleted: 'Xóa tác vụ lỗi',
    system_settings_updated: 'Cập nhật cài đặt hệ thống',
  }[action] || action
}
/** Chuyển đổi mã vai trò người dùng sang nhãn tiếng Việt. */
function roleLabel(role) { return { admin: 'Quản trị viên', lecturer: 'Giảng viên', student: 'Sinh viên' }[role] || role }
/** Chuyển đổi mã trạng thái tài khoản sang nhãn tiếng Việt. */
function statusLabel(status) { return { active: 'Hoạt động', suspended: 'Tạm khóa', pending: 'Chờ duyệt' }[status] || status }
/** Định dạng chuỗi thay đổi giá trị trước và sau của một trường nhật ký. */
function transition(log, key, formatter) {
  const before = formatter(log.before_values?.[key])
  const after = formatter(log.after_values?.[key])
  return before !== after ? `${before} → ${after}` : ''
}
/** Định dạng chuỗi ngày giờ theo chuẩn tiếng Việt. */
function formatDate(value) { return value ? new Date(value).toLocaleString('vi-VN') : '—' }

onMounted(() => loadLogs())
</script>

<template>
  <section class="page-heading audit-heading">
    <div><span class="eyebrow">QUẢN TRỊ HỆ THỐNG</span><h1>Lịch sử quản trị</h1><p>Truy vết người thực hiện, đối tượng và nội dung của mỗi thay đổi quyền truy cập và vận hành.</p></div>
    <BaseButton variant="secondary" :disabled="exporting" @click="exportCsv">{{ exporting ? 'Đang xuất...' : 'Xuất CSV' }}</BaseButton>
  </section>
  <form class="audit-filters" @submit.prevent="loadLogs(1)">
    <input v-model.trim="filters.q" placeholder="Tìm quản trị viên hoặc tài khoản" aria-label="Tìm lịch sử" />
    <select v-model="filters.action" aria-label="Loại thay đổi"><option value="">Tất cả thay đổi</option><option v-for="action in actions" :key="action" :value="action">{{ actionLabel(action) }}</option></select>
    <label><span>Từ ngày</span><input v-model="filters.from" type="date" /></label>
    <label><span>Đến ngày</span><input v-model="filters.to" type="date" /></label>
    <BaseButton type="submit">Áp dụng</BaseButton>
  </form>
  <AppState v-if="loading" type="loading" title="Đang tải lịch sử" message="Đang lấy dữ liệu kiểm toán quản trị." />
  <AppState v-else-if="error" type="error" title="Không thể tải lịch sử" :message="error" action-label="Thử lại" @action="loadLogs(filters.page)" />
  <div v-else-if="logs.length" class="audit-list">
    <article v-for="log in logs" :key="log.id" class="audit-row">
      <div class="audit-row__primary"><strong>{{ actionLabel(log.action) }}</strong><span>{{ log.target_user?.name || 'Tài khoản đã xóa' }}</span><small>{{ log.target_user?.email }}</small></div>
      <div class="audit-row__change"><span v-if="transition(log, 'role', roleLabel)">{{ transition(log, 'role', roleLabel) }}</span><span v-if="transition(log, 'account_status', statusLabel)">{{ transition(log, 'account_status', statusLabel) }}</span></div>
      <div class="audit-row__actor"><span>{{ log.administrator?.name || 'Quản trị viên đã xóa' }}</span><small>{{ formatDate(log.created_at) }}</small></div>
    </article>
    <footer class="pagination-bar"><span>{{ pagination.total }} bản ghi · Trang {{ pagination.current_page }}/{{ pagination.last_page }}</span><div><BaseButton variant="secondary" :disabled="pagination.current_page <= 1" @click="loadLogs(pagination.current_page - 1)">Trang trước</BaseButton><BaseButton variant="secondary" :disabled="pagination.current_page >= pagination.last_page" @click="loadLogs(pagination.current_page + 1)">Trang sau</BaseButton></div></footer>
  </div>
  <AppState v-else title="Chưa có lịch sử phù hợp" message="Không có thay đổi tài khoản nào khớp với bộ lọc hiện tại." />
</template>

<style scoped>
.audit-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.audit-filters { display: grid; grid-template-columns: minmax(230px, 1fr) 220px 150px 150px auto; gap: 10px; align-items: end; margin-bottom: 20px; }
.audit-filters > input, .audit-filters select, .audit-filters label input { width: 100%; min-height: 42px; border: 1px solid var(--color-border); border-radius: 4px; padding: 8px 10px; background: var(--color-surface); }
.audit-filters label span { display: block; margin-bottom: 4px; color: var(--color-text-2); font-size: .75rem; }
.audit-list { border: 1px solid var(--color-border); background: var(--color-surface); }
.audit-row { display: grid; grid-template-columns: 1.2fr 1fr 1fr; gap: 20px; align-items: center; padding: 16px; border-bottom: 1px solid var(--color-border); }
.audit-row__primary, .audit-row__actor { display: flex; flex-direction: column; }
.audit-row__primary span, .audit-row small, .audit-row__actor span { color: var(--color-text-2); }
.audit-row__change { display: flex; flex-direction: column; gap: 4px; font-size: .88rem; }
.audit-row__actor { text-align: right; }
.pagination-bar { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 14px 16px; color: var(--color-text-2); }
.pagination-bar div { display: flex; gap: 8px; }
@media (max-width: 900px) { .audit-filters { grid-template-columns: 1fr 1fr; } .audit-row { grid-template-columns: 1fr 1fr; } .audit-row__actor { grid-column: 1 / -1; text-align: left; } }
@media (max-width: 620px) { .audit-filters, .audit-row { grid-template-columns: 1fr; } .pagination-bar { flex-direction: column; align-items: flex-start; } }
</style>
