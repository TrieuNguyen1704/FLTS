<script setup>
import { computed, onMounted, ref } from 'vue'
import AppState from '../components/AppState.vue'
import { studentProgressService } from '../services/studentProgressService'
import { formatDate } from '../utils/formatters'

const progress = ref(null)
const loading = ref(true)
const error = ref('')
const search = ref('')
const courseFilter = ref('all')
const typeFilter = ref('all')
const statusFilter = ref('all')

const typeLabels = { quiz: 'Quiz', flashcard: 'Flashcard', mindmap: 'Mindmap', slide: 'Slide' }
const statusLabels = { completed: 'Đã hoàn thành', started: 'Đang học', not_started: 'Chưa bắt đầu' }

const filteredObjects = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('vi')
  return (progress.value?.learning_objects || []).filter((item) => {
    if (courseFilter.value !== 'all' && item.course_id !== Number(courseFilter.value)) return false
    if (typeFilter.value !== 'all' && item.type !== typeFilter.value) return false
    if (statusFilter.value !== 'all' && item.engagement_status !== statusFilter.value) return false
    return !query || `${item.title} ${item.course_name}`.toLocaleLowerCase('vi').includes(query)
  })
})

/** Tải dữ liệu tiến độ học tập tổng hợp của sinh viên. */
async function load() {
  loading.value = true
  error.value = ''
  try {
    progress.value = await studentProgressService.dashboard()
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải tiến độ học tập.'
  } finally {
    loading.value = false
  }
}

/** Tạo chuỗi mô tả chi tiết tiến độ hoặc kết quả theo từng loại học liệu. */
function detail(item) {
  if (item.type === 'quiz') {
    if (!item.quiz_attempts) return `${item.total_questions || 0} câu hỏi · Chưa có lượt làm`
    return `${item.quiz_attempts} lượt · Cao nhất ${formatScore(item.best_quiz_score)}`
  }
  if (item.type === 'flashcard') {
    return `${item.total_cards || 0} thẻ · ${item.due_cards || 0} thẻ đến hạn`
  }
  if (item.type === 'mindmap') return `${item.total_nodes || 0} nút kiến thức`
  return `${item.total_slides || 0} trang trình chiếu`
}

/** Định dạng điểm số hoặc hiển thị 'Chưa có' nếu chưa có dữ liệu. */
function formatScore(value) {
  return value == null ? 'Chưa có' : `${Number(value).toLocaleString('vi-VN', { maximumFractionDigits: 1 })} điểm`
}

onMounted(load)
</script>

<template>
  <section class="page-heading">
    <div>
      <span class="eyebrow">TIẾN ĐỘ HỌC TẬP</span>
      <h1>Kết quả của tôi</h1>
      <p>Dữ liệu được tổng hợp từ các lượt học, ôn tập và làm bài thực tế của bạn.</p>
    </div>
    <RouterLink class="button button--secondary" :to="{ name: 'student-dashboard' }">Về tổng quan</RouterLink>
  </section>

  <AppState v-if="loading" type="loading" title="Đang tổng hợp tiến độ" message="Hệ thống đang tải kết quả từ các khóa học của bạn." />
  <AppState v-else-if="error" type="error" title="Không thể tải tiến độ" :message="error" action-label="Thử lại" @action="load" />

  <template v-else-if="progress">
    <section class="progress-summary" aria-label="Tóm tắt kết quả">
      <div><span>Đã hoàn thành</span><strong>{{ progress.summary.completed_learning_objects }}/{{ progress.summary.published_learning_objects }}</strong></div>
      <div><span>Đang học</span><strong>{{ progress.summary.in_progress_learning_objects }}</strong></div>
      <div><span>Lượt làm Quiz</span><strong>{{ progress.summary.quiz_attempts }}</strong></div>
      <div><span>Điểm Quiz cao nhất</span><strong>{{ formatScore(progress.summary.best_quiz_score) }}</strong></div>
    </section>

    <section class="progress-content">
      <header class="section-header">
        <div><h2>Chi tiết học liệu</h2><p>Lọc theo khóa học, loại học liệu hoặc trạng thái để tìm nội dung cần tiếp tục.</p></div>
      </header>

      <div class="progress-filters">
        <label>
          <span>Tìm kiếm</span>
          <input v-model="search" type="search" placeholder="Tên học liệu hoặc khóa học" />
        </label>
        <label>
          <span>Khóa học</span>
          <select v-model="courseFilter">
            <option value="all">Tất cả khóa học</option>
            <option v-for="course in progress.courses" :key="course.id" :value="String(course.id)">{{ course.code }} · {{ course.name }}</option>
          </select>
        </label>
        <label>
          <span>Loại</span>
          <select v-model="typeFilter">
            <option value="all">Tất cả loại</option>
            <option v-for="(label, value) in typeLabels" :key="value" :value="value">{{ label }}</option>
          </select>
        </label>
        <label>
          <span>Trạng thái</span>
          <select v-model="statusFilter">
            <option value="all">Tất cả trạng thái</option>
            <option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
          </select>
        </label>
      </div>

      <div v-if="filteredObjects.length" class="progress-table-wrap">
        <table class="progress-table">
          <thead><tr><th>Học liệu</th><th>Loại</th><th>Trạng thái</th><th>Kết quả</th><th>Hoạt động gần nhất</th><th></th></tr></thead>
          <tbody>
            <tr v-for="item in filteredObjects" :key="item.id">
              <td><strong>{{ item.title }}</strong><span>{{ item.course_name }}</span></td>
              <td>{{ typeLabels[item.type] || item.type }}</td>
              <td><span class="status-text" :class="`status-text--${item.engagement_status}`">{{ statusLabels[item.engagement_status] }}</span></td>
              <td>{{ detail(item) }}</td>
              <td>{{ formatDate(item.last_activity_at) }}</td>
              <td><RouterLink class="table-link" :to="item.target_url">{{ item.engagement_status === 'not_started' ? 'Bắt đầu' : 'Mở lại' }}</RouterLink></td>
            </tr>
          </tbody>
        </table>
      </div>
      <AppState v-else title="Không có kết quả phù hợp" message="Thử thay đổi từ khóa hoặc bộ lọc đang chọn." />
    </section>
  </template>
