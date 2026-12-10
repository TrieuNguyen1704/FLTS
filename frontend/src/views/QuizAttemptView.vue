<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute } from 'vue-router'
import AppBreadcrumb from '../components/AppBreadcrumb.vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import MathText from '../components/MathText.vue'
import { learningObjectService } from '../services/learningObjectService'
import { studyQaService } from '../services/studyQaService'

const route = useRoute()
const object = ref(null)
const quiz = ref(null)
const attempt = ref(null)
const result = ref(null)
const history = ref({ attempts: [], latest_score: null, best_score: null })
const answers = reactive({})
const loading = ref(true)
const working = ref(false)
const error = ref('')
const remainingSeconds = ref(null)
const timedOut = ref(false)
const autosaving = ref(false)
const tutorExplanations = reactive({})
const tutorLoading = reactive({})
let timer = null
let draftTimer = null
let serverOffsetMs = 0

const formattedTime = computed(() => {
  if (remainingSeconds.value === null) return null
  const minutes = Math.floor(remainingSeconds.value / 60).toString().padStart(2, '0')
  const seconds = (remainingSeconds.value % 60).toString().padStart(2, '0')
  return `${minutes}:${seconds}`
})
const timerTone = computed(() => remainingSeconds.value <= 60 ? 'danger' : remainingSeconds.value <= 300 ? 'warning' : 'normal')

/** Tải thông tin Quiz, lịch sử làm bài và ghi nhận sự kiện mở học liệu. */
async function load() {
  loading.value = true
  error.value = ''
  try {
    const [objectResult, historyResult] = await Promise.all([
      learningObjectService.get(route.params.courseId, route.params.objectId),
      learningObjectService.attemptHistory(route.params.courseId, route.params.objectId),
    ])
    object.value = objectResult.learning_object
    history.value = historyResult
    learningObjectService.trackEvent(route.params.courseId, route.params.objectId, 'learning_object_opened').catch(() => {})
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải Quiz.'
  } finally {
    loading.value = false
  }
}

/** Bắt đầu hoặc khôi phục lượt làm bài Quiz và khởi chạy đồng hồ đếm ngược. */
async function start() {
  working.value = true
  error.value = ''
  result.value = null
  try {
    const response = await learningObjectService.startAttempt(route.params.courseId, route.params.objectId)
    attempt.value = response.attempt
    quiz.value = response.quiz
    Object.keys(answers).forEach((key) => delete answers[key])
    ;(response.attempt.draft_answers || []).forEach((answer) => { answers[answer.question_id] = answer.selected_option_id })
    startTimer(response.attempt.expires_at, response.server_time)
  } catch (requestError) {
    error.value = requestError.message || 'Không thể bắt đầu lượt làm bài.'
  } finally {
    working.value = false
  }
}

/** Nộp bài làm Quiz lên máy chủ (thủ công hoặc tự động khi hết giờ). */
async function submit(automatic = false) {
  if (working.value || result.value) return
  working.value = true
  error.value = ''
  try {
    result.value = await learningObjectService.submitAttempt(
      route.params.courseId,
      route.params.objectId,
      attempt.value.id,
      answerPayload()
    )
    attempt.value = result.value.attempt
    timedOut.value = Boolean(result.value.timed_out || automatic)
    stopTimer()
    history.value = await learningObjectService.attemptHistory(route.params.courseId, route.params.objectId)
  } catch (requestError) {
    error.value = requestError.message || 'Không thể nộp bài Quiz.'
  } finally {
    working.value = false
  }
}

/** Tạo mảng dữ liệu câu trả lời theo định dạng API yêu cầu. */
function answerPayload() {
  return quiz.value.questions.map((question) => ({
    question_id: question.id,
    selected_option_id: answers[question.id] ? Number(answers[question.id]) : null,
  }))
}

