<script setup>
import { onMounted, ref } from 'vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import { adminService } from '../services/adminService'
import { toast } from '../stores/toast'

const data = ref(null)
const loading = ref(true)
const error = ref('')
const statusFilter = ref('all')
const activeTab = ref('documents')
const busyKey = ref('')

const statusOptions = [
  { value: 'all', label: 'Tất cả' },
  { value: 'failed', label: 'Chỉ lỗi' },
  { value: 'active', label: 'Đang chạy' },
  { value: 'completed', label: 'Hoàn tất' },
]

async function loadOperations() {
  loading.value = true
  error.value = ''
  try {
    data.value = await adminService.operations({ status: statusFilter.value, limit: 25 })
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải dữ liệu vận hành.'
  } finally {
    loading.value = false
  }
}

async function retryDoc(run) {
  busyKey.value = `doc-${run.document_id}`
  try {
    const res = await adminService.retryDocumentRun(run.document_id)
    toast.show(res.message || 'Đã đưa tài liệu vào hàng đợi xử lý lại.')
    await loadOperations()
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể thử lại tài liệu.', 'error')
  } finally {
    busyKey.value = ''
  }
}

async function retryJob(job) {
  busyKey.value = `retry-${job.uuid}`
  try {
    const res = await adminService.retryFailedJob(job.uuid)
    toast.show(res.message || 'Đã đưa tác vụ vào hàng đợi chạy lại.')
    await loadOperations()
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể thử lại tác vụ.', 'error')
  } finally {
    busyKey.value = ''
  }
}

async function deleteJob(job) {
  busyKey.value = `del-${job.uuid}`
  try {
    const res = await adminService.deleteFailedJob(job.uuid)
    toast.show(res.message || 'Đã xóa tác vụ lỗi.')
    await loadOperations()
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể xóa tác vụ lỗi.', 'error')
  } finally {
    busyKey.value = ''
  }
}

function statusLabel(status) {
  return {
    queued: 'Đang chờ',
    processing: 'Đang xử lý',
    generating: 'Đang sinh',
    processed: 'Hoàn tất',
    completed: 'Hoàn tất',
    failed: 'Thất bại',
  }[status] || status
}

function formatDate(value) {
  return value ? new Date(value).toLocaleString('vi-VN') : '—'
}

onMounted(loadOperations)
</script>

<template>
  <section class="page-heading ops-heading">
    <div>
      <span class="eyebrow">QUẢN TRỊ HỆ THỐNG</span>
      <h1>Vận hành &amp; Hàng đợi</h1>
      <p>Theo dõi tiến trình xử lý tài liệu, sinh học liệu AI và xử lý tác vụ lỗi.</p>
    </div>
    <div class="ops-controls">
      <select v-model="statusFilter" aria-label="Lọc theo trạng thái" @change="loadOperations">
        <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
      </select>
      <BaseButton variant="secondary" @click="loadOperations">Làm mới</BaseButton>
    </div>
  </section>

  <AppState v-if="loading" type="loading" title="Đang tải dữ liệu vận hành" message="Đang kiểm tra hàng đợi và lịch sử chạy nền." />
  <AppState v-else-if="error" type="error" title="Không thể tải dữ liệu" :message="error" action-label="Thử lại" @action="loadOperations" />

  <template v-else-if="data">
    <section class="ops-summary" aria-label="Tóm tắt hàng đợi">
      <article class="ops-card"><span>Hàng đợi chờ</span><strong>{{ data.summary.queued_jobs }}</strong></article>
      <article class="ops-card"><span>Job thất bại</span><strong :class="{ 'is-danger': data.summary.failed_jobs }">{{ data.summary.failed_jobs }}</strong></article>
      <article class="ops-card"><span>Tài liệu đang chạy</span><strong>{{ data.summary.active_document_runs }}</strong></article>
      <article class="ops-card"><span>Tài liệu lỗi</span><strong :class="{ 'is-danger': data.summary.failed_document_runs }">{{ data.summary.failed_document_runs }}</strong></article>
      <article class="ops-card"><span>Sinh AI đang chạy</span><strong>{{ data.summary.active_generation_runs }}</strong></article>
      <article class="ops-card"><span>Sinh AI lỗi</span><strong :class="{ 'is-danger': data.summary.failed_generation_runs }">{{ data.summary.failed_generation_runs }}</strong></article>
    </section>

    <div class="ops-tabs" role="tablist">
      <button type="button" role="tab" :aria-selected="activeTab === 'documents'" :class="{ 'is-active': activeTab === 'documents' }" @click="activeTab = 'documents'">
        Xử lý tài liệu ({{ data.document_runs.length }})
      </button>
      <button type="button" role="tab" :aria-selected="activeTab === 'generation'" :class="{ 'is-active': activeTab === 'generation' }" @click="activeTab = 'generation'">
        Sinh học liệu AI ({{ data.generation_runs.length }})
      </button>
      <button type="button" role="tab" :aria-selected="activeTab === 'failed_jobs'" :class="{ 'is-active': activeTab === 'failed_jobs' }" @click="activeTab = 'failed_jobs'">
        Hàng đợi lỗi ({{ data.failed_jobs.length }})
      </button>
    </div>

    <section v-if="activeTab === 'documents'" class="ops-panel">
      <div v-if="data.document_runs.length" class="ops-list">
        <article v-for="run in data.document_runs" :key="run.id" class="ops-row">
          <div class="ops-row__main">
            <strong>{{ run.document_name }}</strong>
            <small>{{ run.course_code ? `${run.course_code} · ` : '' }}{{ run.course_name || '—' }} · Lần #{{ run.attempt_number }}</small>
            <p v-if="run.error_message" class="ops-error-msg">{{ run.error_message }}</p>
          </div>
          <div class="ops-row__meta">
            <span class="status-pill" :class="`status-${run.status}`">{{ statusLabel(run.status) }}</span>
            <small>{{ formatDate(run.created_at) }}</small>
          </div>
          <div class="ops-row__actions">
            <BaseButton
              v-if="run.can_retry"
              size="sm"
              :disabled="busyKey === `doc-${run.document_id}`"
              @click="retryDoc(run)"
            >
              {{ busyKey === `doc-${run.document_id}` ? 'Đang gửi...' : 'Thử lại' }}
            </BaseButton>
          </div>
        </article>
      </div>
      <AppState v-else title="Không có lượt xử lý phù hợp" message="Chưa có dữ liệu xử lý tài liệu nào khớp bộ lọc." />
    </section>

    <section v-else-if="activeTab === 'generation'" class="ops-panel">
      <div v-if="data.generation_runs.length" class="ops-list">
        <article v-for="run in data.generation_runs" :key="run.id" class="ops-row">
          <div class="ops-row__main">
            <strong>{{ run.title }}</strong>
            <small>{{ run.type || 'learning_object' }} · {{ run.course_code || run.course_name || '—' }} · Lần #{{ run.attempt_number }}</small>
            <p v-if="run.error_message" class="ops-error-msg">{{ run.error_code ? `[${run.error_code}] ` : '' }}{{ run.error_message }}</p>
          </div>
          <div class="ops-row__meta">
            <span class="status-pill" :class="`status-${run.status}`">{{ statusLabel(run.status) }}</span>
            <small>{{ formatDate(run.created_at) }}</small>
          </div>
        </article>
      </div>
      <AppState v-else title="Không có lượt sinh học liệu phù hợp" message="Chưa có dữ liệu sinh học liệu AI nào khớp bộ lọc." />
    </section>

    <section v-else class="ops-panel">
      <div v-if="data.failed_jobs.length" class="ops-list">
        <article v-for="job in data.failed_jobs" :key="job.uuid" class="ops-row">
          <div class="ops-row__main">
            <strong>{{ job.job_name }}</strong>
            <small>Queue: {{ job.queue }} · UUID: {{ job.uuid }}</small>
            <p class="ops-error-msg">{{ job.exception_summary }}</p>
          </div>
          <div class="ops-row__meta">
            <small>{{ formatDate(job.failed_at) }}</small>
          </div>
          <div class="ops-row__actions">
            <BaseButton size="sm" :disabled="busyKey === `retry-${job.uuid}`" @click="retryJob(job)">
              {{ busyKey === `retry-${job.uuid}` ? 'Đang gửi...' : 'Thử lại' }}
            </BaseButton>
            <BaseButton size="sm" variant="secondary" :disabled="busyKey === `del-${job.uuid}`" @click="deleteJob(job)">
              Xóa
            </BaseButton>
          </div>
        </article>
      </div>
      <AppState v-else title="Hàng đợi sạch" message="Không có job lỗi nào trong bảng failed_jobs." />
    </section>
  </template>
