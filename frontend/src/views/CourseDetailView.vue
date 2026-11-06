<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppModal from '../components/AppModal.vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import BaseInput from '../components/BaseInput.vue'
import FileDropzone from '../components/FileDropzone.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { courseService } from '../services/courseService'
import { documentService } from '../services/documentService'
import { learningObjectService } from '../services/learningObjectService'
import { ragService } from '../services/ragService'
import { backgroundTasks } from '../stores/backgroundTasks'
import { toast } from '../stores/toast'
import { formatDate, formatFileSize } from '../utils/formatters'

const route = useRoute()
const router = useRouter()

// Data state
const course = ref(null)
const documents = ref([])
const quizzes = ref([])
const students = ref([])
const availableStudents = ref([])

// Tab state
const validTabs = ['overview', 'documents', 'learning-objects', 'quizzes', 'students']
const activeTab = ref(
  (route.query.tab === 'quizzes' || route.query.tab === 'learning-objects')
    ? 'learning-objects'
    : (validTabs.includes(route.query.tab) ? route.query.tab : 'overview')
)

function setTab(tab) {
  activeTab.value = tab
  router.replace({ query: { ...route.query, tab } })
}

watch(
  () => route.query.tab,
  (newTab) => {
    const resolvedTab = (newTab === 'quizzes' || newTab === 'learning-objects') ? 'learning-objects' : newTab
    if (resolvedTab && validTabs.includes(resolvedTab) && resolvedTab !== activeTab.value) {
      activeTab.value = resolvedTab
    }
  }
)

const learningObjectFilter = ref('all')
const quizzesCount = computed(() => quizzes.value.filter((o) => o.type === 'quiz').length)
const flashcardsCount = computed(() => quizzes.value.filter((o) => o.type === 'flashcard').length)
const mindmapsCount = computed(() => quizzes.value.filter((o) => o.type === 'mindmap').length)
const slidesCount = computed(() => quizzes.value.filter((o) => o.type === 'slide').length)
const filteredLearningObjects = computed(() => {
  if (learningObjectFilter.value !== 'all') return quizzes.value.filter((o) => o.type === learningObjectFilter.value)
  return quizzes.value
})
const typeLabel = (type) => ({ quiz: 'Quiz', flashcard: 'Flashcard', mindmap: 'Mindmap', slide: 'Slide' })[type] || 'Học liệu'
const typeDescription = (type) => ({ quiz: 'Bài kiểm tra kiến thức môn học.', flashcard: 'Bộ thẻ ôn tập kiến thức và định nghĩa.', mindmap: 'Sơ đồ hệ thống hóa kiến thức.', slide: 'Bài giảng tương tác trước giờ học.' })[type]
const typeSpec = (item) => item.type === 'flashcard' ? `${item.total_cards ?? '—'} thẻ` : item.type === 'mindmap' ? `${item.total_nodes ?? '—'} nút` : item.type === 'slide' ? `${item.total_slides ?? '—'} slide` : `${item.total_questions ?? '—'} câu hỏi`
function objectEditorRoute(item) {
  const names = { quiz: 'quiz-editor', flashcard: 'flashcard-editor', mindmap: 'mindmap-editor', slide: 'slide-editor' }
  return { name: names[item.type], params: { courseId: course.value.id, objectId: item.id } }
}

// UI & Form states
const loading = ref(true)
const error = ref('')
const uploading = ref(false)
const documentToDelete = ref(null)
const deleting = ref(false)
const documentToProcess = ref(null)
const processOption = ref('demo')
const processingDocument = ref(false)
const quizToDelete = ref(null)
const deletingQuiz = ref(false)
const showEdit = ref(false)
const savingCourse = ref(false)
const searchQuery = ref('')
const editForm = reactive({ name: '', code: '', description: '' })
const editErrors = reactive({ name: '', code: '' })
const processingIds = ref({})

// Student enrollment state
const studentSearchQuery = ref('')
const showEnrollModal = ref(false)
const searchingStudents = ref(false)
const enrollingId = ref(null)
const studentToUnenroll = ref(null)
const unenrolling = ref(false)
const studentFilter = ref('')
const regeneratingCode = ref(false)
const togglingEnrollment = ref(false)
const showRegenerateConfirm = ref(false)
async function loadCourse() {
  loading.value = true
  error.value = ''
  try {
    const courseId = route.params.id
    const [courseResult, documentResult, quizResult, studentResult] = await Promise.all([
      courseService.get(courseId),
      documentService.list(courseId, searchQuery.value.trim()),
      learningObjectService.list(courseId),
      courseService.getStudents(courseId),
    ])
    course.value = courseResult.course
    documents.value = documentResult.documents
    quizzes.value = quizResult.learning_objects || []
    students.value = studentResult.students || []
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải thông tin khóa học.'
  } finally {
    loading.value = false
  }
}

async function loadDocumentsOnly() {
  try {
    const documentResult = await documentService.list(course.value.id, searchQuery.value.trim())
    documents.value = documentResult.documents
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể tải danh sách tài liệu.', 'error')
  }
}

async function loadStudentsOnly() {
  try {
    const studentResult = await courseService.getStudents(course.value.id)
    students.value = studentResult.students || []
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể tải danh sách sinh viên.', 'error')
  }
}

function openEdit() {
  Object.assign(editForm, {
    name: course.value.name,
    code: course.value.code,
    description: course.value.description || '',
  })
  editErrors.name = ''
  editErrors.code = ''
  showEdit.value = true
}

