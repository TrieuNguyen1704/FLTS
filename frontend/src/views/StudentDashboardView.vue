<script setup>
import { computed, onMounted, ref } from 'vue'
import AppModal from '../components/AppModal.vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import UpcomingSessions from '../components/UpcomingSessions.vue'
import BaseInput from '../components/BaseInput.vue'
import { courseService } from '../services/courseService'
import { studentProgressService } from '../services/studentProgressService'
import { toast } from '../stores/toast'
import { formatDate } from '../utils/formatters'

const progress = ref(null)
const loading = ref(true)
const error = ref('')
const showJoinModal = ref(false)
const joinCode = ref('')
const joinError = ref('')
const joining = ref(false)

const courses = computed(() => progress.value?.courses || [])
const recentActivity = computed(() => progress.value?.recent_activity || [])
const eventLabels = {
  learning_object_opened: 'Đã mở học liệu',
  quiz_completed: 'Đã hoàn thành Quiz',
  flashcard_session_completed: 'Đã hoàn thành phiên Flashcard',
  flashcard_test_completed: 'Đã hoàn thành kiểm tra Flashcard',
  mindmap_completed: 'Đã hoàn thành Mindmap',
  slide_completed: 'Đã hoàn thành Slide',
}

/** Tải dữ liệu tổng quan tiến độ học tập của sinh viên. */
async function loadProgress() {
  loading.value = true
  error.value = ''
  try {
    progress.value = await studentProgressService.dashboard()
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải thông tin học tập.'
  } finally {
    loading.value = false
  }
}

/** Mở hộp thoại nhập mã tham gia khóa học và đặt lại trạng thái lỗi. */
function openJoinModal() {
  joinCode.value = ''
  joinError.value = ''
  showJoinModal.value = true
}

/** Gửi mã tham gia lớp học phần để ghi danh sinh viên vào khóa học. */
async function handleJoinCourse() {
  const code = joinCode.value.trim().toUpperCase()
  if (!code) {
    joinError.value = 'Vui lòng nhập mã tham gia lớp.'
    return
  }
  joinError.value = ''
  joining.value = true
  try {
    const response = await courseService.joinCourse(code)
    const sectionName = response.class_section?.name
    toast.show(sectionName
      ? `Đã tham gia ${response.course?.name || 'khóa học'} · ${sectionName}.`
      : response.message || 'Đã tham gia khóa học thành công.')
    showJoinModal.value = false
    await loadProgress()
  } catch (requestError) {
    joinError.value = requestError.message || 'Không thể tham gia khóa học.'
  } finally {
    joining.value = false
  }
}

/** Định dạng giá trị phần trăm theo chuẩn hiển thị tiếng Việt. */
function percent(value) {
  return `${Number(value || 0).toLocaleString('vi-VN', { maximumFractionDigits: 1 })}%`
}

/** Định dạng điểm số hoặc hiển thị 'Chưa có' nếu chưa có dữ liệu. */
function score(value) {
  return value == null ? 'Chưa có' : `${Number(value).toLocaleString('vi-VN', { maximumFractionDigits: 1 })} điểm`
}

onMounted(loadProgress)
</script>