</template>

<style scoped>
.progress-summary { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--color-border); background: var(--color-surface); }
.progress-summary > div { display: grid; gap: 7px; padding: 20px 22px; border-right: 1px solid var(--color-border); }
.progress-summary > div:last-child { border-right: 0; }
.progress-summary span { color: var(--color-text-2); font-size: .78rem; }
.progress-summary strong { color: var(--color-text); font-size: 1.3rem; }
.progress-content { margin-top: 34px; }
.progress-filters { display: grid; grid-template-columns: minmax(220px, 1.5fr) repeat(3, minmax(150px, .7fr)); gap: 12px; margin: 18px 0; }
.progress-filters label { display: grid; gap: 6px; }
.progress-filters label span { color: var(--color-text-2); font-size: .72rem; font-weight: 700; }
.progress-filters input, .progress-filters select { min-width: 0; height: 42px; padding: 0 12px; border: 1px solid var(--color-border); border-radius: 2px; background: var(--color-surface); color: var(--color-text); font: inherit; font-size: .84rem; }
.progress-filters input:focus, .progress-filters select:focus { outline: 2px solid var(--color-accent-border); border-color: var(--color-accent); }
.progress-table-wrap { overflow-x: auto; border: 1px solid var(--color-border); background: var(--color-surface); }
.progress-table { width: 100%; border-collapse: collapse; min-width: 920px; }
.progress-table th { padding: 12px 14px; background: var(--color-surface-2); color: var(--color-text-2); font-size: .7rem; letter-spacing: .04em; text-align: left; text-transform: uppercase; }
.progress-table td { padding: 15px 14px; border-top: 1px solid var(--color-border-subtle); color: var(--color-text-2); font-size: .8rem; vertical-align: middle; }
.progress-table td:first-child { min-width: 230px; }
.progress-table td strong, .progress-table td span { display: block; }
.progress-table td strong { color: var(--color-text); font-size: .86rem; }
.progress-table td:first-child span { margin-top: 3px; font-size: .74rem; }
.status-text { font-weight: 700; }
.status-text--completed { color: var(--color-success); }
.status-text--started { color: var(--color-warning); }
.status-text--not_started { color: var(--color-text-2); }
.table-link { color: var(--color-accent); font-weight: 700; text-decoration: none; white-space: nowrap; }
.table-link:hover { text-decoration: underline; }
@media (max-width: 960px) { .progress-summary { grid-template-columns: repeat(2, 1fr); } .progress-summary > div:nth-child(2) { border-right: 0; } .progress-summary > div:nth-child(-n+2) { border-bottom: 1px solid var(--color-border); } .progress-filters { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 620px) { .progress-summary, .progress-filters { grid-template-columns: 1fr; } .progress-summary > div { border-right: 0; border-bottom: 1px solid var(--color-border); } .progress-summary > div:last-child { border-bottom: 0; } }
</style>