async function saveCourse() {
  editErrors.name = editForm.name.trim() ? '' : 'Vui lòng nhập tên khóa học.'
  editErrors.code = editForm.code.trim() ? '' : 'Vui lòng nhập mã khóa học.'
  if (editErrors.name || editErrors.code) return
  savingCourse.value = true
  try {
    course.value = (
      await courseService.update(course.value.id, {
        name: editForm.name.trim(),
        code: editForm.code.trim(),
        description: editForm.description.trim() || null,
      })
    ).course
    showEdit.value = false
    toast.show('Thông tin khóa học đã được cập nhật thành công.')
  } catch (requestError) {
    const errors = requestError.errors || {}
    editErrors.name = errors.name?.[0] || ''
    editErrors.code = errors.code?.[0] || requestError.message
  } finally {
    savingCourse.value = false
  }
}

async function upload(file) {
  uploading.value = true
  try {
    await documentService.upload(course.value.id, file)
    await loadDocumentsOnly()
    toast.show('Tải lên tài liệu thành công. Trạng thái: Chờ xử lý.')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể tải lên tài liệu.', 'error')
  } finally {
    uploading.value = false
  }
}

async function removeDocument() {
  if (!documentToDelete.value) return
  deleting.value = true
  try {
    await documentService.remove(course.value.id, documentToDelete.value.id)
    documents.value = documents.value.filter((d) => d.id !== documentToDelete.value.id)
    toast.show('Đã xóa tài liệu.')
    documentToDelete.value = null
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể xóa tài liệu.', 'error')
  } finally {
    deleting.value = false
  }
}

async function removeQuiz() {
  if (!quizToDelete.value) return
  deletingQuiz.value = true
  const objectType = typeLabel(quizToDelete.value.type)
  try {
    await learningObjectService.delete(course.value.id, quizToDelete.value.id)
    quizzes.value = quizzes.value.filter((q) => q.id !== quizToDelete.value.id)
    toast.show(`Đã xóa ${objectType}.`)
    quizToDelete.value = null
  } catch (requestError) {
    toast.show(requestError.message || `Không thể xóa ${objectType}.`, 'error')
  } finally {
    deletingQuiz.value = false
  }
}

async function downloadDocument(doc) {
  try {
    await documentService.download(course.value.id, doc)
    toast.show('Đang bắt đầu tải xuống...')
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể tải xuống tài liệu.', 'error')
  }
}

function openProcessModal(doc) {
  documentToProcess.value = doc
  processOption.value = 'demo'
}

async function confirmProcessDocument() {
  if (!documentToProcess.value) return
  const doc = documentToProcess.value
  processingIds.value = { ...processingIds.value, [doc.id]: true }
  processingDocument.value = true
  try {
    const payload = processOption.value === 'demo' ? { max_pages: 25 } : {}
    const request =
      doc.processing_status === 'failed'
        ? ragService.retryProcessing(course.value.id, doc.id, payload)
        : ragService.startProcessing(course.value.id, doc.id, payload)
    await request
    toast.show(
      processOption.value === 'demo'
        ? 'Tài liệu đã được đưa vào hàng đợi xử lý nhanh (25 trang đầu).'
        : 'Tài liệu đã được đưa vào hàng đợi xử lý toàn bộ.'
    )
    doc.processing_status = 'processing'
    documentToProcess.value = null
    backgroundTasks.fetchTasks()
  } catch (requestError) {
    toast.show(requestError.message || 'Không thể bắt đầu xử lý tài liệu.', 'error')
  } finally {
    processingDocument.value = false
    const next = { ...processingIds.value }
    delete next[doc.id]
    processingIds.value = next
  }
}

// Student management functions
async function openEnrollModal() {
  studentSearchQuery.value = ''
  availableStudents.value = []
  showEnrollModal.value = true
  await searchAvailableStudents()
}

async function searchAvailableStudents() {
  searchingStudents.value = true
  try {
    const res = await courseService.getAvailableStudents(
      course.value.id,
      studentSearchQuery.value.trim()
    )
    availableStudents.value = res.students || []
  } catch (err) {
    toast.show(err.message || 'Không thể tìm kiếm sinh viên.', 'error')
  } finally {
    searchingStudents.value = false
  }
}

async function enrollStudent(student) {
  enrollingId.value = student.id
  try {
    await courseService.enrollStudent(course.value.id, student.id)
    toast.show(`Đã ghi danh sinh viên ${student.name} vào khóa học.`)
    availableStudents.value = availableStudents.value.filter((s) => s.id !== student.id)
    await loadStudentsOnly()
  } catch (err) {
    toast.show(err.message || 'Không thể ghi danh sinh viên.', 'error')
  } finally {
    enrollingId.value = null
  }
}

async function confirmUnenroll() {
  if (!studentToUnenroll.value) return
  unenrolling.value = true
  try {
    await courseService.unenrollStudent(course.value.id, studentToUnenroll.value.id)
    toast.show(`Đã hủy ghi danh sinh viên ${studentToUnenroll.value.name}.`)
    students.value = students.value.filter((s) => s.id !== studentToUnenroll.value.id)
    studentToUnenroll.value = null
  } catch (err) {
    toast.show(err.message || 'Không thể hủy ghi danh sinh viên.', 'error')
  } finally {
    unenrolling.value = false
  }
}

async function copyEnrollmentCode() {
  if (!course.value?.enrollment_code) return
  try {
    await navigator.clipboard.writeText(course.value.enrollment_code)
    toast.show('Đã sao chép mã ghi danh vào bộ nhớ tạm.')
  } catch {
    toast.show('Không thể sao chép mã vào bộ nhớ tạm.', 'error')
  }
}

