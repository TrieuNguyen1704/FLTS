<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppBreadcrumb from '../components/AppBreadcrumb.vue'
import AppState from '../components/AppState.vue'
import MathText from '../components/MathText.vue'
import { learningObjectService } from '../services/learningObjectService'

const route = useRoute()
const report = ref(null)
const detail = ref(null)
const loading = ref(true)
const detailLoading = ref(false)
const error = ref('')
const search = ref('')

const filteredStudents = computed(() => {
  const query = search.value.trim().toLowerCase()
  if (!query) return report.value?.students || []
  return (report.value?.students || []).filter(({ student }) => `${student.name} ${student.email}`.toLowerCase().includes(query))
})

/** Tải báo cáo tổng hợp kết quả làm bài Quiz của sinh viên. */
async function load() {
  loading.value = true
  error.value = ''
  try { report.value = await learningObjectService.quizResults(route.params.courseId, route.params.objectId) }
  catch (requestError) { error.value = requestError.message || 'Không thể tải kết quả Quiz.' }
  finally { loading.value = false }
}

/** Tải chi tiết bài làm của một lượt thi theo ID. */
async function openAttempt(attemptId) {
  detailLoading.value = true
  error.value = ''
  try { detail.value = await learningObjectService.quizAttemptResult(route.params.courseId, route.params.objectId, attemptId) }
  catch (requestError) { error.value = requestError.message || 'Không thể tải bài làm.' }
  finally { detailLoading.value = false }
}

/** Định dạng chuỗi ngày giờ theo chuẩn hiển thị tiếng Việt. */
function formatDate(value) { return value ? new Date(value).toLocaleString('vi-VN') : '—' }
/** Định dạng thời lượng làm bài từ giây sang phút và giây. */
function formatDuration(seconds) {
  if (seconds == null) return '—'
  const minutes = Math.floor(seconds / 60)
  return `${minutes} phút ${seconds % 60} giây`
}

onMounted(load)
</script>

<template>
  <AppBreadcrumb :course-id="route.params.courseId" :section="{ label: 'Học liệu', to: { name: 'learning-objects', params: { courseId: route.params.courseId }, query: { type: 'quiz' } } }" :current="report?.quiz?.title ? `Kết quả: ${report.quiz.title}` : 'Kết quả Quiz'" />
  <AppState v-if="loading" type="loading" title="Đang tải kết quả" message="Đang tổng hợp các lượt làm Quiz." />
  <AppState v-else-if="error && !report" type="error" title="Không thể tải kết quả" :message="error" action-label="Thử lại" @action="load" />
  <template v-else-if="report">
    <section class="page-heading results-heading">
      <div><span class="eyebrow">KẾT QUẢ QUIZ</span><h1>{{ report.quiz.title }}</h1><p>{{ report.quiz.total_questions }} câu hỏi · Điểm đạt {{ report.quiz.passing_score }}% · {{ report.quiz.time_limit_minutes ? `${report.quiz.time_limit_minutes} phút` : 'Không giới hạn thời gian' }}</p></div>
    </section>

    <section class="results-summary" aria-label="Tóm tắt kết quả">
      <div><span>Đã tham gia</span><strong>{{ report.summary.participants }}/{{ report.summary.enrolled_students }}</strong></div>
      <div><span>Tổng lượt làm</span><strong>{{ report.summary.total_attempts }}</strong></div>
      <div><span>Điểm trung bình</span><strong>{{ report.summary.average_score ?? '—' }}</strong></div>
      <div><span>Điểm cao nhất</span><strong>{{ report.summary.highest_score ?? '—' }}</strong></div>
      <div><span>Tỷ lệ đạt</span><strong>{{ report.summary.pass_rate == null ? '—' : `${report.summary.pass_rate}%` }}</strong></div>
    </section>

    <section class="content-section">
      <header class="section-header"><div><h2>Kết quả theo sinh viên</h2><p>Chọn một lượt làm để xem câu trả lời chi tiết.</p></div></header>
      <input v-model="search" class="result-search" placeholder="Tìm theo tên hoặc email..." />
      <div v-if="filteredStudents.length" class="result-table-wrap">
        <table class="result-table"><thead><tr><th>Sinh viên</th><th>Số lượt</th><th>Mới nhất</th><th>Cao nhất</th><th>Nộp gần nhất</th><th>Lịch sử</th></tr></thead>
          <tbody><tr v-for="item in filteredStudents" :key="item.student.id">
            <td><strong>{{ item.student.name }}</strong><small>{{ item.student.email }}</small></td><td>{{ item.attempts_count }}</td><td>{{ item.latest_score }}</td><td>{{ item.best_score }}</td><td>{{ formatDate(item.last_submitted_at) }}</td>
            <td><button v-for="attempt in item.attempts" :key="attempt.id" class="attempt-link" @click="openAttempt(attempt.id)">Lần {{ attempt.attempt_number }} · {{ attempt.score }}</button></td>
          </tr></tbody>
        </table>
      </div>
      <AppState v-else title="Chưa có kết quả" message="Chưa có sinh viên nào hoàn thành Quiz này." />
    </section>

    <section v-if="detailLoading" class="attempt-detail"><AppState type="loading" title="Đang tải bài làm" /></section>
    <section v-else-if="detail" class="attempt-detail">
      <header><div><span class="eyebrow">BÀI LÀM CHI TIẾT</span><h2>{{ detail.attempt.student.name }} · Lần {{ detail.attempt.attempt_number }}</h2><p>{{ detail.attempt.score }}/100 · {{ formatDate(detail.attempt.submitted_at) }} · {{ formatDuration(detail.attempt.duration_seconds) }}<span v-if="detail.attempt.auto_submitted"> · Tự nộp khi hết giờ</span></p></div><button class="button button--secondary" @click="detail = null">Đóng</button></header>
      <article v-for="(question, index) in detail.questions" :key="question.id" class="attempt-question" :class="question.is_correct ? 'is-correct' : 'is-incorrect'">
        <strong>Câu {{ index + 1 }} · {{ question.is_correct ? 'Đúng' : 'Sai' }}</strong>
        <h3><MathText :text="question.question_text" /></h3>
        <div v-for="option in question.options" :key="option.id" class="attempt-option" :class="{ selected: option.id === question.selected_option_id, correct: option.id === question.correct_option_id }">
          <MathText :text="option.option_text" /><span v-if="option.id === question.selected_option_id">Sinh viên chọn</span><span v-if="option.id === question.correct_option_id">Đáp án đúng</span>
        </div>
        <p><strong>Giải thích:</strong> <MathText :text="question.explanation" /></p>
      </article>
    </section>
    <p v-if="error" class="form-error">{{ error }}</p>
  </template>
