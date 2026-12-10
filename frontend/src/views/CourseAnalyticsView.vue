<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppBreadcrumb from '../components/AppBreadcrumb.vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import ClassSectionPicker from '../components/ClassSectionPicker.vue'
import { useClassSections } from '../composables/useClassSections'
import { analyticsService } from '../services/analyticsService'

const route = useRoute()
const courseId = route.params.courseId
// "Tất cả lớp" (null) shows the whole course; a section narrows every tab to that class.
const {
  sections: classSections,
  selectedId: selectedSectionId,
  selected: selectedSection,
  load: loadSections,
  select: selectSection,
} = useClassSections(courseId, { allowAll: true })
const comparison = ref([])
const analytics = ref(null)
const loading = ref(true)
const error = ref('')
const activeTab = ref('overview')
const filters = reactive({ from: '', to: '' })
const students = ref({ data: [], meta: {} })
const studentFilters = reactive({ search: '', activity: 'all', page: 1, per_page: 15 })
const studentsLoading = ref(false)
const activity = ref({ data: [], meta: {} })
const activityFilters = reactive({ search: '', event_type: '', page: 1, per_page: 20 })
const activityLoading = ref(false)
const selectedStudent = ref(null)
const selectedObject = ref(null)
const detailLoading = ref(false)
const detailError = ref('')

const tabs = [
  { id: 'overview', label: 'Tổng quan' },
  { id: 'students', label: 'Sinh viên' },
  { id: 'objects', label: 'Học liệu' },
  { id: 'activity', label: 'Hoạt động gần đây' },
]
const typeLabels = { quiz: 'Quiz', flashcard: 'Flashcard', mindmap: 'Mindmap', slide: 'Slide' }
const eventLabels = {
  learning_object_opened: 'Mở học liệu',
  quiz_completed: 'Hoàn thành Quiz',
  flashcard_session_completed: 'Hoàn thành phiên Flashcard',
  flashcard_test_completed: 'Hoàn thành kiểm tra Flashcard',
  mindmap_completed: 'Hoàn thành Mindmap',
  slide_completed: 'Hoàn thành Slide',
}
const engagementLabels = { completed: 'Đã hoàn thành', started: 'Đang học', not_started: 'Chưa bắt đầu' }
const filterQuery = computed(() => ({ from: filters.from, to: filters.to, class_section_id: selectedSectionId.value }))

/** Tải dữ liệu thống kê tổng quan khóa học và so sánh giữa các lớp học phần. */
async function loadOverview() {
  loading.value = true
  error.value = ''
  try {
    const [overview, sections] = await Promise.all([
      analyticsService.course(courseId, filterQuery.value),
      analyticsService.classSections(courseId, { from: filters.from, to: filters.to }),
    ])
    analytics.value = overview
    comparison.value = sections.class_sections || []
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải dữ liệu học tập.'
  } finally {
    loading.value = false
  }
}

/** Tải danh sách thống kê tiến độ và điểm số của sinh viên theo bộ lọc. */
async function loadStudents() {
  studentsLoading.value = true
  error.value = ''
  try {
    students.value = await analyticsService.students(courseId, { ...filterQuery.value, ...studentFilters })
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải danh sách sinh viên.'
  } finally {
    studentsLoading.value = false
  }
}

/** Tải nhật ký hoạt động học tập gần đây theo bộ lọc. */
async function loadActivity() {
  activityLoading.value = true
  error.value = ''
  try {
    activity.value = await analyticsService.activity(courseId, { ...filterQuery.value, ...activityFilters })
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải nhật ký hoạt động.'
  } finally {
    activityLoading.value = false
  }
}

/** Chuyển lớp học phần đang chọn, đặt lại dữ liệu bảng và tải lại thống kê. */
async function changeSection(sectionId) {
  selectSection(sectionId)
  students.value = { data: [], meta: {} }
  activity.value = { data: [], meta: {} }
  await applyFilters()
}