async function confirmRegenerateCode() {
  regeneratingCode.value = true
  try {
    const res = await courseService.regenerateEnrollmentCode(course.value.id)
    course.value.enrollment_code = res.enrollment_code
    showRegenerateConfirm.value = false
    toast.show('Đã đổi mã ghi danh mới thành công.')
  } catch (err) {
    toast.show(err.message || 'Không thể đổi mã ghi danh.', 'error')
  } finally {
    regeneratingCode.value = false
  }
}

async function handleToggleEnrollment() {
  togglingEnrollment.value = true
  try {
    const res = await courseService.toggleEnrollment(course.value.id)
    course.value.is_enrollment_open = res.is_enrollment_open
    toast.show(res.message || 'Đã cập nhật trạng thái ghi danh.')
  } catch (err) {
    toast.show(err.message || 'Không thể cập nhật trạng thái ghi danh.', 'error')
  } finally {
    togglingEnrollment.value = false
  }
}

const filteredStudents = computed(() => {
  const query = studentFilter.value.trim().toLowerCase()
  if (!query) return students.value
  return students.value.filter(
    (s) =>
      s.name.toLowerCase().includes(query) ||
      s.email.toLowerCase().includes(query)
  )
})

onMounted(loadCourse)
</script>

<template>
  <button class="back-link" @click="router.push({ name: 'course-management' })">
    Quay lại danh sách khóa học
  </button>

  <AppState
    v-if="loading"
    type="loading"
    title="Đang tải dữ liệu khóa học"
    message="Đang nạp thông tin tổng quan, tài liệu, bài kiểm tra và sinh viên..."
  />
  <AppState
    v-else-if="error"
    type="error"
    title="Không thể mở khóa học này"
    :message="error"
    action-label="Quay lại danh sách khóa học"
    @action="router.push({ name: 'course-management' })"
  />

  <template v-else>
    <!-- Course Hero Section -->
    <section class="course-hero">
      <div class="course-hero__info">
        <p class="eyebrow">{{ course.code }}</p>
        <h1>{{ course.name }}</h1>
        <p class="course-hero__desc">
          {{ course.description || 'Chưa có mô tả chi tiết cho khóa học này.' }}
        </p>
      </div>
      <div class="course-hero__meta">
        <div class="meta-item">
          <span>Giảng viên phụ trách</span>
          <strong>{{ course.lecturer?.name || 'Bạn' }}</strong>
        </div>
        <div class="course-hero__buttons">
          <BaseButton variant="secondary" @click="openEdit">Chỉnh sửa</BaseButton>
          <BaseButton variant="secondary" @click="router.push({ name: 'course-analytics', params: { courseId: course.id } })">Phân tích học tập</BaseButton>
          <RouterLink
            class="button"
            :to="{ name: 'learning-objects', params: { courseId: course.id } }"
          >
            Thư viện học liệu
          </RouterLink>
        </div>
      </div>
    </section>

    <!-- Navigation Tabs -->
    <nav class="course-tabs" aria-label="Các phần của khóa học">
      <button
        class="course-tab"
        :class="{ 'course-tab--active': activeTab === 'overview' }"
        @click="setTab('overview')"
      >
        Tổng quan
      </button>
      <button
        class="course-tab"
        :class="{ 'course-tab--active': activeTab === 'documents' }"
        @click="setTab('documents')"
      >
        Tài liệu
        <span class="tab-badge">{{ documents.length }}</span>
      </button>
      <button
        class="course-tab"
        :class="{ 'course-tab--active': activeTab === 'learning-objects' || activeTab === 'quizzes' }"
        @click="setTab('learning-objects')"
      >
        Thư viện học liệu
        <span class="tab-badge">{{ quizzes.length }}</span>
      </button>
      <button
        class="course-tab"
        :class="{ 'course-tab--active': activeTab === 'students' }"
        @click="setTab('students')"
      >
        Sinh viên
        <span class="tab-badge">{{ students.length }}</span>
      </button>
    </nav>

    <!-- TAB 1: TỔNG QUAN -->
    <section v-if="activeTab === 'overview'" class="tab-pane">
      <div class="summary-grid">
        <article class="summary-card" @click="setTab('documents')" style="cursor: pointer;">
          <span class="summary-card__label">Tài liệu học tập</span>
          <strong>{{ documents.length }}</strong>
          <small>Tệp PDF/DOC/DOCX đã tải lên</small>
        </article>
        <article class="summary-card" @click="setTab('learning-objects')" style="cursor: pointer;">
          <span class="summary-card__label">Học liệu đã tạo</span>
          <strong>{{ quizzes.length }}</strong>
          <small>{{ quizzes.length }} học liệu thuộc 4 định dạng</small>
        </article>
        <article class="summary-card" @click="setTab('students')" style="cursor: pointer;">
          <span class="summary-card__label">Sinh viên ghi danh</span>
          <strong>{{ students.length }}</strong>
          <small>Tài khoản đang tham gia</small>
        </article>
      </div>

      <div class="overview-details">
        <div class="overview-box">
          <h3>Thông tin học phần</h3>
          <dl class="info-list">
            <div class="info-row">
              <dt>Mã học phần:</dt>
              <dd><strong>{{ course.code }}</strong></dd>
            </div>
            <div class="info-row">
              <dt>Tên học phần:</dt>
              <dd>{{ course.name }}</dd>
            </div>
            <div class="info-row">
              <dt>Giảng viên:</dt>
              <dd>{{ course.lecturer?.name }} ({{ course.lecturer?.email }})</dd>
            </div>
            <div class="info-row">
              <dt>Mô tả:</dt>
              <dd>{{ course.description || 'Chưa cập nhật' }}</dd>
            </div>
          </dl>
        </div>
      </div>
    </section>

    <!-- TAB 2: TÀI LIỆU -->
    <section v-else-if="activeTab === 'documents'" class="tab-pane">
      <header class="section-header">
        <div>
          <h2>Tài liệu giảng dạy</h2>
          <p>Hỗ trợ định dạng PDF, DOC hoặc DOCX dung lượng tối đa 10 MB.</p>
        </div>
        <span class="count-chip">{{ documents.length }} tài liệu</span>
      </header>

      <FileDropzone v-if="!uploading" @selected="upload" />
      <AppState
        v-else
        type="loading"
        title="Đang tải lên tài liệu"
        message="Tệp tin đang được xác thực và lưu trữ vào kho tài liệu."
      />

      <form class="toolbar" @submit.prevent="loadDocumentsOnly">
        <input
          v-model="searchQuery"
          placeholder="Tìm kiếm tài liệu theo tên..."
          aria-label="Tìm kiếm tài liệu"
        />
        <BaseButton type="submit" variant="secondary">Tìm kiếm</BaseButton>
      </form>

      <div v-if="documents.length" class="document-table-wrap">
        <table class="document-table">
          <thead>
            <tr>
              <th>Tài liệu</th>
              <th>Định dạng</th>
              <th>Dung lượng</th>
              <th>Thời gian tải</th>
              <th>Trạng thái</th>
              <th aria-label="Thao tác" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="doc in documents" :key="doc.id">
              <td>
                <strong>{{ doc.original_name }}</strong>
                <small>{{ doc.mime_type }}</small>
              </td>
              <td>{{ doc.extension.toUpperCase() }}</td>
              <td>{{ formatFileSize(doc.size_bytes) }}</td>
              <td>{{ formatDate(doc.created_at) }}</td>
              <td><StatusBadge :status="doc.processing_status" /></td>
              <td class="table-actions">
                <BaseButton variant="secondary" @click="downloadDocument(doc)">Tải về</BaseButton>
                <BaseButton
                  v-if="doc.processing_status !== 'processing'"
                  variant="secondary"
                  :loading="Boolean(processingIds[doc.id])"
                  @click="openProcessModal(doc)"
                >
                  {{ doc.processing_status === 'failed' ? 'Thử xử lý lại' : 'Xử lý tài liệu' }}
                </BaseButton>
                <BaseButton variant="danger-ghost" @click="documentToDelete = doc">Xóa</BaseButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <AppState
        v-else
        title="Chưa có tài liệu nào"
        message="Tải lên tài liệu giảng dạy đầu tiên để xây dựng ngân hàng tri thức cho môn học."
      />
    </section>

    <!-- TAB 3: THƯ VIỆN HỌC LIỆU (QUIZ & FLASHCARD) -->
    <section v-else-if="activeTab === 'learning-objects' || activeTab === 'quizzes'" class="tab-pane">
      <header class="section-header">
        <div>
          <h2>Thư viện học liệu khóa học</h2>
          <p>Quản lý Quiz, Flashcard, Mindmap và Slide được tạo từ giáo trình.</p>
        </div>
        <div class="header-action-group">
          <RouterLink
            class="button button--secondary"
            :to="{ name: 'learning-objects', params: { courseId: course.id }, query: { type: 'flashcard' } }"
          >
            + Tạo Flashcard
          </RouterLink>
          <RouterLink
            class="button"
            :to="{ name: 'learning-objects', params: { courseId: course.id }, query: { type: 'quiz' } }"
          >
            + Tạo Quiz
          </RouterLink>
          <RouterLink class="button button--secondary" :to="{ name: 'learning-objects', params: { courseId: course.id }, query: { type: 'mindmap' } }">+ Tạo Mindmap</RouterLink>
          <RouterLink class="button button--secondary" :to="{ name: 'learning-objects', params: { courseId: course.id }, query: { type: 'slide' } }">+ Tạo Slide</RouterLink>
        </div>
      </header>

      <div v-if="quizzes.length" class="lo-filter-bar">
        <div class="lo-filter-pills" role="tablist" aria-label="Lọc học liệu">
          <button
            type="button"
            class="lo-filter-pill"
            :class="{ 'lo-filter-pill--active': learningObjectFilter === 'all' }"
            @click="learningObjectFilter = 'all'"
          >
            Tất cả ({{ quizzes.length }})
          </button>
          <button
            type="button"
            class="lo-filter-pill"
            :class="{ 'lo-filter-pill--active': learningObjectFilter === 'quiz' }"
            @click="learningObjectFilter = 'quiz'"
          >
            Quiz trắc nghiệm ({{ quizzesCount }})
          </button>
          <button
            type="button"
            class="lo-filter-pill"
            :class="{ 'lo-filter-pill--active': learningObjectFilter === 'flashcard' }"
            @click="learningObjectFilter = 'flashcard'"
          >
            Flashcard ôn tập ({{ flashcardsCount }})
          </button>
          <button type="button" class="lo-filter-pill" :class="{ 'lo-filter-pill--active': learningObjectFilter === 'mindmap' }" @click="learningObjectFilter = 'mindmap'">Mindmap ({{ mindmapsCount }})</button>
          <button type="button" class="lo-filter-pill" :class="{ 'lo-filter-pill--active': learningObjectFilter === 'slide' }" @click="learningObjectFilter = 'slide'">Slides ({{ slidesCount }})</button>
        </div>
      </div>

      <div v-if="filteredLearningObjects.length" class="learning-object-grid">
        <article v-for="item in filteredLearningObjects" :key="item.id" class="learning-card">
          <header class="learning-card__header">
            <span
              class="learning-card__type"
              :class="`learning-card__type--${item.type}`"
            >
              {{ typeLabel(item.type) }}
            </span>
            <span :class="`status-chip status-chip--${item.status}`">
              {{ item.status === 'published' ? 'Đã xuất bản' : item.status === 'archived' ? 'Đã lưu trữ' : 'Bản nháp' }}
            </span>
          </header>
          <h3>{{ item.title }}</h3>
          <p>{{ item.description || typeDescription(item.type) }}</p>
          <div class="learning-card__footer">
            <span class="quiz-spec">
              <template v-if="item.type === 'flashcard'">
                {{ item.total_cards != null ? item.total_cards : '—' }} thẻ ôn tập
              </template>
              <template v-else-if="item.type === 'mindmap' || item.type === 'slide'">{{ typeSpec(item) }}</template>
              <template v-else-if="item.quiz">
                {{ item.quiz.total_questions || item.total_questions || '—' }} câu hỏi | Đạt: {{ item.quiz.passing_score }}%
              </template>
              <template v-else>
                {{ item.total_questions || '—' }} câu hỏi
              </template>
            </span>
            <div class="table-actions">
              <RouterLink
                v-if="item.type === 'quiz' && item.status === 'published'"
                class="button button--secondary button--small"
                :to="{ name: 'quiz-results', params: { courseId: course.id, objectId: item.id } }"
              >
                Xem kết quả
              </RouterLink>
              <RouterLink
                class="button button--secondary button--small"
                :to="objectEditorRoute(item)"
              >
                Chỉnh sửa & Xem
              </RouterLink>
              <BaseButton
                variant="danger-ghost"
                class="button--small"
                @click="quizToDelete = item"
              >
                Xóa
              </BaseButton>
            </div>
          </div>
        </article>
      </div>

      <AppState
        v-else-if="quizzes.length && !filteredLearningObjects.length"
        title="Không tìm thấy học liệu"
        :message="`Không có học liệu nào thuộc danh mục ${typeLabel(learningObjectFilter)}.`"
        action-label="Xem tất cả học liệu"
        @action="learningObjectFilter = 'all'"
      />

      <AppState
        v-else
        title="Chưa có học liệu nào"
        message="Khóa học chưa có học liệu nào. Hãy tạo học liệu đầu tiên từ các tài liệu đã xử lý."
        action-label="Tạo học liệu ngay"
        @action="router.push({ name: 'learning-objects', params: { courseId: course.id } })"
      />
    </section>

    <!-- TAB 4: SINH VIÊN -->
    <section v-else-if="activeTab === 'students'" class="tab-pane">
      <div class="enrollment-code-card">
        <div class="enrollment-code-card__info">
          <div class="enrollment-code-card__header">
            <h3>Mã ghi danh khóa học</h3>
            <span
              class="status-chip"
              :class="course.is_enrollment_open ? 'status-chip--active' : 'status-chip--inactive'"
            >
              {{ course.is_enrollment_open ? 'Đang mở ghi danh' : 'Đã đóng ghi danh' }}
            </span>
          </div>
          <p class="enrollment-code-card__desc">
            Chia sẻ mã này cho sinh viên để họ tự tham gia khóa học mà không cần phải thêm thủ công từng tài khoản.
          </p>
          <div class="enrollment-code-display">
            <span class="code-value">{{ course.enrollment_code || '—' }}</span>
            <BaseButton
              variant="secondary"
              @click="copyEnrollmentCode"
            >
              Sao chép mã
            </BaseButton>
          </div>
        </div>
        <div class="enrollment-code-card__actions">
          <BaseButton
            variant="secondary"
            :loading="togglingEnrollment"
            @click="handleToggleEnrollment"
          >
            {{ course.is_enrollment_open ? 'Tạm đóng ghi danh' : 'Mở lại ghi danh' }}
          </BaseButton>
          <BaseButton
            variant="danger-ghost"
            @click="showRegenerateConfirm = true"
          >
            Đổi mã mới
          </BaseButton>
        </div>
      </div>

      <header class="section-header">
        <div>
          <h2>Quản lý sinh viên ghi danh</h2>
          <p>Danh sách sinh viên có quyền truy cập khóa học và làm bài kiểm tra trắc nghiệm.</p>
        </div>
        <BaseButton @click="openEnrollModal">+ Ghi danh thủ công</BaseButton>
      </header>

      <div class="toolbar">
        <input
          v-model="studentFilter"
          placeholder="Lọc sinh viên theo tên hoặc email..."
          aria-label="Lọc sinh viên"
        />
        <span class="count-chip">{{ filteredStudents.length }} sinh viên</span>
      </div>

      <div v-if="filteredStudents.length" class="document-table-wrap">
        <table class="document-table">
          <thead>
            <tr>
              <th>Họ và tên</th>
              <th>Email</th>
              <th>Trạng thái</th>
              <th>Ngày ghi danh</th>
              <th>Số lần làm Quiz</th>
              <th aria-label="Thao tác" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="student in filteredStudents" :key="student.id">
              <td>
                <strong>{{ student.name }}</strong>
              </td>
              <td>{{ student.email }}</td>
              <td>
                <span class="status-chip status-chip--active">Hoạt động</span>
              </td>
              <td>{{ formatDate(student.enrolled_at) }}</td>
              <td>
                <span class="attempt-count">{{ student.attempts_count || 0 }} lượt</span>
              </td>
              <td class="table-actions">
                <BaseButton
                  variant="danger-ghost"
                  @click="studentToUnenroll = student"
                >
                  Hủy ghi danh
                </BaseButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <AppState
        v-else
        title="Chưa có sinh viên nào ghi danh"
        message="Hãy ghi danh sinh viên vào khóa học để họ có thể xem tài liệu và làm các bài kiểm tra."
        action-label="Ghi danh sinh viên"
        @action="openEnrollModal"
      />
    </section>
  </template>

  <!-- MODAL: XÓA TÀI LIỆU -->
  <AppModal
    v-model="documentToDelete"
    title="Xác nhận xóa tài liệu"
    confirm-label="Xóa tài liệu"
    :danger="true"
    :loading="deleting"
    @confirm="removeDocument"
  >
    <p>
      Bạn có chắc chắn muốn xóa tài liệu <strong>{{ documentToDelete?.original_name }}</strong>? Thao tác này sẽ xóa tệp tin và toàn bộ dữ liệu vector liên quan.
    </p>
  </AppModal>

  <!-- MODAL: TÙY CHỌN XỬ LÝ RAG TÀI LIỆU -->
  <AppModal
    v-model="documentToProcess"
    title="Tùy chọn xử lý RAG tài liệu"
    confirm-label="Bắt đầu xử lý"
    :loading="processingDocument"
    @confirm="confirmProcessDocument"
  >
    <p>
      Chọn chế độ xử lý ngữ cảnh cho tài liệu <strong>{{ documentToProcess?.original_name }}</strong>:
    </p>
    <div class="process-options-list">
      <label class="process-option" :class="{ 'process-option--selected': processOption === 'demo' }">
        <input v-model="processOption" type="radio" value="demo" />
        <div class="process-option__content">
          <strong>⚡ Xử lý nhanh cho Demo (25 trang đầu - Khuyên dùng)</strong>
          <p>Tối ưu tốc độ trình chiếu (chỉ ~10-15 giây). Đủ kiến thức 1 chương hoàn chỉnh để tạo Quiz mà không bị giới hạn Free Tier API.</p>
        </div>
      </label>
      <label class="process-option" :class="{ 'process-option--selected': processOption === 'full' }">
        <input v-model="processOption" type="radio" value="full" />
        <div class="process-option__content">
          <strong>📖 Xử lý toàn bộ tài liệu</strong>
          <p>Trích xuất toàn bộ các trang. Khuyên dùng cho tài liệu ngắn hoặc môi trường có Google Gemini API trả phí (Pay-As-You-Go).</p>
        </div>
      </label>
    </div>
  </AppModal>

  <!-- MODAL: XÓA HỌC LIỆU -->
  <AppModal
    v-model="quizToDelete"
    :title="`Xác nhận xóa ${typeLabel(quizToDelete?.type)}`"
    :confirm-label="`Xóa ${typeLabel(quizToDelete?.type)}`"
    :danger="true"
    :loading="deletingQuiz"
    @confirm="removeQuiz"
  >
    <p>
      Bạn có chắc chắn muốn xóa <strong>{{ quizToDelete?.title }}</strong>? Thao tác này sẽ xóa vĩnh viễn và không thể hoàn tác.
    </p>
  </AppModal>

  <!-- MODAL: CHỈNH SỬA KHÓA HỌC -->
  <AppModal
    v-model="showEdit"
    title="Chỉnh sửa thông tin khóa học"
    confirm-label="Lưu thay đổi"
    :loading="savingCourse"
    @confirm="saveCourse"
  >
    <BaseInput v-model="editForm.name" label="Tên khóa học" :error="editErrors.name" required />
    <BaseInput v-model="editForm.code" label="Mã khóa học" :error="editErrors.code" required />
    <label class="field">
      <span class="field__label">Mô tả khóa học</span>
      <textarea
        v-model="editForm.description"
        maxlength="2000"
        placeholder="Nhập mô tả cho khóa học..."
      />
    </label>
  </AppModal>

  <!-- MODAL: GHI DANH SINH VIÊN -->
  <AppModal
    v-model="showEnrollModal"
    title="Ghi danh sinh viên mới"
    :hide-confirm="true"
    cancel-label="Đóng"
  >
    <div class="enroll-modal">
      <p class="enroll-modal__desc">
        Tìm kiếm sinh viên có tài khoản đang hoạt động để cấp quyền truy cập khóa học.
      </p>

      <form class="enroll-search-form" @submit.prevent="searchAvailableStudents">
        <input
          v-model="studentSearchQuery"
          placeholder="Nhập tên hoặc email sinh viên..."
          aria-label="Tìm kiếm sinh viên khả dụng"
        />
        <BaseButton type="submit" variant="secondary" :loading="searchingStudents">
          Tìm
        </BaseButton>
      </form>

      <div class="enroll-results">
        <div v-if="searchingStudents" class="enroll-loading">
          Đang tìm kiếm sinh viên khả dụng...
        </div>
        <div
          v-else-if="availableStudents.length === 0"
          class="enroll-empty"
        >
          Không tìm thấy sinh viên nào khả dụng.
        </div>
        <ul v-else class="enroll-list">
          <li
            v-for="student in availableStudents"
            :key="student.id"
            class="enroll-item"
          >
            <div class="enroll-item__info">
              <strong>{{ student.name }}</strong>
              <small>{{ student.email }}</small>
            </div>
            <BaseButton
              variant="secondary"
              :loading="enrollingId === student.id"
              @click="enrollStudent(student)"
            >
              Ghi danh
            </BaseButton>
          </li>
        </ul>
      </div>
    </div>
  </AppModal>

  <!-- MODAL: HỦY GHI DANH SINH VIÊN -->
  <AppModal
    v-model="studentToUnenroll"
    title="Xác nhận hủy ghi danh"
    confirm-label="Hủy ghi danh"
    :danger="true"
    :loading="unenrolling"
    @confirm="confirmUnenroll"
  >
    <p>
      Bạn có chắc chắn muốn hủy quyền truy cập của sinh viên <strong>{{ studentToUnenroll?.name }}</strong> ({{ studentToUnenroll?.email }})?
    </p>
    <p class="modal-notice">
      Lưu ý: Toàn bộ lịch sử làm bài kiểm tra và điểm số của sinh viên này trong khóa học vẫn được bảo lưu an toàn trong hệ thống.
    </p>
  </AppModal>

  <!-- MODAL: XÁC NHẬN ĐỔI MÃ GHI DANH -->
  <AppModal
    v-model="showRegenerateConfirm"
    title="Xác nhận đổi mã ghi danh mới"
    confirm-label="Đổi mã mới"
    :danger="true"
    :loading="regeneratingCode"
    @confirm="confirmRegenerateCode"
  >
    <p>
      Bạn có chắc chắn muốn tạo mã ghi danh mới cho khóa học <strong>{{ course?.name }}</strong>?
    </p>
    <p class="modal-notice">
      Lưu ý: Mã ghi danh cũ (<code>{{ course?.enrollment_code }}</code>) sẽ hết hiệu lực ngay lập tức. Những sinh viên đã ghi danh trước đó vẫn được giữ nguyên quyền truy cập khóa học bình thường.
    </p>
  </AppModal>