<template>
  <section class="page-heading student-heading">
    <div>
      <span class="eyebrow">KHÔNG GIAN HỌC TẬP</span>
      <h1>Học tập của tôi</h1>
      <p>Tiếp tục học, theo dõi tiến độ và xem lại kết quả từ dữ liệu hoạt động thực tế.</p>
    </div>
    <BaseButton @click="openJoinModal">Tham gia bằng mã</BaseButton>
  </section>

  <UpcomingSessions />

  <AppState v-if="loading" type="loading" title="Đang tải tiến độ" message="Hệ thống đang tổng hợp khóa học và hoạt động gần đây." />
  <AppState v-else-if="error" type="error" title="Không thể tải thông tin học tập" :message="error" action-label="Thử lại" @action="loadProgress" />

  <template v-else-if="progress">
    <section class="student-summary" aria-label="Tóm tắt tiến độ">
      <div><span>Khóa học</span><strong>{{ progress.summary.enrolled_courses }}</strong></div>
      <div><span>Học liệu hoàn thành</span><strong>{{ progress.summary.completed_learning_objects }}/{{ progress.summary.published_learning_objects }}</strong></div>
      <div><span>Flashcard đến hạn</span><strong>{{ progress.summary.due_flashcards }}</strong></div>
      <div><span>Điểm Quiz cao nhất</span><strong>{{ score(progress.summary.best_quiz_score) }}</strong></div>
    </section>

    <section v-if="progress.continue_learning" class="continue-panel">
      <div>
        <span class="section-kicker">TIẾP TỤC HỌC</span>
        <h2>{{ progress.continue_learning.title }}</h2>
        <p>{{ progress.continue_learning.course_name }} · Hoạt động gần nhất {{ formatDate(progress.continue_learning.last_activity_at) }}</p>
      </div>
      <RouterLink class="button" :to="progress.continue_learning.target_url">Tiếp tục</RouterLink>
    </section>

    <section class="dashboard-columns">
      <div class="dashboard-main">
        <header class="section-header">
          <div><h2>Khóa học của tôi</h2><p>Tiến độ được tính trên các học liệu đã xuất bản.</p></div>
          <RouterLink class="inline-link" :to="{ name: 'student-progress' }">Xem toàn bộ tiến độ</RouterLink>
        </header>

        <div v-if="courses.length" class="student-course-list">
          <article v-for="course in courses" :key="course.id" class="student-course-row">
            <div class="student-course-row__main">
              <span class="course-code">{{ course.code }}<template v-if="course.class_section"> · {{ course.class_section.name }}</template></span>
              <h3>{{ course.name }}</h3>
              <p>{{ course.lecturer?.name || 'Chưa cập nhật giảng viên' }}</p>
              <div class="progress-line" aria-hidden="true"><span :style="{ width: `${course.summary.completion_rate}%` }" /></div>
              <div class="course-progress-text">
                <span>{{ course.summary.completed_learning_objects }}/{{ course.summary.total_learning_objects }} học liệu hoàn thành</span>
                <strong>{{ percent(course.summary.completion_rate) }}</strong>
              </div>
            </div>
            <div class="student-course-row__actions">
              <span v-if="course.summary.due_flashcards" class="due-note">{{ course.summary.due_flashcards }} thẻ đến hạn</span>
              <RouterLink class="button button--secondary" :to="{ name: 'student-course', params: { courseId: course.id } }">Mở khóa học</RouterLink>
            </div>
          </article>
        </div>
        <AppState
          v-else
          title="Chưa có khóa học nào"
          message="Nhập mã tham gia lớp do giảng viên cung cấp để vào đúng lớp học phần của bạn."
          action-label="Tham gia khóa học"
          @action="openJoinModal"
        />
      </div>

      <aside class="activity-panel">
        <header><h2>Hoạt động gần đây</h2></header>
        <ol v-if="recentActivity.length">
          <li v-for="item in recentActivity" :key="item.id">
            <RouterLink v-if="item.learning_object" :to="item.learning_object.target_url">{{ item.learning_object.title }}</RouterLink>
            <strong v-else>{{ item.course?.name }}</strong>
            <span>{{ eventLabels[item.event_type] || item.event_type }}</span>
            <time>{{ formatDate(item.occurred_at) }}</time>
          </li>
        </ol>
        <p v-else class="empty-copy">Hoạt động học tập sẽ xuất hiện sau khi bạn mở hoặc hoàn thành học liệu.</p>
      </aside>
    </section>
  </template>

  <AppModal
    v-model="showJoinModal"
    title="Tham gia khóa học"
    confirm-label="Tham gia"
    :loading="joining"
    @confirm="handleJoinCourse"
  >
    <div class="join-modal-content">
      <p>Nhập mã do giảng viên cung cấp, ví dụ <code>FLTS-ABC123</code>.</p>
      <BaseInput v-model="joinCode" label="Mã tham gia lớp" placeholder="FLTS-XXXXXX" :error="joinError" required @keyup.enter="handleJoinCourse" />
    </div>
  </AppModal>
