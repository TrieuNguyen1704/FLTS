<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppModal from '../components/AppModal.vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import { adminService } from '../services/adminService'
import { authStore } from '../stores/auth'
import { toast } from '../stores/toast'
import { refreshAdminAlerts } from '../stores/adminAlerts'

const users = ref([])
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const loading = ref(true)
const error = ref('')
// ?status=pending comes from the dashboard link to lecturers waiting for approval.
const filters = reactive({ q: '', role: '', status: String(useRoute().query.status || ''), page: 1, per_page: 20 })
const detailOpen = ref(false)
const detailLoading = ref(false)
const detail = ref(null)
const saving = ref(false)
const actionBusy = ref('')
const rejectOpen = ref(false)
const rejectReason = ref('')
const form = reactive({ role: '', account_status: '' })

/** Tải danh sách tài khoản người dùng theo bộ lọc và trang hiện tại. */
async function loadUsers(page = 1) {
  filters.page = page
  loading.value = true
  error.value = ''
  try {
    const response = await adminService.listUsers(filters)
    users.value = response.users
    pagination.value = response.pagination
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải danh sách tài khoản.'
  } finally {
    loading.value = false
  }
}

/** Mở modal chi tiết và tải thông tin đầy đủ của một tài khoản. */
async function openUser(user) {
  detailOpen.value = true
  detailLoading.value = true
  detail.value = null
  rejectOpen.value = false
  rejectReason.value = ''
  try {
    detail.value = await adminService.getUser(user.id)
    form.role = detail.value.user.role
    form.account_status = detail.value.user.account_status
  } catch (requestError) {
    detailOpen.value = false
    toast.show(requestError.message || 'Không thể tải chi tiết tài khoản.', 'error')
  } finally {
    detailLoading.value = false
  }
}

/** Lưu thay đổi vai trò và trạng thái của tài khoản đang xem. */
async function saveUser() {
  if (!detail.value?.user) return
  if (detail.value.user.id === authStore.user.value?.id) {
    toast.show('Không thể tự thay đổi quyền của tài khoản đang đăng nhập.', 'error')
    return
  }
  saving.value = true
  try {
    await adminService.updateUser(detail.value.user.id, { role: form.role, account_status: form.account_status })
    toast.show('Đã cập nhật quyền truy cập tài khoản.')
    await Promise.all([loadUsers(filters.page), openUser(detail.value.user), refreshAdminAlerts()])
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể cập nhật tài khoản.', 'error')
  } finally {
    saving.value = false
  }
}

/** Thu hồi toàn bộ phiên đăng nhập hiện tại của tài khoản đang xem. */
async function revokeSession() {
  if (!detail.value?.user) return
  actionBusy.value = 'revoke'
  try {
    const res = await adminService.revokeUserSession(detail.value.user.id)
    toast.show(res.message || 'Đã thu hồi phiên đăng nhập của tài khoản.')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể thu hồi phiên đăng nhập.', 'error')
  } finally {
    actionBusy.value = ''
  }
}

/** Gửi lại email xác minh cho tài khoản đang xem. */
async function resendVerification() {
  if (!detail.value?.user) return
  actionBusy.value = 'verify'
  try {
    const res = await adminService.resendUserVerification(detail.value.user.id)
    toast.show(res.message || 'Đã gửi lại email xác minh.')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể gửi lại email xác minh.', 'error')
  } finally {
    actionBusy.value = ''
  }
}

/** Từ chối yêu cầu đăng ký giảng viên kèm lý do đã nhập. */
async function submitReject() {
  if (!detail.value?.user) return
  const reason = rejectReason.value.trim()
  if (reason.length < 5) {
    toast.show('Vui lòng nhập lý do từ chối tối thiểu 5 ký tự.', 'error')
    return
  }
  actionBusy.value = 'reject'
  try {
    const res = await adminService.rejectLecturer(detail.value.user.id, reason)
    toast.show(res.message || 'Đã từ chối tài khoản giảng viên.')
    rejectOpen.value = false
    rejectReason.value = ''
    await Promise.all([loadUsers(filters.page), openUser(detail.value.user), refreshAdminAlerts()])
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể từ chối tài khoản.', 'error')
  } finally {
    actionBusy.value = ''
  }
}