</template>

<style scoped>
.back-link {
  margin-bottom: 16px;
  border: 0;
  padding: 0;
  background: none;
  color: var(--color-accent);
  font-size: 0.86rem;
  font-weight: 600;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  transition: color 0.15s ease;
}

.back-link:hover {
  color: var(--color-accent-hover);
  text-decoration: underline;
}

.course-hero {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 24px;
  border-radius: var(--radius-md);
  padding: 32px 36px;
  background: linear-gradient(135deg, var(--color-accent-active) 0%, var(--color-accent-hover) 60%, var(--color-accent) 100%);
  color: var(--color-on-accent);
  box-shadow: 0 6px 20px rgba(0, 45, 114, 0.15);
  margin-bottom: 24px;
}

.course-hero__info {
  flex: 1;
}

.course-hero .eyebrow {
  color: #94b0ff;
  background: rgba(255, 255, 255, 0.15);
  padding: 2px 8px;
  border-radius: var(--radius-sm);
  margin-bottom: 8px;
}

.course-hero h1 {
  color: var(--color-on-accent);
  margin-bottom: 10px;
}

.course-hero__desc {
  max-width: 680px;
  color: #dce7f8;
  font-size: 0.94rem;
  line-height: 1.6;
}

.course-hero__meta {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 220px;
  align-items: flex-end;
}

