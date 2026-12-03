<script setup>
import { computed, onMounted, ref } from 'vue'
import AppState from '../components/AppState.vue'
import { adminService } from '../services/adminService'

const dashboard = ref(null)
const loading = ref(true)
const error = ref('')

const summaryItems = computed(() => {
  const summary = dashboard.value?.summary || {}
  return [
    ['Người dùng', summary.total_users || 0, `${summary.active_users || 0} đang hoạt động`],
    ['Khóa học', summary.courses || 0, `${summary.enrollments || 0} lượt ghi danh`],
    ['Tài liệu', summary.documents || 0, `${dashboard.value?.content?.documents_by_status?.processed || 0} đã xử lý`],
    ['Học liệu', summary.learning_objects || 0, `${dashboard.value?.content?.learning_objects_by_status?.published || 0} đã xuất bản`],
  ]
})

async function loadDashboard() {
  loading.value = true
  error.value = ''
  try {
    dashboard.value = await adminService.dashboard()
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải dữ liệu quản trị.'
  } finally {
    loading.value = false
  }
}

function roleLabel(role) {
  return { admin: 'Quản trị viên', lecturer: 'Giảng viên', student: 'Sinh viên' }[role] || role
}

function actionLabel(action) {
  return {
    account_role_changed: 'Đổi vai trò',
    account_status_changed: 'Đổi trạng thái',
    account_role_and_status_changed: 'Đổi vai trò và trạng thái',
  }[action] || action
}

function formatDate(value) {
  return value ? new Date(value).toLocaleString('vi-VN') : '—'
}

onMounted(loadDashboard)
</script>

<template>
  <section class="page-heading admin-heading">
    <div>
      <span class="eyebrow">QUẢN TRỊ HỆ THỐNG</span>
      <h1>Trung tâm điều hành</h1>
      <p>Theo dõi tài khoản, nội dung và hoạt động vận hành từ dữ liệu hiện tại của FLTS.</p>
    </div>
    <button class="text-button" type="button" @click="loadDashboard">Làm mới dữ liệu</button>
  </section>

  <AppState v-if="loading" type="loading" title="Đang tải tổng quan" message="Hệ thống đang tổng hợp dữ liệu quản trị." />
  <AppState v-else-if="error" type="error" title="Không thể tải tổng quan" :message="error" action-label="Thử lại" @action="loadDashboard" />

  <template v-else-if="dashboard">
    <section class="admin-metrics" aria-label="Chỉ số tổng quan">
      <article v-for="item in summaryItems" :key="item[0]" class="admin-metric">
        <span>{{ item[0] }}</span>
        <strong>{{ item[1] }}</strong>
        <small>{{ item[2] }}</small>
      </article>
    </section>

    <div class="admin-grid">
      <section class="admin-panel">
        <header class="admin-panel__header">
          <div><h2>Tài khoản theo vai trò</h2><p>Cơ cấu người dùng đang có trên hệ thống.</p></div>
          <RouterLink :to="{ name: 'admin-users' }">Quản lý tài khoản</RouterLink>
        </header>
        <dl class="admin-breakdown">
          <div v-for="(count, role) in dashboard.users_by_role" :key="role">
            <dt>{{ roleLabel(role) }}</dt><dd>{{ count }}</dd>
          </div>
          <div><dt><RouterLink :to="{ name: 'admin-users', query: { status: 'pending' } }">Giảng viên chờ duyệt</RouterLink></dt><dd>{{ dashboard.summary.pending_users }}</dd></div>
          <div><dt>Tài khoản tạm khóa</dt><dd>{{ dashboard.summary.suspended_users }}</dd></div>
          <div><dt>Tài khoản mới trong 30 ngày</dt><dd>{{ dashboard.summary.new_users_last_30_days }}</dd></div>
        </dl>
      </section>

      <section class="admin-panel">
        <header class="admin-panel__header"><div><h2>Vận hành nền</h2><p>Các hàng đợi và tiến trình cần chú ý.</p></div></header>
        <dl class="admin-breakdown">
          <div><dt>Tác vụ đang chờ</dt><dd>{{ dashboard.operations.queued_jobs }}</dd></div>
          <div><dt>Tác vụ thất bại</dt><dd :class="{ 'admin-danger': dashboard.operations.failed_jobs }">{{ dashboard.operations.failed_jobs }}</dd></div>
          <div><dt>Tài liệu đang xử lý</dt><dd>{{ dashboard.operations.documents_processing }}</dd></div>
          <div><dt>Tài liệu xử lý lỗi</dt><dd :class="{ 'admin-danger': dashboard.operations.documents_failed }">{{ dashboard.operations.documents_failed }}</dd></div>
          <div><dt>Học liệu đang tạo</dt><dd>{{ dashboard.operations.active_generation_runs }}</dd></div>
          <div><dt>Học liệu tạo lỗi</dt><dd :class="{ 'admin-danger': dashboard.operations.failed_generation_runs }">{{ dashboard.operations.failed_generation_runs }}</dd></div>
        </dl>
      </section>
    </div>

    <section class="admin-panel admin-panel--table">
      <header class="admin-panel__header">
        <div><h2>Thay đổi quản trị gần đây</h2><p>Nhật ký thay đổi vai trò và trạng thái tài khoản.</p></div>
        <RouterLink :to="{ name: 'admin-audit-logs' }">Xem toàn bộ lịch sử</RouterLink>
      </header>
      <div v-if="dashboard.recent_admin_activity.length" class="admin-activity-list">
        <div v-for="item in dashboard.recent_admin_activity" :key="item.id" class="admin-activity">
          <div><strong>{{ actionLabel(item.action) }}</strong><span>{{ item.target_user?.name || 'Tài khoản đã xóa' }}</span></div>
          <div class="admin-activity__meta"><span>{{ item.administrator?.name || 'Quản trị viên đã xóa' }}</span><time>{{ formatDate(item.created_at) }}</time></div>
        </div>
      </div>
      <p v-else class="admin-empty">Chưa có thay đổi tài khoản nào được ghi nhận.</p>
    </section>
  </template>