/** Yêu cầu trợ lý giáo trình giải thích chi tiết đáp án cho một câu hỏi. */
async function explainWithTutor(question) {
  if (tutorLoading[question.id]) return
  tutorLoading[question.id] = true
  try {
    const correctId = feedbackFor(question.id)?.correct_option_id
    const correctOpt = (question.options || []).find((opt) => opt.id === correctId)
    const contextHint = correctOpt
      ? `Đáp án đúng: ${correctOpt.option_text}`
      : ''
    const res = await studyQaService.ask(route.params.courseId, {
      question: `Giải thích chi tiết vì sao câu hỏi sau có đáp án như vậy dựa trên giáo trình: ${question.question_text}`,
      context_hint: contextHint,
    })
    tutorExplanations[question.id] = {
      supported: Boolean(res.supported),
      text: res.supported ? res.answer : (res.refusal_reason || 'Không tìm thấy nội dung giải thích trong giáo trình.'),
      citations: res.citations || [],
    }
  } catch (requestError) {
    tutorExplanations[question.id] = {
      supported: false,
      text: requestError.message || 'Không thể tải giải thích từ trợ lý giáo trình.',
      citations: [],
    }
  } finally {
    tutorLoading[question.id] = false
  }
}

/** Tự động lưu nháp các câu trả lời hiện tại của lượt làm bài. */
async function saveDraft() {
  if (!attempt.value || result.value || !quiz.value) return
  autosaving.value = true
  try {
    const response = await learningObjectService.saveAttemptDraft(route.params.courseId, route.params.objectId, attempt.value.id, answerPayload())
    if (response.timed_out) {
      result.value = response
      attempt.value = response.attempt
      timedOut.value = true
      stopTimer()
      history.value = await learningObjectService.attemptHistory(route.params.courseId, route.params.objectId)
    }
  }
  catch (requestError) {
    error.value = requestError.message || 'Không thể lưu tạm câu trả lời.'
  } finally { autosaving.value = false }
}

/** Dừng bộ đếm thời gian làm bài nếu đang chạy. */
function stopTimer() {
  if (timer) window.clearInterval(timer)
  timer = null
}

/** Khởi tạo đồng hồ đếm ngược đồng bộ theo thời gian máy chủ. */
function startTimer(expiresAt, serverTime) {
  stopTimer()
  if (!expiresAt) { remainingSeconds.value = null; return }
  serverOffsetMs = new Date(serverTime).getTime() - Date.now()
  /** Cập nhật số giây còn lại và tự động nộp bài khi hết giờ. */
  const tick = () => {
    remainingSeconds.value = Math.max(0, Math.ceil((new Date(expiresAt).getTime() - (Date.now() + serverOffsetMs)) / 1000))
    if (remainingSeconds.value === 0) { stopTimer(); submit(true) }
  }
  tick()
  timer = window.setInterval(tick, 1000)
}

watch(answers, () => {
  if (!attempt.value || result.value) return
  if (draftTimer) window.clearTimeout(draftTimer)
  draftTimer = window.setTimeout(saveDraft, 300)
}, { deep: true })

/** Tìm kết quả chấm điểm chi tiết cho một câu hỏi theo ID. */
function feedbackFor(questionId) {
  return result.value?.results?.find((item) => item.question_id === questionId)
}

/** Cảnh báo người dùng trước khi đóng tab nếu bài làm đang tính giờ. */
function warnBeforeUnload(event) {
  if (attempt.value?.status === 'in_progress' && !result.value) { event.preventDefault(); event.returnValue = '' }
}

onBeforeRouteLeave(() => {
  if (attempt.value?.status === 'in_progress' && !result.value) return window.confirm('Bài làm vẫn đang được tính giờ. Thời gian sẽ tiếp tục nếu bạn rời trang. Bạn vẫn muốn rời đi?')
  return true
})
onMounted(() => { window.addEventListener('beforeunload', warnBeforeUnload); load() })
onBeforeUnmount(() => { stopTimer(); if (draftTimer) window.clearTimeout(draftTimer); window.removeEventListener('beforeunload', warnBeforeUnload) })
</script>