.meta-item {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  font-size: 0.8rem;
  color: #cfe2fe;
}

.meta-item strong {
  font-size: 0.95rem;
  color: var(--color-on-accent);
}

.course-hero__buttons {
  display: flex;
  gap: 8px;
}

.course-hero :deep(.button--secondary) {
  border-color: rgba(255, 255, 255, 0.6);
  background: rgba(255, 255, 255, 0.15);
  color: var(--color-on-accent);
}

.course-hero :deep(.button--secondary:hover:not(:disabled)) {
  background: var(--color-surface);
  color: var(--color-accent);
  border-color: var(--color-surface);
}

/* Tab Navigation (Coursera Flat Tabs) */
.course-tabs {
  display: flex;
  gap: 8px;
  border-bottom: 2px solid var(--color-border);
  margin-bottom: 28px;
}

.course-tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 12px 18px;
  background: transparent;
  border: 0;
  border-bottom: 3px solid transparent;
  font-size: 0.92rem;
  font-weight: 600;
  color: var(--color-text-2);
  cursor: pointer;
  margin-bottom: -2px;
  transition: all 0.15s ease;
}

.course-tab:hover {
  color: var(--color-text);
  background: var(--color-surface-2);
}

.course-tab--active {
  color: var(--color-accent);
  border-bottom-color: var(--color-accent);
  font-weight: 700;
}