/** Áp dụng bộ lọc ngày và tải lại dữ liệu cho tab đang mở. */
async function applyFilters() {
  await loadOverview()
  if (activeTab.value === 'students') await loadStudents()
  if (activeTab.value === 'activity') await loadActivity()
}

/** Chuyển tab hiển thị và tải dữ liệu chi tiết nếu tab đó chưa có dữ liệu. */
async function selectTab(tab) {
  activeTab.value = tab
  if (tab === 'students' && students.value.data.length === 0) await loadStudents()
  if (tab === 'activity' && activity.value.data.length === 0) await loadActivity()
}

/** Mở bảng chi tiết thống kê học tập của một sinh viên. */
async function openStudent(student) {
  selectedStudent.value = null
  selectedObject.value = null
  detailLoading.value = true
  detailError.value = ''
  try {
    selectedStudent.value = await analyticsService.student(courseId, student.id, filterQuery.value)
  } catch (requestError) {
    detailError.value = requestError.message || 'Không thể tải chi tiết sinh viên.'
  } finally {
    detailLoading.value = false
  }
}

/** Mở bảng chi tiết thống kê tương tác của một học liệu. */
async function openObject(object) {
  selectedStudent.value = null
  selectedObject.value = null
  detailLoading.value = true
  detailError.value = ''
  try {
    selectedObject.value = await analyticsService.learningObject(courseId, object.id, filterQuery.value)
  } catch (requestError) {
    detailError.value = requestError.message || 'Không thể tải chi tiết học liệu.'
  } finally {
    detailLoading.value = false
  }
}

/** Đóng bảng chi tiết sinh viên hoặc học liệu và đặt lại trạng thái. */
function closeDetail() {
  selectedStudent.value = null
  selectedObject.value = null
  detailLoading.value = false
  detailError.value = ''
}

/** Chuyển trang danh sách sinh viên và tải lại dữ liệu. */
function changeStudentPage(page) {
  if (page < 1 || page > students.value.meta.last_page) return
  studentFilters.page = page
  loadStudents()
}

/** Chuyển trang nhật ký hoạt động và tải lại dữ liệu. */
function changeActivityPage(page) {
  if (page < 1 || page > activity.value.meta.last_page) return
  activityFilters.page = page
  loadActivity()
}

/** Định dạng số liệu thống kê theo chuẩn tiếng Việt (tối đa 2 chữ số thập phân). */
function number(value) {
  return value == null ? '—' : Number(value).toLocaleString('vi-VN', { maximumFractionDigits: 2 })
}

/** Định dạng giá trị điểm số kèm đơn vị "điểm". */
function score(value) {
  return value == null ? '—' : `${number(value)} điểm`
}

/** Định dạng ngày giờ ngắn gọn theo chuẩn tiếng Việt. */
function formatDate(value) {
  if (!value) return '—'
  return new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value))
}

/** Tạo chuỗi mô tả sự kiện hoạt động kèm điểm số nếu có. */
function activityDescription(item) {
  const value = item.metadata?.score
  return value == null ? eventLabels[item.event_type] || item.event_type : `${eventLabels[item.event_type] || item.event_type} · ${score(value)}`
}

onMounted(async () => {
  try { await loadSections() } catch { /* The page still works for the whole course. */ }
  await loadOverview()
})
</script>

