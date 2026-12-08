<script setup>
import { onMounted, reactive, ref } from 'vue'
import { PhInfo, PhWarning, PhWarningOctagon } from '@phosphor-icons/vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import { adminService } from '../services/adminService'
import { toast } from '../stores/toast'

const loading = ref(true)
const error = ref('')
const saving = ref(false)
const testingAlert = ref(false)

const form = reactive({
  ai_generation_enabled: true,
  ai_daily_generation_limit_per_lecturer: 0,
  ai_daily_document_limit_per_lecturer: 0,
  announcement_enabled: false,
  announcement_level: 'info',
  announcement_message: '',
  alert_webhook_url: '',
  alert_on_pending_lecturer: true,
  alert_on_failed_jobs_threshold: 3,
})

const usage = reactive({
  top_lecturers: [],
  top_courses: [],
})

async function loadSettings() {
  loading.value = true
  error.value = ''
  try {
    const data = await adminService.getSettings()
    Object.assign(form, {
      ai_generation_enabled: Boolean(data.settings?.ai_generation_enabled ?? true),
      ai_daily_generation_limit_per_lecturer: Number(data.settings?.ai_daily_generation_limit_per_lecturer ?? 0),
      ai_daily_document_limit_per_lecturer: Number(data.settings?.ai_daily_document_limit_per_lecturer ?? 0),
      announcement_enabled: Boolean(data.settings?.announcement_enabled ?? false),
      announcement_level: data.settings?.announcement_level || 'info',
      announcement_message: data.settings?.announcement_message || '',
      alert_webhook_url: data.settings?.alert_webhook_url || '',
      alert_on_pending_lecturer: Boolean(data.settings?.alert_on_pending_lecturer ?? true),
      alert_on_failed_jobs_threshold: Number(data.settings?.alert_on_failed_jobs_threshold ?? 3),
    })
    usage.top_lecturers = data.usage?.top_lecturers || []
    usage.top_courses = data.usage?.top_courses || []
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải cài đặt hệ thống.'
  } finally {
    loading.value = false
  }
}

async function saveSettings() {
  saving.value = true
  try {
    const payload = {
      ai_generation_enabled: Boolean(form.ai_generation_enabled),
      ai_daily_generation_limit_per_lecturer: Math.max(0, Number(form.ai_daily_generation_limit_per_lecturer || 0)),
      ai_daily_document_limit_per_lecturer: Math.max(0, Number(form.ai_daily_document_limit_per_lecturer || 0)),
      announcement_enabled: Boolean(form.announcement_enabled),
      announcement_level: form.announcement_level,
      announcement_message: form.announcement_message.trim(),
      alert_webhook_url: form.alert_webhook_url.trim() || null,
      alert_on_pending_lecturer: Boolean(form.alert_on_pending_lecturer),
      alert_on_failed_jobs_threshold: Math.max(1, Number(form.alert_on_failed_jobs_threshold || 1)),
    }
    const res = await adminService.updateSettings(payload)
    toast.show(res.message || 'Đã lưu cài đặt hệ thống.')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể lưu cài đặt hệ thống.', 'error')
  } finally {
    saving.value = false
  }
}

async function sendTestAlert() {
  testingAlert.value = true
  try {
    const res = await adminService.testAlert()
    toast.show(res.message || 'Đã gửi cảnh báo thử nghiệm thành công.')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể gửi cảnh báo thử nghiệm.', 'error')
  } finally {
    testingAlert.value = false
  }
}

function formatStorageMb(bytes) {
  return `${(Number(bytes || 0) / (1024 * 1024)).toFixed(2)} MB`
}

onMounted(loadSettings)
</script>

