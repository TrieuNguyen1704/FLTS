<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppBreadcrumb from '../components/AppBreadcrumb.vue'
import AppState from '../components/AppState.vue'
import ClassMembers from '../components/ClassMembers.vue'
import { studentProgressService } from '../services/studentProgressService'
import { formatDate } from '../utils/formatters'

const route = useRoute()
const course = ref(null)
const loading = ref(true)
const error = ref('')
const search = ref('')
const typeFilter = ref('all')
const statusFilter = ref('all')

const typeLabels = { quiz: 'Quiz', flashcard: 'Flashcard', mindmap: 'Mindmap', slide: 'Slide' }
const statusLabels = { completed: 'Đã hoàn thành', started: 'Đang học', not_started: 'Chưa bắt đầu' }

const filteredObjects = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('vi')
  return (course.value?.learning_objects || []).filter((item) => {
    if (typeFilter.value !== 'all' && item.type !== typeFilter.value) return false
    if (statusFilter.value !== 'all' && item.engagement_status !== statusFilter.value) return false
    return !query || `${item.title} ${item.description || ''}`.toLocaleLowerCase('vi').includes(query)
  })
})

/** Tải thông tin khóa học và tiến độ học liệu của sinh viên. */
async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await studentProgressService.course(route.params.courseId)
    course.value = response.course
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải không gian học tập.'
  } finally {
    loading.value = false
  }
}

/** Tạo chuỗi mô tả quy mô nội dung của từng loại học liệu. */
function objectSpec(item) {
  if (item.type === 'quiz') return `${item.total_questions || 0} câu hỏi`
  if (item.type === 'flashcard') return `${item.total_cards || 0} thẻ${item.due_cards ? ` · ${item.due_cards} đến hạn` : ''}`
  if (item.type === 'mindmap') return `${item.total_nodes || 0} nút kiến thức`
  return `${item.total_slides || 0} trang trình chiếu`
}

/** Tạo chuỗi tóm tắt kết quả hoặc hoạt động gần nhất của học liệu. */
function objectResult(item) {
  if (item.type === 'quiz' && item.quiz_attempts) {
    return `Cao nhất ${Number(item.best_quiz_score).toLocaleString('vi-VN', { maximumFractionDigits: 1 })} điểm · ${item.quiz_attempts} lượt`
  }
  if (item.type === 'flashcard' && item.flashcard_tests) {
    return `Kiểm tra gần nhất ${Number(item.latest_flashcard_test_score).toLocaleString('vi-VN', { maximumFractionDigits: 1 })} điểm`
  }
  return item.last_activity_at ? `Lần gần nhất ${formatDate(item.last_activity_at)}` : 'Chưa có hoạt động'
}

/** Định dạng giá trị phần trăm theo chuẩn hiển thị tiếng Việt. */
function formatPercent(value) {
  return `${Number(value || 0).toLocaleString('vi-VN', { maximumFractionDigits: 1 })}%`
}

onMounted(load)
</script>

<template>
  <AppBreadcrumb :course-id="route.params.courseId" />
  <AppState v-if="loading" type="loading" title="Đang tải học liệu" message="Hệ thống đang lấy các học liệu đã xuất bản và tiến độ của bạn." />
  <AppState v-else-if="error" type="error" title="Không thể mở khóa học" :message="error" action-label="Thử lại" @action="load" />

  <template v-else-if="course">
    <section class="student-course-header">
      <div>
        <span class="eyebrow">{{ course.code }}<template v-if="course.class_section"> · {{ course.class_section.name }}</template> · KHÔNG GIAN HỌC TẬP</span>
        <h1>{{ course.name }}</h1>
        <p>{{ course.description || 'Học và ôn tập với các nội dung do giảng viên xuất bản.' }}</p>
        <span class="lecturer-name">Giảng viên:
          <RouterLink v-if="course.lecturer" :to="{ name: 'profile', params: { id: course.lecturer.id } }"><strong>{{ course.lecturer.name }}</strong></RouterLink>
          <strong v-else>Chưa cập nhật</strong>
        </span>
      </div>
      <div class="course-completion">
        <strong>{{ formatPercent(course.summary.completion_rate) }}</strong>
        <span>{{ course.summary.completed_learning_objects }}/{{ course.summary.total_learning_objects }} học liệu hoàn thành</span>
        <div aria-hidden="true"><span :style="{ width: `${course.summary.completion_rate}%` }" /></div>
      </div>
    </section>

    <section v-if="course.continue_learning" class="continue-strip">
      <div><span>TIẾP TỤC HỌC</span><strong>{{ course.continue_learning.title }}</strong><small>{{ objectResult(course.continue_learning) }}</small></div>
      <RouterLink class="button" :to="course.continue_learning.target_url">Tiếp tục</RouterLink>
    </section>

    <ClassMembers :course-id="route.params.courseId" />

    <section class="catalog-section">
      <header class="section-header">
        <div><h2>Thư viện học liệu</h2><p>Chọn nội dung để học hoặc tiếp tục từ hoạt động gần nhất.</p></div>
        <span class="catalog-count">{{ filteredObjects.length }}/{{ course.summary.total_learning_objects }} học liệu</span>
      </header>

      <div class="catalog-filters">
        <input v-model="search" type="search" aria-label="Tìm học liệu" placeholder="Tìm theo tên học liệu" />
        <select v-model="typeFilter" aria-label="Lọc theo loại học liệu">
          <option value="all">Tất cả loại</option>
          <option v-for="(label, value) in typeLabels" :key="value" :value="value">{{ label }}</option>
        </select>
        <select v-model="statusFilter" aria-label="Lọc theo trạng thái">
          <option value="all">Tất cả trạng thái</option>
          <option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
        </select>
      </div>

      <div v-if="filteredObjects.length" class="catalog-list">
        <article v-for="item in filteredObjects" :key="item.id" class="catalog-row">
          <div class="catalog-row__type" :class="`catalog-row__type--${item.type}`">{{ typeLabels[item.type] }}</div>
          <div class="catalog-row__content">
            <div class="catalog-row__title">
              <h3>{{ item.title }}</h3>
              <span class="engagement-status" :class="`engagement-status--${item.engagement_status}`">{{ statusLabels[item.engagement_status] }}</span>
            </div>
            <p>{{ item.description || 'Không có mô tả.' }}</p>
            <div class="catalog-row__meta"><span>{{ objectSpec(item) }}</span><span>{{ objectResult(item) }}</span></div>
          </div>
          <RouterLink class="button button--secondary" :to="item.target_url">{{ item.engagement_status === 'not_started' ? 'Bắt đầu' : 'Mở lại' }}</RouterLink>
        </article>
      </div>
      <AppState v-else title="Không có học liệu phù hợp" message="Thử thay đổi từ khóa hoặc bộ lọc đang chọn." />
    </section>
  </template>