<template>
  <AppBreadcrumb :course-id="route.params.courseId" :current="object?.title || 'Quiz'" />

  <AppState
    v-if="loading"
    type="loading"
    title="Đang tải Quiz"
    message="Đang kiểm tra quyền truy cập và nạp lịch sử làm bài..."
  />
  <AppState
    v-else-if="error && !object"
    type="error"
    title="Không thể mở Quiz"
    :message="error"
    action-label="Thử lại"
    @action="load"
  />

  <template v-else>
    <!-- Header Heading -->
    <section class="page-heading">
      <div>
        <span class="eyebrow">BÀI KIỂM TRA TRẮC NGHIỆM</span>
        <h1>{{ object.title }}</h1>
        <p>{{ object.description || 'Bài kiểm tra kiến thức bám sát nội dung bài học theo mô hình lớp học đảo ngược.' }}</p>
      </div>
    </section>

    <!-- Score Summary Grid -->
    <section class="summary-grid attempt-summary">
      <article class="summary-card">
        <span class="summary-card__label">Điểm mới nhất</span>
        <strong>{{ history.latest_score !== null ? `${history.latest_score}` : '—' }}</strong>
        <small>Thang điểm 100</small>
      </article>

      <article class="summary-card">
        <span class="summary-card__label">Điểm cao nhất</span>
        <strong>{{ history.best_score !== null ? `${history.best_score}` : '—' }}</strong>
        <small>Thang điểm 100</small>
      </article>

      <article class="summary-card">
        <span class="summary-card__label">Số lần làm bài</span>
        <strong>{{ history.attempts.length }}</strong>
        <small>Được lưu lịch sử đầy đủ</small>
      </article>
    </section>

    <!-- Pre-attempt Ready Panel -->
    <section v-if="!attempt" class="assessment-start-card">
      <div class="assessment-start-card__content">
        <h2>Sẵn sàng bắt đầu làm bài?</h2>
        <p class="assessment-start-card__intro">
          Bài kiểm tra trắc nghiệm giúp bạn củng cố các khái niệm trọng tâm trước khi vào lớp.
        </p>
        <ul class="assessment-rules">
          <li>
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5">
              <polyline points="20 6 9 17 4 12" />
            </svg>
            <span>Có thể làm lại nhiều lần để nâng cao điểm số và nắm vững kiến thức.</span>
          </li>
          <li>
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5">
              <polyline points="20 6 9 17 4 12" />
            </svg>
            <span>Đáp án đúng cùng giải thích chi tiết và nguồn trích dẫn sẽ hiển thị ngay sau khi nộp bài.</span>
          </li>
          <li>
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5">
              <polyline points="20 6 9 17 4 12" />
            </svg>
            <span>Các công thức toán học được hiển thị theo chuẩn KaTeX chính xác.</span>
          </li>
        </ul>
      </div>

      <div class="assessment-start-card__action">
        <BaseButton :loading="working" @click="start">
          Bắt đầu làm bài ngay →
        </BaseButton>
      </div>
    </section>

    <!-- Quiz Player Form -->
    <form v-else class="quiz-attempt" @submit.prevent="submit(false)">
      <div class="quiz-session-bar">
        <span>Đã trả lời {{ Object.values(answers).filter(Boolean).length }} / {{ quiz.questions.length }}</span>
        <span v-if="autosaving" class="save-state">Đang lưu câu trả lời...</span>
        <strong v-if="formattedTime" class="countdown" :class="`countdown--${timerTone}`">Còn {{ formattedTime }}</strong>
        <span v-else>Không giới hạn thời gian</span>
      </div>
      <article
        v-for="(question, questionIndex) in quiz.questions"
        :key="question.id"
        class="question-card"
        :class="{
          'question-card--correct': feedbackFor(question.id)?.is_correct,
          'question-card--incorrect': result && !feedbackFor(question.id)?.is_correct,
        }"
      >
        <header class="question-header">
          <strong class="question-number">Câu hỏi {{ questionIndex + 1 }}</strong>
          <span
            v-if="result"
            class="question-result-badge"
            :class="feedbackFor(question.id)?.is_correct ? 'badge--correct' : 'badge--incorrect'"
          >
            {{ feedbackFor(question.id)?.is_correct ? '✓ Đúng' : '✗ Chưa chính xác' }}
          </span>
        </header>

        <h3 class="question-title">
          <MathText :text="question.question_text" />
        </h3>

        <div class="quiz-options-list">
          <label
            v-for="option in question.options"
            :key="option.id"
            class="quiz-option"
            :class="{
              'quiz-option--selected': answers[question.id] === option.id,
              'quiz-option--correct-answer': result && feedbackFor(question.id)?.correct_option_id === option.id,
            }"
          >
            <input
              v-model="answers[question.id]"
              type="radio"
              :name="`question-${question.id}`"
              :value="option.id"
              :disabled="Boolean(result)"
            />
            <span class="quiz-option__label">
              <MathText :text="option.option_text" />
              <strong
                v-if="result && feedbackFor(question.id)?.correct_option_id === option.id"
                class="correct-answer-label"
              >
                (Đáp án đúng)
              </strong>
            </span>
          </label>
        </div>

        <!-- Post-submission feedback with citations -->
        <div v-if="result" class="quiz-feedback">
          <div class="quiz-feedback__header">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="12" cy="12" r="10" />
              <line x1="12" y1="16" x2="12" y2="12" />
              <line x1="12" y1="8" x2="12.01" y2="8" />
            </svg>
            <strong>Giải thích chi tiết:</strong>
          </div>

          <p class="quiz-feedback__text">
            <MathText :text="feedbackFor(question.id)?.explanation" />
          </p>

          <div v-if="feedbackFor(question.id)?.citations?.length" class="quiz-citations">
            <span class="citations-label">Nguồn trích dẫn:</span>
            <ul class="citation-list">
              <li
                v-for="citation in feedbackFor(question.id)?.citations || []"
                :key="citation.vector_id"
              >
                <strong>{{ citation.document_name || 'Tài liệu giáo trình' }}</strong>
                <span> · {{ citation.source_locator || 'Không rõ trang' }}</span>
              </li>
            </ul>
          </div>

          <div class="quiz-tutor-action">
            <BaseButton
              type="button"
              variant="secondary"
              size="sm"
              :loading="Boolean(tutorLoading[question.id])"
              @click="explainWithTutor(question)"
            >
              Giải thích từ giáo trình
            </BaseButton>
          </div>

          <div
            v-if="tutorExplanations[question.id]"
            class="quiz-tutor-answer"
            :class="{ 'quiz-tutor-answer--refusal': !tutorExplanations[question.id].supported }"
          >
            <strong>{{ tutorExplanations[question.id].supported ? 'Trợ lý giáo trình:' : 'Lưu ý:' }}</strong>
            <p><MathText :text="tutorExplanations[question.id].text" /></p>
            <ul v-if="tutorExplanations[question.id].citations?.length" class="citation-list">
              <li v-for="(cite, idx) in tutorExplanations[question.id].citations" :key="`${cite.vector_id}-${idx}`">
                <strong>{{ cite.document_name || 'Giáo trình' }}</strong>
                <span v-if="cite.source_locator"> · {{ cite.source_locator }}</span>
              </li>
            </ul>
          </div>
        </div>
      </article>

      <p v-if="error" class="form-error">{{ error }}</p>

      <div class="quiz-actions-footer">
        <BaseButton v-if="!result" type="submit" :loading="working">
          Nộp bài và xem kết quả
        </BaseButton>
      </div>
    </form>

    <!-- Assessment Result Card -->
    <section v-if="result" class="result-banner">
      <div class="result-banner__content">
        <p class="eyebrow">KẾT QUẢ ĐÁNH GIÁ (LƯỢT {{ result.attempt.attempt_number }})</p>
        <h2>{{ result.latest_score }} / 100</h2>
        <p>
          Bạn đã trả lời đúng <strong>{{ result.attempt.total_correct }}</strong> câu hỏi.
          Điểm cao nhất ghi nhận: <strong>{{ result.best_score }} / 100</strong>.
        </p>
        <p v-if="timedOut"><strong>Hệ thống đã tự nộp các câu trả lời được lưu trước thời điểm hết giờ.</strong></p>
      </div>
      <BaseButton :loading="working" @click="start">
        Làm lại bài kiểm tra
      </BaseButton>
    </section>
  </template>