</template>

<style scoped>
.results-heading { margin-bottom: 20px; }
.results-summary { display: grid; grid-template-columns: repeat(5, minmax(120px, 1fr)); border: 1px solid var(--color-border); background: var(--color-surface); margin-bottom: 28px; }
.results-summary div { padding: 18px; border-right: 1px solid var(--color-border); }
.results-summary div:last-child { border-right: 0; }
.results-summary span, .result-table small { display: block; color: var(--color-text-2); font-size: .8rem; }
.results-summary strong { display: block; margin-top: 6px; font-size: 1.35rem; }
.result-search { width: min(420px, 100%); margin: 0 0 14px; }
.result-table-wrap { overflow-x: auto; border: 1px solid var(--color-border); }
.result-table { width: 100%; border-collapse: collapse; background: var(--color-surface); }
.result-table th, .result-table td { padding: 13px 14px; border-bottom: 1px solid var(--color-border); text-align: left; vertical-align: top; }
.result-table th { background: var(--color-surface-2); font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; }
.attempt-link { display: block; border: 0; padding: 3px 0; background: none; color: var(--color-accent); cursor: pointer; text-align: left; }
.attempt-detail { margin-top: 26px; padding-top: 24px; border-top: 1px solid var(--color-border); }
.attempt-detail > header { display: flex; justify-content: space-between; gap: 20px; align-items: flex-start; margin-bottom: 18px; }
.attempt-detail h2 { margin: 4px 0; }
.attempt-question { border-left: 4px solid var(--color-border-strong); padding: 18px 20px; margin-bottom: 14px; background: var(--color-surface); }
.attempt-question.is-correct { border-color: var(--color-success); }.attempt-question.is-incorrect { border-color: var(--color-danger); }
.attempt-option { display: flex; justify-content: space-between; gap: 12px; padding: 9px 12px; margin: 6px 0; border: 1px solid var(--color-border); }
.attempt-option.selected { background: var(--color-warning-bg); }.attempt-option.correct { border-color: var(--color-success); background: var(--color-success-bg); }
.attempt-option span { color: var(--color-text-2); font-size: .75rem; font-weight: 700; }
@media (max-width: 900px) { .results-summary { grid-template-columns: repeat(2, 1fr); }.results-summary div { border-bottom: 1px solid var(--color-border); } }
</style>