</template>

<style scoped>
.student-course-header { display: flex; align-items: flex-end; justify-content: space-between; gap: 36px; padding: 0 0 24px; border-bottom: 1px solid var(--color-border); }
.student-course-header > div:first-child { max-width: 720px; }
.student-course-header h1 { margin: 2px 0 8px; color: var(--color-text); }
.student-course-header p { margin: 0; color: var(--color-text-2); line-height: 1.6; }
.lecturer-name { display: block; margin-top: 14px; color: var(--color-text-2); font-size: .8rem; }
.lecturer-name strong { color: var(--color-text); }
.course-completion { display: grid; width: 245px; flex: 0 0 auto; gap: 5px; }
.course-completion > strong { color: var(--color-text); font-size: 1.65rem; }
.course-completion > span { color: var(--color-text-2); font-size: .76rem; }
.course-completion > div { height: 6px; margin-top: 4px; overflow: hidden; border-radius: var(--radius-pill); background: var(--color-surface-3); }
.course-completion > div span { display: block; height: 100%; background: var(--color-accent); }
.continue-strip { display: flex; align-items: center; justify-content: space-between; gap: 20px; margin-top: 24px; padding: 18px 20px; border: 1px solid var(--color-accent-border); border-radius: var(--radius-md); background: var(--color-accent-subtle); }
.continue-strip > div { display: grid; gap: 3px; }
.continue-strip span { color: var(--color-accent); font-size: .68rem; font-weight: 800; letter-spacing: .06em; }
.continue-strip strong { color: var(--color-text); }
.continue-strip small { color: var(--color-text-2); }
.catalog-section { margin-top: 34px; }
.catalog-count { color: var(--color-text-2); font-size: .78rem; font-weight: 700; }
.catalog-filters { display: grid; grid-template-columns: minmax(220px, 1fr) 190px 190px; gap: 10px; margin: 18px 0; }
.catalog-filters input, .catalog-filters select { height: 42px; padding: 0 12px; border: 1px solid var(--color-border); border-radius: 2px; background: var(--color-surface); color: var(--color-text); font: inherit; font-size: .84rem; }
.catalog-filters input:focus, .catalog-filters select:focus { outline: 2px solid var(--color-accent-border); border-color: var(--color-accent); }
.catalog-list { border-top: 1px solid var(--color-border); }
.catalog-row { display: grid; grid-template-columns: 84px minmax(0, 1fr) auto; align-items: center; gap: 20px; padding: 20px 4px; border-bottom: 1px solid var(--color-border); }
.catalog-row__type { align-self: start; padding-top: 3px; color: var(--color-accent); font-size: .7rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; }
.catalog-row__type--flashcard { color: var(--color-cat-flashcard); }
.catalog-row__type--mindmap { color: var(--color-success); }
.catalog-row__type--slide { color: var(--color-warning); }
.catalog-row__title { display: flex; align-items: center; gap: 10px; }
.catalog-row h3 { margin: 0; color: var(--color-text); font-size: 1rem; }
.catalog-row p { margin: 6px 0 9px; color: var(--color-text-2); font-size: .82rem; line-height: 1.5; }
.catalog-row__meta { display: flex; flex-wrap: wrap; gap: 16px; color: var(--color-text-2); font-size: .74rem; }
.engagement-status { padding: 2px 7px; border: 1px solid var(--color-border); color: var(--color-text-2); font-size: .66rem; font-weight: 700; white-space: nowrap; }
.engagement-status--completed { border-color: var(--color-success-border); background: var(--color-success-bg); color: var(--color-success); }
.engagement-status--started { border-color: var(--color-warning-border); background: var(--color-warning-bg); color: var(--color-warning); }
@media (max-width: 820px) { .student-course-header { align-items: stretch; flex-direction: column; } .course-completion { width: 100%; } .catalog-filters { grid-template-columns: 1fr 1fr; } .catalog-filters input { grid-column: 1 / -1; } .catalog-row { grid-template-columns: 72px 1fr; } .catalog-row > .button { grid-column: 2; justify-self: start; } }
@media (max-width: 560px) { .catalog-filters { grid-template-columns: 1fr; } .catalog-filters input { grid-column: auto; } .catalog-row { grid-template-columns: 1fr; gap: 9px; } .catalog-row > .button { grid-column: auto; justify-self: stretch; } .continue-strip { align-items: stretch; flex-direction: column; } }
</style>