</template>

<style scoped>
.student-heading { align-items: center; }
.student-summary { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--color-border); background: var(--color-surface); }
.student-summary > div { display: grid; gap: 7px; padding: 20px 22px; border-right: 1px solid var(--color-border); }
.student-summary > div:last-child { border-right: 0; }
.student-summary span { color: var(--color-text-2); font-size: .78rem; }
.student-summary strong { color: var(--color-text); font-size: 1.35rem; }
.continue-panel { display: flex; align-items: center; justify-content: space-between; gap: 24px; margin-top: 24px; padding: 20px 24px; border: 1px solid var(--color-accent-border); border-radius: var(--radius-md); background: var(--color-accent-subtle); }
.continue-panel h2 { margin: 3px 0 4px; font-size: 1.2rem; }
.continue-panel p { margin: 0; color: var(--color-text-2); font-size: .85rem; }
.section-kicker { color: var(--color-accent); font-size: .72rem; font-weight: 800; letter-spacing: .06em; }
.dashboard-columns { display: grid; grid-template-columns: minmax(0, 2fr) minmax(270px, .8fr); gap: 28px; margin-top: 34px; align-items: start; }
.student-course-list { border-top: 1px solid var(--color-border); }
.student-course-row { display: flex; align-items: center; justify-content: space-between; gap: 24px; padding: 20px 4px; border-bottom: 1px solid var(--color-border); }
.student-course-row__main { min-width: 0; flex: 1; }
.course-code { color: var(--color-accent); font-size: .72rem; font-weight: 800; letter-spacing: .05em; }
.student-course-row h3 { margin: 4px 0; font-size: 1.05rem; }
.student-course-row p { margin: 0 0 12px; color: var(--color-text-2); font-size: .82rem; }
.progress-line { height: 6px; overflow: hidden; border-radius: var(--radius-pill); background: var(--color-surface-3); }
.progress-line span { display: block; height: 100%; background: var(--color-accent); }
.course-progress-text { display: flex; justify-content: space-between; margin-top: 6px; color: var(--color-text-2); font-size: .76rem; }
.course-progress-text strong { color: var(--color-text); }
.student-course-row__actions { display: grid; justify-items: end; gap: 10px; }
.due-note { color: var(--color-warning); font-size: .76rem; font-weight: 700; }
.activity-panel { border-left: 1px solid var(--color-border); padding-left: 24px; }
.activity-panel h2 { margin: 0; font-size: 1.05rem; }
.activity-panel ol { list-style: none; margin: 14px 0 0; padding: 0; }
.activity-panel li { display: grid; gap: 3px; padding: 13px 0; border-bottom: 1px solid var(--color-border-subtle); }
.activity-panel a, .activity-panel strong { color: var(--color-text); font-size: .84rem; font-weight: 700; text-decoration: none; }
.activity-panel a:hover { color: var(--color-accent); text-decoration: underline; }
.activity-panel span, .activity-panel time, .empty-copy { color: var(--color-text-2); font-size: .76rem; }
.empty-copy { line-height: 1.6; }
.join-modal-content { display: grid; gap: 14px; }
.join-modal-content p { margin: 0; color: var(--color-text-2); font-size: .86rem; }
.join-modal-content code { color: var(--color-accent); font-weight: 700; }
@media (max-width: 900px) { .student-summary { grid-template-columns: repeat(2, 1fr); } .student-summary > div:nth-child(2) { border-right: 0; } .student-summary > div:nth-child(-n+2) { border-bottom: 1px solid var(--color-border); } .dashboard-columns { grid-template-columns: 1fr; } .activity-panel { border-left: 0; border-top: 1px solid var(--color-border); padding: 24px 0 0; } }
@media (max-width: 650px) { .student-summary { grid-template-columns: 1fr; } .student-summary > div { border-right: 0; border-bottom: 1px solid var(--color-border); } .student-summary > div:last-child { border-bottom: 0; } .continue-panel, .student-course-row { align-items: stretch; flex-direction: column; } .student-course-row__actions { justify-items: stretch; } }
</style>