<template>
  <AppBreadcrumb :course-id="courseId" current="Phân tích học tập" />

  <AppState v-if="loading" type="loading" title="Đang tổng hợp dữ liệu" message="Hệ thống đang tính toán hoạt động học tập thực tế của sinh viên." />
  <AppState v-else-if="error && !analytics" type="error" title="Không thể tải phân tích học tập" :message="error" action-label="Thử lại" @action="loadOverview" />

  <template v-else-if="analytics">
    <header class="page-heading">
      <div>
        <span class="eyebrow">PHÂN TÍCH HỌC TẬP</span>
        <h1>{{ analytics.course.name }}</h1>
        <p>Theo dõi mức độ tham gia, tiến độ học liệu và kết quả Quiz từ dữ liệu đã ghi nhận. Đang xem: <strong>{{ selectedSection?.name || 'Tất cả lớp' }}</strong>.</p>
      </div>
    </header>

    <section class="filter-bar" aria-label="Bộ lọc thời gian">
      <ClassSectionPicker v-if="classSections.length > 1" :sections="classSections" :model-value="selectedSectionId" allow-all @update:model-value="changeSection" />
      <label>Từ ngày<input v-model="filters.from" type="date" /></label>
      <label>Đến ngày<input v-model="filters.to" type="date" /></label>
      <BaseButton variant="secondary" @click="applyFilters">Áp dụng</BaseButton>
      <span class="data-note">Không suy diễn thời gian học khi hệ thống chưa ghi nhận.</span>
    </section>

    <div v-if="error" class="inline-error">{{ error }}</div>

    <nav class="analytics-tabs" aria-label="Nội dung phân tích">
      <button v-for="tab in tabs" :key="tab.id" :class="{ active: activeTab === tab.id }" @click="selectTab(tab.id)">{{ tab.label }}</button>
    </nav>

    <section v-if="activeTab === 'overview'" class="tab-panel">
      <div class="metric-grid">
        <article><span>Sinh viên ghi danh</span><strong>{{ number(analytics.summary.enrolled_students) }}</strong></article>
        <article><span>Có hoạt động</span><strong>{{ number(analytics.summary.active_students) }}</strong><small>{{ number(analytics.summary.inactive_students) }} chưa hoạt động</small></article>
        <article><span>Tỷ lệ hoàn thành</span><strong>{{ number(analytics.summary.completion_rate) }}%</strong><small>Trên học liệu đã xuất bản</small></article>
        <article><span>Lượt làm Quiz</span><strong>{{ number(analytics.summary.quiz_attempts) }}</strong><small>Điểm trung bình {{ score(analytics.summary.average_quiz_score) }}</small></article>
        <article><span>Lượt mở học liệu</span><strong>{{ number(analytics.summary.content_opens) }}</strong></article>
        <article><span>Hoạt động gần nhất</span><strong class="metric-date">{{ formatDate(analytics.summary.last_activity_at) }}</strong></article>
      </div>

      <div v-if="comparison.length > 1" class="section-block">
        <header><div><h2>So sánh các lớp</h2><p>Số liệu của từng lớp được tính riêng, không cộng dồn giữa các lớp. Chọn một hàng để xem chi tiết lớp đó.</p></div></header>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Lớp</th><th>Sinh viên</th><th>Có hoạt động</th><th>Học liệu đã xuất bản</th><th>Tỷ lệ hoàn thành</th><th>Lượt làm Quiz</th><th>Điểm Quiz TB</th></tr></thead>
            <tbody>
              <tr v-for="row in comparison" :key="row.id" class="clickable-row" :class="{ 'row--selected': row.id === selectedSectionId }" tabindex="0" @click="changeSection(row.id)" @keydown.enter="changeSection(row.id)">
                <td><strong>{{ row.name }}</strong><span class="subtext">Mã lớp {{ row.code }}</span></td>
                <td>{{ number(row.enrolled_students) }}</td>
                <td>{{ number(row.active_students) }}</td>
                <td>{{ number(row.published_learning_objects) }}</td>
                <td>{{ number(row.completion_rate) }}%</td>
                <td>{{ number(row.quiz_attempts) }}</td>
                <td>{{ score(row.average_quiz_score) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="section-block">
        <header><div><h2>Tình hình học liệu</h2><p>Chọn một hàng để xem sinh viên nào đã bắt đầu hoặc hoàn thành.</p></div></header>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Học liệu</th><th>Loại</th><th>Đã mở</th><th>Đã hoàn thành</th><th>Tỷ lệ</th><th>Điểm Quiz TB</th><th>Hoạt động cuối</th></tr></thead>
            <tbody>
              <tr v-for="item in analytics.learning_objects" :key="item.id" class="clickable-row" tabindex="0" @click="openObject(item)" @keydown.enter="openObject(item)">
                <td><strong>{{ item.title }}</strong><span class="subtext">{{ item.status === 'published' ? 'Đã xuất bản' : 'Chưa xuất bản' }}</span></td>
                <td>{{ typeLabels[item.type] }}</td>
                <td>{{ item.opened_students }}/{{ analytics.summary.enrolled_students }}</td>
                <td>{{ item.completed_students }}/{{ analytics.summary.enrolled_students }}</td>
                <td>{{ number(item.completion_rate) }}%</td>
                <td>{{ score(item.average_quiz_score) }}</td>
                <td>{{ formatDate(item.last_activity_at) }}</td>
              </tr>
              <tr v-if="analytics.learning_objects.length === 0"><td colspan="7" class="empty-cell">Khóa học chưa có học liệu.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <section v-else-if="activeTab === 'students'" class="tab-panel">
      <div class="toolbar">
        <input v-model="studentFilters.search" type="search" placeholder="Tìm theo tên hoặc email" @keyup.enter="studentFilters.page = 1; loadStudents()" />
        <select v-model="studentFilters.activity" @change="studentFilters.page = 1; loadStudents()">
          <option value="all">Tất cả sinh viên</option>
          <option value="active">Có hoạt động</option>
          <option value="inactive">Chưa có hoạt động</option>
          <option value="completed">Đã hoàn thành ít nhất một học liệu</option>
          <option value="not_completed">Còn học liệu chưa hoàn thành</option>
        </select>
        <BaseButton variant="secondary" @click="studentFilters.page = 1; loadStudents()">Tìm kiếm</BaseButton>
      </div>
      <AppState v-if="studentsLoading" type="loading" title="Đang tải danh sách" message="Đang tổng hợp tiến độ của từng sinh viên." />
      <div v-else class="section-block section-block--flush">
        <div class="table-wrap">
          <table>
            <thead><tr><th>Sinh viên</th><th>Đã mở</th><th>Hoàn thành</th><th>Quiz đã làm</th><th>Điểm gần nhất</th><th>Điểm cao nhất</th><th>Hoạt động cuối</th></tr></thead>
            <tbody>
              <tr v-for="student in students.data" :key="student.id" class="clickable-row" tabindex="0" @click="openStudent(student)" @keydown.enter="openStudent(student)">
                <td><strong>{{ student.name }}</strong><span class="subtext">{{ student.email }}</span></td>
                <td>{{ student.opened_learning_objects }}/{{ student.total_learning_objects }}</td>
                <td><span class="progress-text">{{ student.completed_learning_objects }}/{{ student.total_learning_objects }}</span><span class="subtext">{{ number(student.completion_rate) }}%</span></td>
                <td>{{ student.quiz_learning_objects }} bài · {{ student.quiz_attempts }} lượt</td>
                <td>{{ score(student.latest_quiz_score) }}</td>
                <td>{{ score(student.best_quiz_score) }}</td>
                <td>{{ formatDate(student.last_activity_at) }}</td>
              </tr>
              <tr v-if="students.data.length === 0"><td colspan="7" class="empty-cell">Không tìm thấy sinh viên phù hợp.</td></tr>
            </tbody>
          </table>
        </div>
        <div v-if="students.meta.last_page > 1" class="pagination">
          <button :disabled="students.meta.current_page <= 1" @click="changeStudentPage(students.meta.current_page - 1)">Trang trước</button>
          <span>Trang {{ students.meta.current_page }}/{{ students.meta.last_page }} · {{ students.meta.total }} sinh viên</span>
          <button :disabled="students.meta.current_page >= students.meta.last_page" @click="changeStudentPage(students.meta.current_page + 1)">Trang sau</button>
        </div>
      </div>
    </section>

    <section v-else-if="activeTab === 'objects'" class="tab-panel">
      <div class="section-intro"><h2>Theo dõi theo học liệu</h2><p>Chọn học liệu để xem ai chưa bắt đầu, đang học hoặc đã hoàn thành.</p></div>
      <div class="section-block section-block--flush">
        <div class="table-wrap">
          <table>
            <thead><tr><th>Học liệu</th><th>Trạng thái</th><th>Đã mở</th><th>Đã hoàn thành</th><th>Tỷ lệ hoàn thành</th><th>Lượt Quiz</th><th>Điểm trung bình</th></tr></thead>
            <tbody>
              <tr v-for="item in analytics.learning_objects" :key="item.id" class="clickable-row" tabindex="0" @click="openObject(item)" @keydown.enter="openObject(item)">
                <td><strong>{{ item.title }}</strong><span class="subtext">{{ typeLabels[item.type] }}</span></td>
                <td><span class="status" :class="`status--${item.status}`">{{ item.status === 'published' ? 'Đã xuất bản' : item.status === 'archived' ? 'Đã lưu trữ' : 'Bản nháp' }}</span></td>
                <td>{{ item.opened_students }}/{{ analytics.summary.enrolled_students }}</td>
                <td>{{ item.completed_students }}/{{ analytics.summary.enrolled_students }}</td>
                <td>{{ number(item.completion_rate) }}%</td>
                <td>{{ item.quiz_attempts }}</td>
                <td>{{ score(item.average_quiz_score) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <section v-else class="tab-panel">
      <div class="toolbar">
        <input v-model="activityFilters.search" type="search" placeholder="Tìm sinh viên" @keyup.enter="activityFilters.page = 1; loadActivity()" />
        <select v-model="activityFilters.event_type" @change="activityFilters.page = 1; loadActivity()">
          <option value="">Tất cả hoạt động</option>
          <option v-for="(label, key) in eventLabels" :key="key" :value="key">{{ label }}</option>
        </select>
        <BaseButton variant="secondary" @click="activityFilters.page = 1; loadActivity()">Tìm kiếm</BaseButton>
      </div>
      <AppState v-if="activityLoading" type="loading" title="Đang tải hoạt động" message="Đang đọc nhật ký sự kiện của khóa học." />
      <div v-else class="activity-list">
        <button v-for="item in activity.data" :key="item.id" @click="item.student?.id && openStudent(item.student)">
          <time>{{ formatDate(item.occurred_at) }}</time>
          <span><strong>{{ item.student?.name || 'Sinh viên' }}</strong> {{ activityDescription(item).toLowerCase() }}</span>
          <small>{{ item.learning_object?.title || 'Học liệu không còn tồn tại' }}</small>
        </button>
        <div v-if="activity.data.length === 0" class="empty-activity">Chưa có hoạt động phù hợp với bộ lọc.</div>
        <div v-if="activity.meta.last_page > 1" class="pagination">
          <button :disabled="activity.meta.current_page <= 1" @click="changeActivityPage(activity.meta.current_page - 1)">Trang trước</button>
          <span>Trang {{ activity.meta.current_page }}/{{ activity.meta.last_page }}</span>
          <button :disabled="activity.meta.current_page >= activity.meta.last_page" @click="changeActivityPage(activity.meta.current_page + 1)">Trang sau</button>
        </div>
      </div>
    </section>
  </template>

  <div v-if="detailLoading || detailError || selectedStudent || selectedObject" class="drawer-backdrop" @click.self="closeDetail">
    <aside class="detail-drawer" aria-label="Chi tiết phân tích">
      <header class="drawer-header">
        <div><span class="eyebrow">CHI TIẾT</span><h2>{{ selectedStudent?.student.name || selectedObject?.learning_object.title || 'Đang tải dữ liệu' }}</h2></div>
        <button class="close-button" aria-label="Đóng" @click="closeDetail">×</button>
      </header>
      <AppState v-if="detailLoading" type="loading" title="Đang tải chi tiết" message="Đang tổng hợp dữ liệu liên quan." />
      <AppState v-else-if="detailError" type="error" title="Không thể tải chi tiết" :message="detailError" action-label="Đóng" @action="closeDetail" />

      <template v-else-if="selectedStudent">
        <p class="drawer-subtitle">{{ selectedStudent.student.email }}</p>
        <div class="detail-metrics">
          <div><span>Hoàn thành</span><strong>{{ selectedStudent.summary.completed_learning_objects }}/{{ selectedStudent.summary.total_learning_objects }}</strong></div>
          <div><span>Lượt làm Quiz</span><strong>{{ selectedStudent.summary.quiz_attempts }}</strong></div>
          <div><span>Điểm cao nhất</span><strong>{{ score(selectedStudent.summary.best_quiz_score) }}</strong></div>
        </div>
        <section class="drawer-section"><h3>Tiến độ theo học liệu</h3>
          <div class="compact-list">
            <article v-for="item in selectedStudent.learning_objects" :key="item.id">
              <div><strong>{{ item.title }}</strong><span>{{ typeLabels[item.type] }} · {{ formatDate(item.last_activity_at) }}</span></div>
              <span class="engagement" :class="`engagement--${item.engagement_status}`">{{ engagementLabels[item.engagement_status] }}</span>
              <small v-if="item.type === 'quiz'">{{ item.quiz_attempts }} lượt · Gần nhất {{ score(item.latest_quiz_score) }} · Cao nhất {{ score(item.best_quiz_score) }}</small>
              <small v-else-if="item.type === 'flashcard'">{{ item.flashcard_sessions }} phiên học · {{ item.flashcard_tests }} bài kiểm tra</small>
            </article>
          </div>
        </section>
        <section v-if="selectedStudent.quiz_attempts.length" class="drawer-section"><h3>Lịch sử Quiz</h3>
          <div class="compact-table"><div v-for="attempt in selectedStudent.quiz_attempts" :key="attempt.id"><span>{{ attempt.learning_object_title }} · Lần {{ attempt.attempt_number }}</span><strong>{{ score(attempt.score) }}</strong><time>{{ formatDate(attempt.submitted_at) }}</time></div></div>
        </section>
      </template>

      <template v-else-if="selectedObject">
        <p class="drawer-subtitle">{{ typeLabels[selectedObject.learning_object.type] }} · {{ selectedObject.learning_object.status === 'published' ? 'Đã xuất bản' : 'Chưa xuất bản' }}</p>
        <div class="detail-metrics">
          <div><span>Đã mở</span><strong>{{ selectedObject.summary.opened_students }}/{{ selectedObject.summary.enrolled_students }}</strong></div>
          <div><span>Hoàn thành</span><strong>{{ selectedObject.summary.completed_students }}/{{ selectedObject.summary.enrolled_students }}</strong></div>
          <div><span>Tỷ lệ</span><strong>{{ number(selectedObject.summary.completion_rate) }}%</strong></div>
        </div>
        <section class="drawer-section"><h3>Tiến độ sinh viên</h3>
          <div class="compact-list">
            <article v-for="student in selectedObject.students" :key="student.id" class="student-entry" @click="openStudent(student)">
              <div><strong>{{ student.name }}</strong><span>{{ student.email }} · {{ formatDate(student.last_activity_at) }}</span></div>
              <span class="engagement" :class="`engagement--${student.engagement_status}`">{{ engagementLabels[student.engagement_status] }}</span>
              <small v-if="selectedObject.learning_object.type === 'quiz'">{{ student.quiz_attempts }} lượt · Gần nhất {{ score(student.latest_quiz_score) }} · Cao nhất {{ score(student.best_quiz_score) }}</small>
              <small v-else-if="selectedObject.learning_object.type === 'flashcard'">{{ student.flashcard_sessions }} phiên học · {{ student.flashcard_tests }} bài kiểm tra</small>
            </article>
          </div>
        </section>
      </template>
    </aside>
  </div>
</template>

<style scoped>
.page-heading{padding:24px 0 20px;border-bottom:1px solid var(--color-border)}.page-heading h1{margin:5px 0;font-size:2rem}.page-heading p,.section-block p,.section-intro p{color:var(--color-text-2);margin:0}.filter-bar{display:flex;align-items:end;gap:12px;padding:18px 0}.filter-bar label{display:grid;gap:6px;font-size:.8rem;font-weight:650}.filter-bar input,.toolbar input,.toolbar select{height:40px;border:1px solid var(--color-border);background:var(--color-surface);padding:0 11px;color:var(--color-text)}.data-note{margin-left:auto;color:var(--color-text-2);font-size:.78rem}.inline-error{border-left:3px solid var(--color-danger);background:var(--color-danger-bg);color:var(--color-danger);padding:10px 12px;margin-bottom:14px;font-size:.84rem}.analytics-tabs{display:flex;border-bottom:1px solid var(--color-border);gap:24px}.analytics-tabs button{border:0;border-bottom:3px solid transparent;background:none;padding:13px 2px 11px;font-weight:650;color:var(--color-text-2);cursor:pointer}.analytics-tabs button.active{color:var(--color-accent);border-bottom-color:var(--color-accent)}.tab-panel{padding-top:22px}.metric-grid{display:grid;grid-template-columns:repeat(3,1fr);border:1px solid var(--color-border);background:var(--color-surface)}.metric-grid article{padding:18px 20px;border-right:1px solid var(--color-border);border-bottom:1px solid var(--color-border);min-height:104px}.metric-grid article:nth-child(3n){border-right:0}.metric-grid article:nth-last-child(-n+3){border-bottom:0}.metric-grid span,.detail-metrics span{display:block;color:var(--color-text-2);font-size:.8rem}.metric-grid strong{display:block;font-size:1.65rem;margin-top:8px}.metric-grid small{display:block;color:var(--color-text-2);margin-top:4px}.metric-grid .metric-date{font-size:1.05rem}.section-block{margin-top:22px;border:1px solid var(--color-border);background:var(--color-surface)}.section-block--flush{margin-top:0}.section-block>header{padding:18px 20px}.section-block h2,.section-intro h2{margin:0 0 4px;font-size:1.2rem}.section-intro{margin-bottom:14px}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse}th,td{padding:13px 16px;border-top:1px solid var(--color-border);text-align:left;font-size:.82rem;vertical-align:middle}th{background:var(--color-surface-2);color:var(--color-text-2);font-size:.72rem;text-transform:uppercase;letter-spacing:.03em;white-space:nowrap}.clickable-row{cursor:pointer}.clickable-row:hover,.clickable-row:focus{background:var(--color-accent-subtle);outline:none}.row--selected{background:var(--color-accent-subtle);box-shadow:inset 3px 0 0 var(--color-accent)}.subtext{display:block;color:var(--color-text-2);font-size:.75rem;margin-top:3px}.empty-cell{text-align:center;color:var(--color-text-2);padding:32px}.toolbar{display:flex;gap:10px;margin-bottom:14px}.toolbar input{min-width:280px}.toolbar select{min-width:210px}.status,.engagement{display:inline-flex;padding:3px 8px;font-size:.72rem;font-weight:650;background:var(--color-surface-2)}.status--published,.engagement--completed{color:var(--color-success);background:var(--color-success-bg)}.status--draft,.engagement--started{color:var(--color-warning);background:var(--color-warning-bg)}.status--archived,.engagement--not_started{color:var(--color-text-2);background:var(--color-surface-2)}.pagination{display:flex;justify-content:flex-end;align-items:center;gap:12px;padding:14px 16px;border-top:1px solid var(--color-border);font-size:.8rem}.pagination button{border:1px solid var(--color-border);background:var(--color-surface);padding:7px 11px;cursor:pointer}.pagination button:disabled{opacity:.45;cursor:not-allowed}.activity-list{border:1px solid var(--color-border);background:var(--color-surface)}.activity-list>button{width:100%;display:grid;grid-template-columns:145px 1fr 260px;gap:18px;text-align:left;border:0;border-bottom:1px solid var(--color-border);background:var(--color-surface);padding:15px 18px;cursor:pointer}.activity-list>button:hover{background:var(--color-accent-subtle)}.activity-list time,.activity-list small{color:var(--color-text-2)}.empty-activity{padding:36px;text-align:center;color:var(--color-text-2)}.drawer-backdrop{position:fixed;inset:0;background:rgba(16,28,52,.36);z-index:1000;display:flex;justify-content:flex-end}.detail-drawer{width:min(680px,94vw);height:100%;overflow:auto;background:var(--color-surface);box-shadow:-12px 0 28px rgba(16,28,52,.16);padding:24px}.drawer-header{display:flex;justify-content:space-between;gap:20px;padding-bottom:18px;border-bottom:1px solid var(--color-border)}.drawer-header h2{margin:4px 0 0}.close-button{border:0;background:none;font-size:2rem;line-height:1;cursor:pointer}.drawer-subtitle{color:var(--color-text-2)}.detail-metrics{display:grid;grid-template-columns:repeat(3,1fr);border:1px solid var(--color-border);margin:18px 0}.detail-metrics>div{padding:14px;border-right:1px solid var(--color-border)}.detail-metrics>div:last-child{border-right:0}.detail-metrics strong{display:block;margin-top:5px}.drawer-section{margin-top:24px}.drawer-section h3{font-size:1rem;margin:0 0 10px}.compact-list{border-top:1px solid var(--color-border)}.compact-list article{display:grid;grid-template-columns:1fr auto;gap:7px 14px;padding:13px 2px;border-bottom:1px solid var(--color-border)}.compact-list article>div span{display:block;color:var(--color-text-2);font-size:.75rem;margin-top:3px}.compact-list article>small{grid-column:1/-1;color:var(--color-text-2)}.student-entry{cursor:pointer}.student-entry:hover{background:var(--color-surface-2)}.compact-table{border-top:1px solid var(--color-border)}.compact-table>div{display:grid;grid-template-columns:1fr auto auto;gap:12px;padding:11px 0;border-bottom:1px solid var(--color-border);font-size:.8rem}.compact-table time{color:var(--color-text-2)}
@media(max-width:900px){.metric-grid{grid-template-columns:repeat(2,1fr)}.metric-grid article:nth-child(3n){border-right:1px solid var(--color-border)}.metric-grid article:nth-child(2n){border-right:0}.metric-grid article:nth-last-child(-n+3){border-bottom:1px solid var(--color-border)}.metric-grid article:nth-last-child(-n+2){border-bottom:0}.data-note{display:none}.activity-list>button{grid-template-columns:120px 1fr}.activity-list small{grid-column:2}}
@media(max-width:640px){.filter-bar,.toolbar{align-items:stretch;flex-direction:column}.toolbar input,.toolbar select{min-width:0;width:100%}.analytics-tabs{overflow:auto;gap:16px}.analytics-tabs button{white-space:nowrap}.metric-grid{grid-template-columns:1fr}.metric-grid article{border-right:0!important;border-bottom:1px solid var(--color-border)!important}.metric-grid article:last-child{border-bottom:0!important}.detail-metrics{grid-template-columns:1fr}.detail-metrics>div{border-right:0;border-bottom:1px solid var(--color-border)}.detail-metrics>div:last-child{border-bottom:0}.activity-list>button{grid-template-columns:1fr;gap:5px}.activity-list small{grid-column:1}.compact-table>div{grid-template-columns:1fr auto}.compact-table time{grid-column:1/-1}}
</style>