.tab-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  height: 18px;
  padding: 0 6px;
  border-radius: var(--radius-pill);
  background: var(--color-border-subtle);
  color: var(--color-text-2);
  font-size: 0.72rem;
  font-weight: 700;
}

.course-tab--active .tab-badge {
  background: var(--color-accent-soft);
  color: var(--color-accent);
}

.tab-pane {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

/* Overview section */
.overview-box {
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: 24px;
  box-shadow: var(--shadow-sm);
}

.overview-box h3 {
  margin-top: 0;
  margin-bottom: 16px;
  color: var(--color-text);
  font-size: 1.1rem;
}

.info-list {
  display: grid;
  gap: 12px;
  margin: 0;
}

.info-row {
  display: grid;
  grid-template-columns: 140px 1fr;
  font-size: 0.88rem;
}

.info-row dt {
  color: var(--color-text-2);
  font-weight: 600;
}

.info-row dd {
  margin: 0;
  color: var(--color-text);
}

/* Quizzes cards */
.learning-card__footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: auto;
  padding-top: 14px;
  border-top: 1px solid var(--color-border-subtle);
}

.header-action-group {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.lo-filter-bar {
  margin-bottom: 6px;
}

.lo-filter-pills {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.lo-filter-pill {
  padding: 6px 14px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-pill);
  background: var(--color-surface);
  color: var(--color-text-2);
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.15s ease;
}

.lo-filter-pill:hover {
  background: var(--color-surface-2);
  color: var(--color-text);
  border-color: var(--color-border-strong);
}

.lo-filter-pill--active {
  background: var(--color-accent-soft);
  color: var(--color-accent);
  border-color: var(--color-accent);
  font-weight: 700;
}

.learning-card__type--flashcard {
  color: var(--color-cat-flashcard) !important;
  background: var(--color-cat-flashcard-bg) !important;
  border-color: var(--color-cat-flashcard-border) !important;
}

.learning-card__type--quiz {
  color: var(--color-accent) !important;
  background: var(--color-accent-soft) !important;
  border-color: var(--color-accent-border) !important;
}

.learning-card__type--mindmap {
  color: var(--color-success) !important;
  background: var(--color-success-bg) !important;
  border-color: var(--color-success-border) !important;
}

.learning-card__type--slide {
  color: var(--color-warning) !important;
  background: var(--color-warning-bg) !important;
  border-color: var(--color-warning-border) !important;
}

.quiz-spec {
  font-size: 0.78rem;
  color: var(--color-text-2);
}

.attempt-count {
  font-weight: 700;
  color: var(--color-text);
}

/* Enrollment Modal */
.enroll-modal {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.enroll-modal__desc {
  color: var(--color-text-2);
  font-size: 0.86rem;
  margin: 0;
}

.enroll-search-form {
  display: flex;
  gap: 8px;
}

.enroll-search-form input {
  flex: 1;
}

.enroll-results {
  max-height: 280px;
  overflow-y: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  padding: 8px;
  background: var(--color-surface-2);
}

.enroll-loading,
.enroll-empty {
  padding: 24px;
  text-align: center;
  color: var(--color-text-2);
  font-size: 0.84rem;
}

.enroll-list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.enroll-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 14px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  transition: border-color 0.15s ease;
}

.enroll-item:hover {
  border-color: var(--color-accent);
}

.enroll-item__info {
  display: flex;
  flex-direction: column;
}

.enroll-item__info strong {
  font-size: 0.88rem;
  color: var(--color-text);
}

.enroll-item__info small {
  font-size: 0.76rem;
  color: var(--color-text-2);
}

.modal-notice {
  font-size: 0.82rem;
  color: var(--color-text-2);
  background: var(--color-surface-2);
  padding: 10px 14px;
  border-radius: var(--radius-sm);
  border-left: 3px solid var(--color-accent);
  margin-top: 8px;
}

/* Enrollment Code Card */
.enrollment-code-card {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 20px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: 20px 24px;
  margin-bottom: 24px;
  flex-wrap: wrap;
  box-shadow: var(--shadow-sm);
}

.enrollment-code-card__info {
  display: flex;
  flex-direction: column;
  gap: 8px;
  flex: 1;
  min-width: 280px;
}

.enrollment-code-card__header {
  display: flex;
  align-items: center;
  gap: 12px;
}

.enrollment-code-card__header h3 {
  margin: 0;
  font-size: 1.05rem;
  color: var(--color-text);
}

.enrollment-code-card__desc {
  margin: 0;
  font-size: 0.86rem;
  color: var(--color-text-2);
  line-height: 1.4;
}

.enrollment-code-display {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  margin-top: 4px;
}

.code-value {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 1.35rem;
  font-weight: 750;
  letter-spacing: 0.08em;
  color: var(--color-accent);
  background: var(--color-accent-soft);
  padding: 6px 16px;
  border: 1.5px dashed var(--color-accent);
  border-radius: var(--radius-sm);
  user-select: all;
}

.enrollment-code-card__actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.status-chip--inactive {
  background: var(--color-surface-2);
  color: var(--color-text-2);
}

.process-options-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 14px 0 8px;
}

.process-option {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px 16px;
  border: 1.5px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  cursor: pointer;
  transition: border-color 0.15s ease, background-color 0.15s ease;
}

.process-option:hover {
  background: var(--color-surface-2);
  border-color: var(--color-accent);
}

.process-option--selected {
  border-color: var(--color-accent);
  background: var(--color-accent-soft);
}

.process-option input[type="radio"] {
  width: auto;
  margin-top: 3px;
  cursor: pointer;
}

.process-option__content strong {
  display: block;
  font-size: 0.88rem;
  color: var(--color-text);
  margin-bottom: 3px;
}

.process-option__content p {
  margin: 0;
  font-size: 0.78rem;
  color: var(--color-text-2);
  line-height: 1.4;
}

@media (max-width: 768px) {
  .course-hero {
    flex-direction: column;
  }
  .course-hero__meta {
    align-items: flex-start;
  }
  .meta-item {
    align-items: flex-start;
  }
  .course-tabs {
    overflow-x: auto;
  }
  .info-row {
    grid-template-columns: 1fr;
    gap: 4px;
  }
}
</style>