/** Chuyển đổi mã vai trò người dùng sang nhãn tiếng Việt. */
function roleLabel(role) { return { admin: 'Quản trị viên', lecturer: 'Giảng viên', student: 'Sinh viên' }[role] || role }
/** Chuyển đổi mã trạng thái tài khoản sang nhãn tiếng Việt. */
function statusLabel(status) { return { active: 'Hoạt động', suspended: 'Tạm khóa', pending: 'Chờ duyệt' }[status] || status }
/** Định dạng chuỗi ngày giờ theo chuẩn tiếng Việt. */
function formatDate(value) { return value ? new Date(value).toLocaleString('vi-VN') : 'Chưa có' }

onMounted(() => loadUsers())
</script>

<template>
  <section class="page-heading">
    <div><span class="eyebrow">QUẢN TRỊ HỆ THỐNG</span><h1>Tài khoản và phân quyền</h1><p>Tìm kiếm, kiểm tra ảnh hưởng và quản lý quyền truy cập của từng tài khoản.</p></div>
  </section>

  <form class="account-filters" @submit.prevent="loadUsers(1)">
    <input v-model.trim="filters.q" placeholder="Tìm theo tên hoặc email" aria-label="Tìm tài khoản" />
    <select v-model="filters.role" aria-label="Lọc vai trò"><option value="">Tất cả vai trò</option><option value="admin">Quản trị viên</option><option value="lecturer">Giảng viên</option><option value="student">Sinh viên</option></select>
    <select v-model="filters.status" aria-label="Lọc trạng thái"><option value="">Tất cả trạng thái</option><option value="active">Hoạt động</option><option value="suspended">Tạm khóa</option><option value="pending">Chờ duyệt</option></select>
    <BaseButton type="submit">Áp dụng</BaseButton>
  </form>

  <AppState v-if="loading" type="loading" title="Đang tải tài khoản" message="Đang lấy dữ liệu tài khoản và phạm vi sử dụng." />
  <AppState v-else-if="error" type="error" title="Không thể tải tài khoản" :message="error" action-label="Thử lại" @action="loadUsers(filters.page)" />
  <div v-else-if="users.length" class="document-table-wrap">
    <table class="document-table account-table">
      <thead><tr><th>Tài khoản</th><th>Vai trò</th><th>Trạng thái</th><th>Phạm vi sử dụng</th><th>Ngày tạo</th><th /></tr></thead>
      <tbody>
        <tr v-for="user in users" :key="user.id">
          <td><strong>{{ user.name }}</strong><small>{{ user.email }}</small></td>
          <td>{{ roleLabel(user.role) }}</td>
          <td><span :class="['status-chip', `status-chip--${user.account_status}`]">{{ statusLabel(user.account_status) }}</span></td>
          <td class="impact-summary">
            <template v-if="user.role === 'lecturer'">{{ user.impact.owned_courses }} khóa học · {{ user.impact.created_learning_objects }} học liệu</template>
            <template v-else-if="user.role === 'student'">{{ user.impact.enrolled_courses }} khóa học · {{ user.impact.learning_events }} hoạt động</template>
            <template v-else>Quản trị hệ thống</template>
          </td>
          <td>{{ formatDate(user.created_at) }}</td>
          <td><BaseButton variant="secondary" @click="openUser(user)">Xem chi tiết</BaseButton></td>
        </tr>
      </tbody>
    </table>
    <footer class="pagination-bar">
      <span>{{ pagination.total }} tài khoản · Trang {{ pagination.current_page }}/{{ pagination.last_page }}</span>
      <div><BaseButton variant="secondary" :disabled="pagination.current_page <= 1" @click="loadUsers(pagination.current_page - 1)">Trang trước</BaseButton><BaseButton variant="secondary" :disabled="pagination.current_page >= pagination.last_page" @click="loadUsers(pagination.current_page + 1)">Trang sau</BaseButton></div>
    </footer>
  </div>
  <AppState v-else title="Không tìm thấy tài khoản" message="Hãy thay đổi từ khóa hoặc bộ lọc đang chọn." />

  <AppModal v-model="detailOpen" title="Chi tiết tài khoản" confirm-label="Lưu quyền truy cập" :loading="saving" @confirm="saveUser">
    <AppState v-if="detailLoading" type="loading" title="Đang tải chi tiết" message="Đang tổng hợp dữ liệu liên quan đến tài khoản." />
    <template v-else-if="detail">
      <div class="account-identity">
        <strong>{{ detail.user.name }}</strong>
        <span>{{ detail.user.email }}</span>
        <small>Hoạt động học gần nhất: {{ formatDate(detail.last_learning_activity_at) }} · {{ detail.user.email_verified_at ? 'Đã xác minh email' : 'Chưa xác minh email' }}</small>
      </div>
      <div class="impact-grid">
        <div><span>Khóa học sở hữu</span><strong>{{ detail.impact.owned_courses }}</strong></div><div><span>Khóa học tham gia</span><strong>{{ detail.impact.enrolled_courses }}</strong></div><div><span>Tài liệu tải lên</span><strong>{{ detail.impact.uploaded_documents }}</strong></div><div><span>Học liệu đã tạo</span><strong>{{ detail.impact.created_learning_objects }}</strong></div><div><span>Lần làm Quiz</span><strong>{{ detail.impact.quiz_attempts }}</strong></div><div><span>Hoạt động học</span><strong>{{ detail.impact.learning_events }}</strong></div>
      </div>
      <div v-if="detail.user.id !== authStore.user.value?.id" class="permission-form">
        <label class="field"><span class="field__label">Vai trò</span><select v-model="form.role"><option value="student">Sinh viên</option><option value="lecturer">Giảng viên</option><option value="admin">Quản trị viên</option></select></label>
        <label class="field"><span class="field__label">Trạng thái</span><select v-model="form.account_status"><option value="active">Hoạt động</option><option value="suspended">Tạm khóa</option><option v-if="detail.user.account_status === 'pending'" value="pending">Chờ duyệt</option></select></label>
        <p v-if="form.role !== detail.user.role || form.account_status !== detail.user.account_status" class="access-warning">Thay đổi quyền hoặc tạm khóa sẽ kết thúc phiên đăng nhập hiện tại của người dùng. Hành động này được ghi vào lịch sử quản trị.</p>
      </div>
      <p v-else class="access-warning">Không thể tự thay đổi vai trò hoặc trạng thái của tài khoản đang đăng nhập.</p>

      <div v-if="detail.user.id !== authStore.user.value?.id || !detail.user.email_verified_at" class="account-actions">
        <div class="account-actions__row">
          <BaseButton
            v-if="detail.user.id !== authStore.user.value?.id"
            variant="secondary"
            :loading="actionBusy === 'revoke'"
            :disabled="Boolean(actionBusy)"
            @click="revokeSession"
          >
            Thu hồi phiên đăng nhập
          </BaseButton>
          <BaseButton
            v-if="!detail.user.email_verified_at"
            variant="secondary"
            :loading="actionBusy === 'verify'"
            :disabled="Boolean(actionBusy)"
            @click="resendVerification"
          >
            Gửi lại email xác minh
          </BaseButton>
          <BaseButton
            v-if="detail.user.account_status === 'pending' && detail.user.id !== authStore.user.value?.id"
            variant="danger"
            :disabled="Boolean(actionBusy)"
            @click="rejectOpen = !rejectOpen"
          >
            Từ chối giảng viên
          </BaseButton>
        </div>

        <form v-if="rejectOpen && detail.user.account_status === 'pending'" class="reject-box" @submit.prevent="submitReject">
          <label class="field">
            <span class="field__label">Lý do từ chối (gửi qua email cho giảng viên)</span>
            <textarea
              v-model="rejectReason"
              rows="3"
              maxlength="500"
              placeholder="Ví dụ: Email không thuộc giảng viên chính thức hoặc thiếu thông tin xác minh."
              required
            />
          </label>
          <div class="reject-box__actions">
            <BaseButton variant="secondary" type="button" @click="rejectOpen = false">Hủy</BaseButton>
            <BaseButton variant="danger" type="submit" :loading="actionBusy === 'reject'">Xác nhận từ chối</BaseButton>
          </div>
        </form>
      </div>
    </template>
  </AppModal>
