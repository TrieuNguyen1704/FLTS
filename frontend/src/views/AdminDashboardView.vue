<script setup>
import { computed, onMounted, ref } from 'vue'
import AdminCharts from '../components/AdminCharts.vue'
import AppState from '../components/AppState.vue'
import { adminService } from '../services/adminService'

const dashboard = ref(null)
const loading = ref(true)
const error = ref('')
const selectedDays = ref(14)

const dayOptions = [
  { value: 7, label: '7 ngày' },
  { value: 14, label: '14 ngày' },
  { value: 30, label: '30 ngày' },
]

const summaryItems = computed(() => {
  const summary = dashboard.value?.summary || {}
  return [
    ['Người dùng', summary.total_users || 0, `${summary.active_users || 0} đang hoạt động`],
    ['Khóa học', summary.courses || 0, `${summary.enrollments || 0} lượt ghi danh`],
    ['Tài liệu', summary.documents || 0, `${dashboard.value?.content?.documents_by_status?.processed || 0} đã xử lý`],
    ['Học liệu', summary.learning_objects || 0, `${dashboard.value?.content?.learning_objects_by_status?.published || 0} đã xuất bản`],
  ]
})

const healthItems = computed(() => {
  const health = dashboard.value?.system_health
  if (!health) return []
  return [
    {
      label: 'Cơ sở dữ liệu',
      ok: Boolean(health.database?.ok),
      detail: health.database?.ok ? `Kết nối tốt (${health.database?.driver || 'mysql'})` : 'Mất kết nối',
    },
    {
      label: 'Dịch vụ AI (FastAPI)',
      ok: Boolean(health.ai_service?.ok),
      detail: health.ai_service?.ok
        ? `Sẵn sàng · ${health.ai_service?.generation_model || 'Gemini'}`
        : 'Không phản hồi',
    },
    {
      label: 'Vector Store (Chroma)',
      ok: Boolean(health.vector_store?.ok),
      detail: `${health.vector_store?.total_vectors ?? 0} vectors đã lập chỉ mục`,
    },
    {
      label: 'Hàng đợi nền',
      ok: Boolean(health.queue?.ok),
      detail: `${health.queue?.queued_jobs ?? 0} đang chờ · ${health.queue?.failed_jobs ?? 0} lỗi`,
    },
  ]
})

async function loadDashboard(days = selectedDays.value) {
  selectedDays.value = days
  loading.value = true
  error.value = ''
  try {
    dashboard.value = await adminService.dashboard(days)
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
    account_session_revoked: 'Thu hồi phiên đăng nhập',
    account_verification_resent: 'Gửi lại email xác minh',
    lecturer_rejected: 'Từ chối giảng viên',
    document_run_retried: 'Thử lại xử lý tài liệu',
    failed_job_retried: 'Thử lại tác vụ hàng đợi',
    failed_job_deleted: 'Xóa tác vụ lỗi',
    system_settings_updated: 'Cập nhật cài đặt hệ thống',
  }[action] || action
}

function formatDate(value) {
  return value ? new Date(value).toLocaleString('vi-VN') : '—'
}

onMounted(() => loadDashboard())
</script>

<template>
  <section class="page-heading admin-heading">
    <div>
      <span class="eyebrow">QUẢN TRỊ HỆ THỐNG</span>
      <h1>Trung tâm điều hành</h1>
      <p>Theo dõi tài khoản, biểu đồ vận hành và sức khỏe hạ tầng từ dữ liệu hiện tại của FLTS.</p>
    </div>
    <div class="admin-heading__controls">
      <div class="range-switcher" role="group" aria-label="Khoảng thời gian biểu đồ">
        <button
          v-for="option in dayOptions"
          :key="option.value"
          type="button"
          class="range-switcher__btn"
          :class="{ 'is-active': selectedDays === option.value }"
          @click="loadDashboard(option.value)"
        >
          {{ option.label }}
        </button>
      </div>
      <button class="text-button" type="button" @click="loadDashboard(selectedDays)">Làm mới dữ liệu</button>
    </div>
  </section>

  <AppState v-if="loading" type="loading" title="Đang tải tổng quan" message="Hệ thống đang tổng hợp dữ liệu quản trị." />
  <AppState v-else-if="error" type="error" title="Không thể tải tổng quan" :message="error" action-label="Thử lại" @action="loadDashboard(selectedDays)" />

  <template v-else-if="dashboard">
    <section
      v-if="dashboard.summary?.pending_users > 0 || dashboard.operations?.failed_jobs > 0"
      class="admin-alert-strip"
      role="status"
      aria-label="Cảnh báo cần xử lý"
    >
      <div class="admin-alert-strip__items">
        <RouterLink
          v-if="dashboard.summary?.pending_users > 0"
          :to="{ name: 'admin-users', query: { status: 'pending' } }"
          class="admin-alert-pill"
        >
          <strong>{{ dashboard.summary.pending_users }}</strong> giảng viên đang chờ duyệt →
        </RouterLink>
        <RouterLink
          v-if="dashboard.operations?.failed_jobs > 0"
          :to="{ name: 'admin-operations' }"
          class="admin-alert-pill admin-alert-pill--danger"
        >
          <strong>{{ dashboard.operations.failed_jobs }}</strong> tác vụ hàng đợi thất bại →
        </RouterLink>
      </div>
    </section>

    <section v-if="healthItems.length" class="health-bar" aria-label="Sức khỏe hệ thống">
      <article v-for="item in healthItems" :key="item.label" class="health-item">
        <span class="health-dot" :class="item.ok ? 'is-ok' : 'is-bad'" aria-hidden="true" />
        <div>
          <strong>{{ item.label }}</strong>
          <small>{{ item.detail }}</small>
        </div>
      </article>
      <RouterLink class="health-bar__link" :to="{ name: 'admin-operations' }">Vận hành &amp; Hàng đợi →</RouterLink>
    </section>

    <section class="admin-metrics" aria-label="Chỉ số tổng quan">
      <article v-for="item in summaryItems" :key="item[0]" class="admin-metric">
        <span>{{ item[0] }}</span>
        <strong>{{ item[1] }}</strong>
        <small>{{ item[2] }}</small>
      </article>
    </section>

    <AdminCharts :dashboard="dashboard" />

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
        <header class="admin-panel__header">
          <div><h2>Vận hành nền</h2><p>Các hàng đợi và tiến trình cần chú ý.</p></div>
          <RouterLink :to="{ name: 'admin-operations' }">Xử lý sự cố</RouterLink>
        </header>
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
        <div><h2>Thay đổi quản trị gần đây</h2><p>Nhật ký thay đổi vai trò, trạng thái và thao tác vận hành.</p></div>
        <RouterLink :to="{ name: 'admin-audit-logs' }">Xem toàn bộ lịch sử</RouterLink>
      </header>
      <div v-if="dashboard.recent_admin_activity.length" class="admin-activity-list">
        <div v-for="item in dashboard.recent_admin_activity" :key="item.id" class="admin-activity">
          <div><strong>{{ actionLabel(item.action) }}</strong><span>{{ item.target_user?.name || 'Hệ thống / Đã xóa' }}</span></div>
          <div class="admin-activity__meta"><span>{{ item.administrator?.name || 'Quản trị viên đã xóa' }}</span><time>{{ formatDate(item.created_at) }}</time></div>
        </div>
      </div>
      <p v-else class="admin-empty">Chưa có thay đổi quản trị nào được ghi nhận.</p>
    </section>
  </template>