</template>

<style scoped>
.ops-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; flex-wrap: wrap; }
.ops-controls { display: flex; gap: 10px; align-items: center; }
.ops-controls select { min-height: 40px; border: 1px solid var(--color-border); border-radius: 4px; padding: 6px 10px; background: var(--color-surface); }

.ops-summary { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); border: 1px solid var(--color-border); background: var(--color-surface); margin-bottom: 20px; }
.ops-card { padding: 14px 16px; border-right: 1px solid var(--color-border); }
.ops-card:last-child { border-right: 0; }
.ops-card span { display: block; color: var(--color-text-2); font-size: .82rem; }
.ops-card strong { display: block; font-size: 1.45rem; margin-top: 4px; }
.ops-card strong.is-danger { color: #dc2626; }

.ops-tabs { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; }
.ops-tabs button { border: 1px solid var(--color-border); background: var(--color-surface); padding: 8px 14px; border-radius: 6px; cursor: pointer; }
.ops-tabs button.is-active { background: var(--color-primary, #1d4ed8); color: #fff; border-color: transparent; font-weight: 600; }

.ops-panel { border: 1px solid var(--color-border); background: var(--color-surface); }
.ops-row { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 14px 16px; border-bottom: 1px solid var(--color-border); }
.ops-row:last-child { border-bottom: 0; }
.ops-row__main { flex: 1; min-width: 0; }
.ops-row__main strong { display: block; }
.ops-row__main small { color: var(--color-text-2); }
.ops-error-msg { margin: 6px 0 0; color: #b91c1c; font-size: .84rem; word-break: break-word; }
.ops-row__meta { text-align: right; display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.ops-row__meta small { color: var(--color-text-2); }
.ops-row__actions { display: flex; gap: 8px; }

.status-pill { font-size: .78rem; padding: 2px 8px; border-radius: 999px; font-weight: 600; background: #e2e8f0; color: #334155; }
.status-pill.status-processed, .status-pill.status-completed { background: #dcfce7; color: #166534; }
.status-pill.status-failed { background: #fee2e2; color: #991b1b; }
.status-pill.status-processing, .status-pill.status-generating, .status-pill.status-queued { background: #dbeafe; color: #1e40af; }

@media (max-width: 960px) {
  .ops-summary { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 640px) {
  .ops-summary { grid-template-columns: repeat(2, 1fr); }
  .ops-row { flex-direction: column; align-items: flex-start; }
  .ops-row__meta { align-items: flex-start; text-align: left; }
}
</style>