</template>

<style scoped>
.quiz-session-bar { position: sticky; top: 76px; z-index: 8; display: flex; align-items: center; gap: 18px; padding: 12px 16px; margin-bottom: 16px; border: 1px solid var(--color-border); background: color-mix(in srgb, var(--color-surface) 96%, transparent); box-shadow: 0 2px 8px rgba(15,23,42,.06); }
.quiz-session-bar .save-state { margin-left: auto; color: var(--color-text-2); font-size: .8rem; }
.countdown { margin-left: auto; font-variant-numeric: tabular-nums; }.save-state + .countdown { margin-left: 0; }
.countdown--warning { color: var(--color-warning); }.countdown--danger { color: var(--color-danger); }
.assessment-start-card {
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: 32px 36px;
  box-shadow: var(--shadow-sm);
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 32px;
  flex-wrap: wrap;
  margin-top: 10px;
}

.assessment-start-card__content {
  flex: 1;
  min-width: 300px;
}

.assessment-start-card__content h2 {
  margin: 0 0 10px;
  font-size: 1.35rem;
  color: var(--color-text);
}

.assessment-start-card__intro {
  margin: 0 0 18px;
  color: var(--color-text-2);
  font-size: 0.92rem;
}

.assessment-rules {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.assessment-rules li {
  display: flex;
  align-items: center;
  gap: 10px;
  color: var(--color-text);
  font-size: 0.88rem;
}

.assessment-rules li svg {
  color: var(--color-success);
  flex-shrink: 0;
}

.question-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 14px;
}