</template>

<style scoped>
.admin-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 24px; flex-wrap: wrap; }
.admin-heading__controls { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
.range-switcher { display: inline-flex; border: 1px solid var(--color-border); background: var(--color-surface); border-radius: 6px; overflow: hidden; }
.range-switcher__btn { border: 0; background: transparent; padding: 7px 12px; font-size: .85rem; cursor: pointer; color: var(--color-text-2); }
.range-switcher__btn.is-active { background: var(--color-primary, #1d4ed8); color: #fff; font-weight: 600; }

.admin-alert-strip {
  margin-bottom: 16px;
  padding: 12px 16px;
  border: 1px solid var(--color-warning-border);
  background: var(--color-warning-bg);
  color: var(--color-warning);
}
.admin-alert-strip__items { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
.admin-alert-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 999px;
  background: var(--color-surface);
  border: 1px solid var(--color-warning-border);
  color: var(--color-warning);
  font-size: .85rem;
  text-decoration: none;
}
.admin-alert-pill--danger {
  border-color: var(--color-danger-border);
  color: var(--color-danger);
}

.health-bar {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
  gap: 12px;
  align-items: center;
  padding: 14px 18px;
  margin-bottom: 20px;
  border: 1px solid var(--color-border);
  background: var(--color-surface);
}
.health-item { display: flex; align-items: center; gap: 10px; min-width: 0; }
.health-item strong { display: block; font-size: .88rem; }
.health-item small { display: block; color: var(--color-text-2); font-size: .78rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.health-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.health-dot.is-ok { background: #16a34a; box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.18); }
.health-dot.is-bad { background: #dc2626; box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.18); }
.health-bar__link { font-size: .85rem; font-weight: 600; white-space: nowrap; }

.admin-metrics { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--color-border); background: var(--color-surface); margin-bottom: 24px; }
.admin-metric { padding: 18px 20px; border-right: 1px solid var(--color-border); }
.admin-metric:last-child { border-right: 0; }
.admin-metric span, .admin-metric small { display: block; color: var(--color-text-2); }
.admin-metric strong { display: block; font-size: 1.7rem; margin: 6px 0 4px; }

.admin-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; margin-bottom: 24px; }
.admin-panel { border: 1px solid var(--color-border); background: var(--color-surface); padding: 18px 20px; }
.admin-panel__header { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 14px; }
.admin-panel__header h2 { margin: 0; font-size: 1rem; }
.admin-panel__header p { margin: 4px 0 0; color: var(--color-text-2); font-size: .85rem; }
.admin-breakdown { margin: 0; }
.admin-breakdown > div { display: flex; justify-content: space-between; padding: 9px 0; border-bottom: 1px solid var(--color-border); }
.admin-breakdown > div:last-child { border-bottom: 0; }
.admin-breakdown dd { margin: 0; font-weight: 600; }
.admin-danger { color: #dc2626; }

.admin-activity-list { display: flex; flex-direction: column; }
.admin-activity { display: flex; justify-content: space-between; gap: 16px; padding: 11px 0; border-bottom: 1px solid var(--color-border); }
.admin-activity:last-child { border-bottom: 0; }
.admin-activity strong { display: block; }
.admin-activity span, .admin-activity time { color: var(--color-text-2); font-size: .85rem; }
.admin-activity__meta { text-align: right; }
.admin-empty { color: var(--color-text-2); margin: 0; }

@media (max-width: 960px) {
  .health-bar { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .admin-metrics { grid-template-columns: repeat(2, 1fr); }
  .admin-grid { grid-template-columns: 1fr; }
}
@media (max-width: 600px) {
  .health-bar, .admin-metrics { grid-template-columns: 1fr; }
  .admin-metric { border-right: 0; border-bottom: 1px solid var(--color-border); }
}
</style>