</template>

<style scoped>
.admin-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 24px; }
.admin-metrics { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--color-border); background: var(--color-surface); margin-bottom: 24px; }
.admin-metric { padding: 20px 22px; border-right: 1px solid var(--color-border); }
.admin-metric:last-child { border-right: 0; }
.admin-metric span, .admin-metric small { display: block; color: var(--color-text-2); }
.admin-metric strong { display: block; margin: 4px 0; font-size: 1.8rem; }
.admin-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
.admin-panel { border: 1px solid var(--color-border); background: var(--color-surface); padding: 22px; }
.admin-panel--table { margin-bottom: 24px; }
.admin-panel__header { display: flex; justify-content: space-between; gap: 18px; align-items: flex-start; margin-bottom: 16px; }
.admin-panel__header h2 { margin: 0; }
.admin-panel__header p { margin: 4px 0 0; color: var(--color-text-2); }
.admin-panel__header a { white-space: nowrap; font-weight: 600; }
.admin-breakdown { margin: 0; }
.admin-breakdown div { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-top: 1px solid var(--color-border-subtle); }
.admin-breakdown dt { color: var(--color-text-2); }
.admin-breakdown dd { margin: 0; font-weight: 700; }
.admin-danger { color: var(--color-danger); }
.admin-activity { display: flex; justify-content: space-between; gap: 20px; padding: 13px 0; border-top: 1px solid var(--color-border-subtle); }
.admin-activity div, .admin-activity__meta { display: flex; gap: 10px; }
.admin-activity span, .admin-activity time { color: var(--color-text-2); }
.admin-activity__meta { font-size: .85rem; }
.admin-empty { margin: 0; color: var(--color-text-2); }
@media (max-width: 900px) { .admin-metrics { grid-template-columns: 1fr 1fr; } .admin-metric:nth-child(2) { border-right: 0; } .admin-grid { grid-template-columns: 1fr; } }
@media (max-width: 620px) { .admin-heading, .admin-panel__header, .admin-activity { flex-direction: column; } .admin-metrics { grid-template-columns: 1fr; } .admin-metric { border-right: 0; border-bottom: 1px solid var(--color-border); } .admin-activity__meta { flex-direction: column; gap: 2px; } }
</style>