.question-number {
  font-size: 0.82rem;
  color: var(--color-accent);
  background: var(--color-accent-soft);
  padding: 3px 10px;
  border-radius: var(--radius-pill);
  font-weight: 700;
}

.question-result-badge {
  font-size: 0.78rem;
  font-weight: 700;
  padding: 3px 10px;
  border-radius: var(--radius-pill);
}

.badge--correct {
  background: var(--color-success-bg);
  color: var(--color-success);
}

.badge--incorrect {
  background: var(--color-danger-bg);
  color: var(--color-danger);
}

.question-title {
  margin: 0 0 18px;
  font-size: 1.08rem;
  line-height: 1.5;
  color: var(--color-text);
}

.quiz-options-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.quiz-option__label {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.quiz-option--correct-answer {
  border-color: var(--color-success-border) !important;
  background: var(--color-success-bg) !important;
}

.quiz-feedback__header {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 6px;
  color: var(--color-accent);
  font-size: 0.84rem;
}

.quiz-feedback__text {
  margin: 0 0 10px;
  color: var(--color-text);
  line-height: 1.6;
}

.quiz-citations {
  margin-top: 10px;
  padding-top: 10px;
  border-top: 1px dashed var(--color-border);
}

.citations-label {
  font-size: 0.74rem;
  font-weight: 700;
  color: var(--color-text-2);
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

.quiz-actions-footer {
  margin-top: 10px;
}

.result-banner__content p strong {
  color: var(--color-text);
}

.quiz-tutor-action {
  margin-top: 10px;
}

.quiz-tutor-answer {
  margin-top: 10px;
  padding: 12px 14px;
  border: 1px solid #bfdbfe;
  background: #eff6ff;
  border-radius: 6px;
}

.quiz-tutor-answer--refusal {
  border-color: #fde68a;
  background: #fffbeb;
}

.quiz-tutor-answer p {
  margin: 6px 0 8px;
  line-height: 1.55;
}
</style>