<template>
  <section class="page-heading settings-heading">
    <div>
      <span class="eyebrow">QUẢN TRỊ HỆ THỐNG</span>
      <h1>Cài đặt &amp; Hạn mức</h1>
      <p>Điều khiển công tắc AI toàn hệ thống, hạn mức sử dụng theo ngày, thông báo toàn trang và cảnh báo chủ động.</p>
    </div>
    <BaseButton :loading="saving" :disabled="loading" @click="saveSettings">Lưu cài đặt</BaseButton>
  </section>

  <AppState v-if="loading" type="loading" title="Đang tải cài đặt" message="Đang đọc cấu hình và thống kê mức dùng AI." />
  <AppState v-else-if="error" type="error" title="Không thể tải cài đặt" :message="error" action-label="Thử lại" @action="loadSettings" />

  <form v-else class="settings-stack" @submit.prevent="saveSettings">
    <!-- Section 1: AI Quota & Kill-Switch -->
    <section class="settings-card">
      <header class="settings-card__header">
        <div>
          <h2>Hạn mức AI &amp; Công tắc khẩn cấp</h2>
          <p>Kiểm soát chi phí Gemini và tạm dừng sinh học liệu khi bảo trì hoặc gặp sự cố.</p>
        </div>
      </header>

      <div class="settings-grid">
        <label class="toggle-row">
          <input v-model="form.ai_generation_enabled" type="checkbox" />
          <div>
            <strong>Cho phép sinh học liệu AI</strong>
            <small>Tắt để chặn toàn bộ yêu cầu tạo Quiz, Flashcard, Mindmap, Slide mới (HTTP 429).</small>
          </div>
        </label>

        <div class="quota-fields">
          <label class="field">
            <span class="field__label">Giới hạn lượt sinh học liệu / giảng viên / ngày (0 = không giới hạn)</span>
            <input v-model.number="form.ai_daily_generation_limit_per_lecturer" type="number" min="0" max="10000" />
          </label>
          <label class="field">
            <span class="field__label">Giới hạn xử lý tài liệu / giảng viên / ngày (0 = không giới hạn)</span>
            <input v-model.number="form.ai_daily_document_limit_per_lecturer" type="number" min="0" max="10000" />
          </label>
        </div>
      </div>

      <div class="usage-tables">
        <div class="usage-block">
          <h3>Top giảng viên sử dụng AI nhiều nhất</h3>
          <div v-if="usage.top_lecturers.length" class="document-table-wrap">
            <table class="document-table">
              <thead>
                <tr>
                  <th>Giảng viên</th>
                  <th>Khóa học</th>
                  <th>Tài liệu</th>
                  <th>Dung lượng</th>
                  <th>Xử lý TL</th>
                  <th>Sinh AI</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in usage.top_lecturers" :key="item.id">
                  <td><strong>{{ item.name }}</strong><small>{{ item.email }}</small></td>
                  <td>{{ item.courses_count }}</td>
                  <td>{{ item.documents_count }}</td>
                  <td>{{ formatStorageMb(item.storage_bytes) }}</td>
                  <td>{{ item.document_runs_count }}</td>
                  <td>{{ item.generation_runs_count }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="settings-empty">Chưa có dữ liệu sử dụng AI theo giảng viên.</p>
        </div>

        <div class="usage-block">
          <h3>Top khóa học sử dụng AI nhiều nhất</h3>
          <div v-if="usage.top_courses.length" class="document-table-wrap">
            <table class="document-table">
              <thead>
                <tr>
                  <th>Khóa học</th>
                  <th>Giảng viên</th>
                  <th>Tài liệu</th>
                  <th>Dung lượng</th>
                  <th>Xử lý TL</th>
                  <th>Sinh AI</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in usage.top_courses" :key="item.id">
                  <td><strong>{{ item.code }} · {{ item.name }}</strong></td>
                  <td>{{ item.lecturer?.name || '—' }}</td>
                  <td>{{ item.documents_count }}</td>
                  <td>{{ formatStorageMb(item.storage_bytes) }}</td>
                  <td>{{ item.document_runs_count }}</td>
                  <td>{{ item.generation_runs_count }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="settings-empty">Chưa có dữ liệu sử dụng AI theo khóa học.</p>
        </div>
      </div>
    </section>

    <!-- Section 2: System Announcement Banner -->
    <section class="settings-card">
      <header class="settings-card__header">
        <div>
          <h2>Biểu ngữ thông báo toàn hệ thống</h2>
          <p>Hiển thị thông báo bảo trì hoặc lưu ý quan trọng ở đầu trang cho tất cả người dùng đã đăng nhập.</p>
        </div>
      </header>

      <div class="settings-grid">
        <label class="toggle-row">
          <input v-model="form.announcement_enabled" type="checkbox" />
          <div>
            <strong>Bật biểu ngữ thông báo</strong>
            <small>Chỉ hiển thị khi nội dung thông báo không để trống.</small>
          </div>
        </label>

        <div class="quota-fields">
          <label class="field">
            <span class="field__label">Mức độ</span>
            <select v-model="form.announcement_level">
              <option value="info">Thông tin (Info)</option>
              <option value="warning">Cảnh báo (Warning)</option>
              <option value="danger">Khẩn cấp (Danger)</option>
            </select>
          </label>
        </div>

        <label class="field">
          <span class="field__label">Nội dung thông báo</span>
          <textarea
            v-model="form.announcement_message"
            rows="2"
            maxlength="1000"
            placeholder="Ví dụ: Hệ thống sẽ bảo trì định kỳ từ 23:00 đến 23:30 tối nay."
          />
        </label>

        <div class="banner-preview-wrap">
          <span class="field__label">Xem trước biểu ngữ</span>
          <div class="banner-preview" :class="`banner-preview--${form.announcement_level}`">
            <PhWarningOctagon v-if="form.announcement_level === 'danger'" :size="18" />
            <PhWarning v-else-if="form.announcement_level === 'warning'" :size="18" />
            <PhInfo v-else :size="18" />
            <span>{{ form.announcement_message.trim() || 'Nội dung thông báo sẽ hiển thị tại đây.' }}</span>
          </div>
        </div>
      </div>
    </section>

    <!-- Section 3: Proactive Alerts -->
    <section class="settings-card">
      <header class="settings-card__header">
        <div>
          <h2>Cảnh báo chủ động (Webhook)</h2>
          <p>Gửi thông báo tự động qua Webhook (Slack/Discord/Custom) khi có giảng viên chờ duyệt hoặc hàng đợi lỗi.</p>
        </div>
        <BaseButton
          type="button"
          variant="secondary"
          :loading="testingAlert"
          :disabled="saving"
          @click="sendTestAlert"
        >
          Gửi cảnh báo thử nghiệm
        </BaseButton>
      </header>

      <div class="settings-grid">
        <label class="field">
          <span class="field__label">Webhook URL</span>
          <input
            v-model="form.alert_webhook_url"
            type="url"
            maxlength="500"
            placeholder="https://hooks.slack.com/services/..."
          />
        </label>

        <div class="quota-fields">
          <label class="toggle-row">
            <input v-model="form.alert_on_pending_lecturer" type="checkbox" />
            <div>
              <strong>Cảnh báo khi có giảng viên mới đăng ký</strong>
              <small>Gửi thông báo ngay khi tài khoản giảng viên ở trạng thái chờ duyệt.</small>
            </div>
          </label>

          <label class="field">
            <span class="field__label">Ngưỡng cảnh báo tác vụ hàng đợi lỗi</span>
            <input v-model.number="form.alert_on_failed_jobs_threshold" type="number" min="1" max="1000" />
          </label>
        </div>
      </div>
    </section>

    <div class="settings-footer">
      <BaseButton type="submit" :loading="saving">Lưu cài đặt</BaseButton>
    </div>
  </form>
</template>

<style scoped>
.settings-heading {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  flex-wrap: wrap;
}
.settings-stack {
  display: flex;
  flex-direction: column;
  gap: 20px;
}
.settings-card {
  border: 1px solid var(--color-border);
  background: var(--color-surface);
  padding: 20px;
}
.settings-card__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  flex-wrap: wrap;
  margin-bottom: 16px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--color-border-subtle);
}
.settings-card__header h2 {
  margin: 0;
  font-size: 1.05rem;
}
.settings-card__header p {
  margin: 4px 0 0;
  color: var(--color-text-2);
  font-size: 0.875rem;
}
.settings-grid {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.toggle-row {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface-2);
  cursor: pointer;
}
.toggle-row input {
  margin-top: 3px;
}
.toggle-row strong {
  display: block;
}
.toggle-row small {
  display: block;
  color: var(--color-text-2);
  margin-top: 2px;
}
.quota-fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}
.settings-card input[type='number'],
.settings-card input[type='url'],
.settings-card select,
.settings-card textarea {
  width: 100%;
  border: 1px solid var(--color-border);
  border-radius: 4px;
  padding: 8px 10px;
  background: var(--color-surface);
  font-family: inherit;
}
.usage-tables {
  display: grid;
  grid-template-columns: 1fr;
  gap: 18px;
  margin-top: 20px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border-subtle);
}
.usage-block h3 {
  margin: 0 0 10px;
  font-size: 0.95rem;
}
.usage-block small {
  display: block;
  color: var(--color-text-2);
}
.settings-empty {
  color: var(--color-text-2);
  font-size: 0.875rem;
  margin: 0;
}
.banner-preview-wrap {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.banner-preview {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  border-radius: 6px;
  border: 1px solid var(--color-border);
  font-size: 0.875rem;
  font-weight: 500;
}
.banner-preview--info {
  background: var(--color-accent-subtle);
  color: var(--color-accent-active);
  border-color: var(--color-accent-border);
}
.banner-preview--warning {
  background: var(--color-warning-bg);
  color: var(--color-warning);
  border-color: var(--color-warning-border);
}
.banner-preview--danger {
  background: var(--color-danger-bg);
  color: var(--color-danger);
  border-color: var(--color-danger-border);
}
.settings-footer {
  display: flex;
  justify-content: flex-end;
}

@media (max-width: 720px) {
  .quota-fields {
    grid-template-columns: 1fr;
  }
}
</style>