</template>

<style scoped>
.account-filters { display: grid; grid-template-columns: minmax(260px, 1fr) 190px 190px auto; gap: 10px; margin-bottom: 20px; }
.account-filters input, .account-filters select { min-height: 42px; border: 1px solid var(--color-border); border-radius: 4px; padding: 8px 12px; background: var(--color-surface); }
.account-table small { display: block; color: var(--color-text-2); }
.impact-summary { color: var(--color-text-2); white-space: nowrap; }
.pagination-bar { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 14px 16px; border-top: 1px solid var(--color-border); background: var(--color-surface); color: var(--color-text-2); }
.pagination-bar div { display: flex; gap: 8px; }
.account-identity { display: flex; flex-direction: column; padding-bottom: 16px; border-bottom: 1px solid var(--color-border); }
.account-identity span, .account-identity small { color: var(--color-text-2); }
.impact-grid { display: grid; grid-template-columns: repeat(3, 1fr); margin: 18px 0; border: 1px solid var(--color-border); }
.impact-grid div { padding: 12px; border-right: 1px solid var(--color-border); border-bottom: 1px solid var(--color-border); }
.impact-grid span, .impact-grid strong { display: block; }
.impact-grid span { color: var(--color-text-2); font-size: .8rem; }
.permission-form { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.access-warning { grid-column: 1 / -1; margin: 0; padding: 10px 12px; border-left: 3px solid var(--color-warning); background: var(--color-warning-bg); color: var(--color-warning); font-size: .86rem; }
.account-actions { margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--color-border); display: flex; flex-direction: column; gap: 12px; }
.account-actions__row { display: flex; flex-wrap: wrap; gap: 8px; }
.reject-box { display: flex; flex-direction: column; gap: 10px; padding: 12px; border: 1px solid var(--color-danger-border); background: var(--color-danger-bg); border-radius: 6px; }
.reject-box textarea { width: 100%; border: 1px solid var(--color-border); border-radius: 4px; padding: 8px 10px; background: var(--color-surface); font-family: inherit; }
.reject-box__actions { display: flex; justify-content: flex-end; gap: 8px; }
@media (max-width: 900px) { .account-filters { grid-template-columns: 1fr 1fr; } .document-table-wrap { overflow-x: auto; } .account-table { min-width: 900px; } }
@media (max-width: 620px) { .account-filters { grid-template-columns: 1fr; } .pagination-bar { align-items: flex-start; flex-direction: column; } .impact-grid { grid-template-columns: 1fr 1fr; } .permission-form { grid-template-columns: 1fr; } }

/* Phones: each account becomes a compact card instead of a sideways-scrolling table. */
@media (max-width: 640px) {
  .account-table { min-width: 0; }
  .account-table thead { display: none; }
  .account-table, .account-table tbody { display: block; }
  .account-table tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 8px 12px; padding: 14px 16px; border-top: 1px solid var(--color-border-subtle); }
  .account-table tr:first-child { border-top: 0; }
  .account-table td { display: block; border: 0; padding: 0; }
  .account-table tr:hover td { background: transparent; }
  .account-table td:nth-child(1), .account-table td:nth-child(4) { grid-column: 1 / -1; }
  .account-table td:nth-child(2), .account-table td:nth-child(5) { color: var(--color-text-2); font-size: .8125rem; }
  .account-table td strong, .account-table td small { max-width: none; }
}
</style>
