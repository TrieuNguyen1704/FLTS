<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppBreadcrumb from '../components/AppBreadcrumb.vue'
import AppModal from '../components/AppModal.vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import ClassSectionManager from '../components/ClassSectionManager.vue'
import ClassSectionPicker from '../components/ClassSectionPicker.vue'
import BaseInput from '../components/BaseInput.vue'
import FileDropzone from '../components/FileDropzone.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useClassSections } from '../composables/useClassSections'
import { SKIPPED_PAGES_HINT, skippedPagesWarning, useDocumentSettings } from '../composables/useDocumentSettings'
import { classSectionService } from '../services/classSectionService'
import { courseService } from '../services/courseService'
import { documentService } from '../services/documentService'
import { learningObjectService } from '../services/learningObjectService'
import { ragService } from '../services/ragService'
import { backgroundTasks } from '../stores/backgroundTasks'
import { toast } from '../stores/toast'
import { formatDate, formatFileSize } from '../utils/formatters'

const route = useRoute()
const router = useRouter()
// Epic "Lớp học phần" C3: the learning-object and student tabs follow the selected section.
const {
  sections: classSections,
  selectedId: selectedSectionId,
  selected: selectedSection,
  load: loadSections,
  select: selectSection,
} = useClassSections(route.params.id)
const documentSettings = useDocumentSettings()

// Data state
const course = ref(null)
const documents = ref([])
const quizzes = ref([])
const students = ref([])
const availableStudents = ref([])

// Tab state
const validTabs = ['overview', 'class-sections', 'documents', 'learning-objects', 'quizzes', 'students']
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
const sectionObjects = computed(() => selectedSectionId.value == null
  ? quizzes.value
  : quizzes.value.filter((o) => o.class_section_id === selectedSectionId.value))
const quizzesCount = computed(() => sectionObjects.value.filter((o) => o.type === 'quiz').length)
const flashcardsCount = computed(() => sectionObjects.value.filter((o) => o.type === 'flashcard').length)
const mindmapsCount = computed(() => sectionObjects.value.filter((o) => o.type === 'mindmap').length)
const slidesCount = computed(() => sectionObjects.value.filter((o) => o.type === 'slide').length)
const filteredLearningObjects = computed(() => {
  if (learningObjectFilter.value !== 'all') return sectionObjects.value.filter((o) => o.type === learningObjectFilter.value)
  return sectionObjects.value
})
const sectionStudents = computed(() => selectedSectionId.value == null
  ? students.value
  : students.value.filter((s) => s.class_section?.id === selectedSectionId.value))
// Course students of other sections, shown in the add dialog so the lecturer sees why they cannot be added.
const otherSectionStudents = computed(() => {
  const query = studentSearchQuery.value.trim().toLowerCase()
  return students.value.filter((s) => s.class_section?.id !== selectedSectionId.value
    && (!query || s.name.toLowerCase().includes(query) || s.email.toLowerCase().includes(query)))
})
function createRoute(type) {
  return { name: 'learning-objects', params: { courseId: course.value.id }, query: { type, class_section_id: selectedSectionId.value ?? undefined } }
}
async function reloadSections(newSectionId = null) {
  await loadSections()
  if (newSectionId) selectSection(newSectionId)
}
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
const uploadProgress = ref('')
const documentToDelete = ref(null)
// Ticked documents for "Xóa đã chọn"; ids of documents no longer listed are dropped.
const selectedDocumentIds = ref([])
const confirmBulkDelete = ref(false)
const selectedDocuments = computed(() => documents.value.filter((doc) => selectedDocumentIds.value.includes(doc.id)))
// Documents already being processed are left out of a batch "Xử lý".
const selectedProcessable = computed(() => selectedDocuments.value.filter((doc) => doc.processing_status !== 'processing'))
const allDocumentsSelected = computed(() => documents.value.length > 0 && selectedDocuments.value.length === documents.value.length)
watch(documents, (list) => {
  selectedDocumentIds.value = selectedDocumentIds.value.filter((id) => list.some((doc) => doc.id === id))
})
function toggleAllDocuments(checked) {
  selectedDocumentIds.value = checked ? documents.value.map((doc) => doc.id) : []
}
const deleting = ref(false)
// Documents the process dialog acts on: one from a row button, or the ticked ones.
const processTargets = ref([])
const processDialogOpen = computed({
  get: () => processTargets.value.length > 0,
  set: (open) => { if (!open) processTargets.value = [] },
})
const singleProcessTarget = computed(() => (processTargets.value.length === 1 ? processTargets.value[0] : null))
const anyProcessTargetProcessed = computed(() => processTargets.value.some((doc) => doc.processing_status === 'processed'))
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
      loadSections(),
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

// One request per file, in order: a file that fails is reported and the rest still upload.
async function upload(files) {
  uploading.value = true
  const failed = []
  try {
    for (const [index, file] of files.entries()) {
      uploadProgress.value = files.length > 1 ? `Đang tải lên tệp ${index + 1}/${files.length}: ${file.name}` : ''
      try {
        await documentService.upload(course.value.id, file)
      } catch (requestError) {
        failed.push(`${file.name}: ${requestError.message || 'không thể tải lên'}`)
      }
    }
    await loadDocumentsOnly()
  } finally {
    uploading.value = false
    uploadProgress.value = ''
  }
  const uploaded = files.length - failed.length
  if (uploaded) toast.show(files.length === 1 ? 'Tải lên tài liệu thành công. Trạng thái: Chờ xử lý.' : `Đã tải lên ${uploaded}/${files.length} tài liệu. Trạng thái: Chờ xử lý.`)
  if (failed.length) toast.show(`Không tải lên được: ${failed.join('; ')}`, 'error')
}

// One DELETE per document, in order: a failure is reported and the others are still removed.
async function removeSelectedDocuments() {
  const targets = selectedDocuments.value
  deleting.value = true
  const failed = []
  try {
    for (const doc of targets) {
      try {
        await documentService.remove(course.value.id, doc.id)
        documents.value = documents.value.filter((item) => item.id !== doc.id)
      } catch (requestError) {
        failed.push(`${doc.original_name}: ${requestError.message || 'không thể xóa'}`)
      }
    }
  } finally {
    deleting.value = false
    confirmBulkDelete.value = false
  }
  const removed = targets.length - failed.length
  if (removed) toast.show(`Đã xóa ${removed} tài liệu.`)
  if (failed.length) toast.show(`Không xóa được: ${failed.join('; ')}`, 'error')
}

// Processing runs in the queue. The task poller already follows it (every few seconds while a
// task is active), so the list reloads when a document task of this course changes status.
watch(
  () => backgroundTasks.state.tasks
    .filter((task) => task.type === 'document_processing' && task.course_id === course.value?.id)
    .map((task) => `${task.id}:${task.status}`)
    .join(','),
  (current, previous) => {
    if (previous !== undefined && current !== previous) loadDocumentsOnly()
  },
)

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

function openProcessModal(docs) {
  processTargets.value = Array.isArray(docs) ? docs : [docs]
  // Reprocessing an already processed document is usually meant to read the whole file.
  processOption.value = processTargets.value.some((doc) => doc.processing_status === 'processed') ? 'full' : 'demo'
}

function processLabel(doc) {
  if (doc.processing_status === 'failed') return 'Thử xử lý lại'
  return doc.processing_status === 'processed' ? 'Xử lý lại' : 'Xử lý tài liệu'
}

// Queues every target in order; a document that cannot start is reported and the others still queue.
async function confirmProcessDocument() {
  const targets = processTargets.value.filter((doc) => doc.processing_status !== 'processing')
  if (!targets.length) return
  const payload = processOption.value === 'demo' ? { max_pages: 25 } : {}
  const failed = []
  processingDocument.value = true
  try {
    for (const doc of targets) {
      processingIds.value = { ...processingIds.value, [doc.id]: true }
      try {
        await (doc.processing_status === 'failed'
          ? ragService.retryProcessing(course.value.id, doc.id, payload)
          : ragService.startProcessing(course.value.id, doc.id, payload))
        doc.processing_status = 'processing'
      } catch (requestError) {
        failed.push(`${doc.original_name}: ${requestError.message || 'không thể bắt đầu xử lý'}`)
      } finally {
        const next = { ...processingIds.value }
        delete next[doc.id]
        processingIds.value = next
      }
    }
  } finally {
    processingDocument.value = false
  }
  const queued = targets.length - failed.length
  if (queued) {
    const what = queued === 1 ? 'Tài liệu' : `${queued} tài liệu`
    toast.show(processOption.value === 'demo'
      ? `${what} đã được đưa vào hàng đợi xử lý nhanh (25 trang đầu).`
      : `${what} đã được đưa vào hàng đợi xử lý toàn bộ.`)
    backgroundTasks.fetchTasks()
  }
  if (failed.length) toast.show(`Không bắt đầu xử lý được: ${failed.join('; ')}`, 'error')
  if (!failed.length) processTargets.value = []
}

// The browser saves each file separately; one toast for the whole batch.
async function downloadSelectedDocuments() {
  const failed = []
  for (const doc of selectedDocuments.value) {
    try {
      await documentService.download(course.value.id, doc)
    } catch (requestError) {
      failed.push(`${doc.original_name}: ${requestError.message || 'không thể tải về'}`)
    }
  }
  if (failed.length) toast.show(`Không tải về được: ${failed.join('; ')}`, 'error')
  else toast.show(`Đang tải về ${selectedDocuments.value.length} tài liệu...`)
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
    await classSectionService.addStudent(course.value.id, selectedSectionId.value, student.id)
    toast.show(`Đã thêm sinh viên ${student.name} vào ${selectedSection.value?.name}.`)
    availableStudents.value = availableStudents.value.filter((s) => s.id !== student.id)
    await Promise.all([loadStudentsOnly(), loadSections()])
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
    const target = studentToUnenroll.value
    await classSectionService.removeStudent(course.value.id, target.class_section?.id ?? selectedSectionId.value, target.id)
    toast.show(`Đã bớt sinh viên ${target.name} khỏi ${target.class_section?.name || 'lớp'}.`)
    students.value = students.value.filter((s) => s.id !== target.id)
    studentToUnenroll.value = null
    await loadSections()
  } catch (err) {
    toast.show(err.message || 'Không thể hủy ghi danh sinh viên.', 'error')
  } finally {
    unenrolling.value = false
  }
}

async function copyEnrollmentCode() {
  if (!selectedSection.value?.enrollment_code) return
  try {
    await navigator.clipboard.writeText(selectedSection.value.enrollment_code)
    toast.show('Đã sao chép mã ghi danh vào bộ nhớ tạm.')
  } catch {
    toast.show('Không thể sao chép mã vào bộ nhớ tạm.', 'error')
  }
}

async function confirmRegenerateCode() {
  regeneratingCode.value = true
  try {
    await classSectionService.regenerateCode(course.value.id, selectedSectionId.value)
    await loadSections()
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
    const res = await classSectionService.toggleEnrollment(course.value.id, selectedSectionId.value)
    await loadSections()
    toast.show(res.message || 'Đã cập nhật trạng thái tham gia.')
  } catch (err) {
    toast.show(err.message || 'Không thể cập nhật trạng thái ghi danh.', 'error')
  } finally {
    togglingEnrollment.value = false
  }
}

const filteredStudents = computed(() => {
  const query = studentFilter.value.trim().toLowerCase()
  if (!query) return sectionStudents.value
  return sectionStudents.value.filter(
    (s) =>
      s.name.toLowerCase().includes(query) ||
      s.email.toLowerCase().includes(query)
  )
})

onMounted(loadCourse)
</script>

<template>
  <AppBreadcrumb :course-id="route.params.id" :course-name="course?.name" />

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

    <!-- Class section bar: the learning-object and student tabs follow this choice. -->
    <section v-if="classSections.length" class="section-bar" aria-label="Lớp học phần đang chọn">
      <ClassSectionPicker :sections="classSections" :model-value="selectedSectionId" label="Lớp đang chọn" @update:model-value="selectSection" />
      <span class="section-bar__hint">Tab Học liệu và Sinh viên đang hiển thị theo <strong>{{ selectedSection?.name }}</strong>. Tài liệu dùng chung cho mọi lớp.</span>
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
        :class="{ 'course-tab--active': activeTab === 'class-sections' }"
        @click="setTab('class-sections')"
      >
        Lớp học phần
        <span class="tab-badge">{{ classSections.length }}</span>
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
        <span class="tab-badge">{{ sectionObjects.length }}</span>
      </button>
      <button
        class="course-tab"
        :class="{ 'course-tab--active': activeTab === 'students' }"
        @click="setTab('students')"
      >
        Sinh viên
        <span class="tab-badge">{{ sectionStudents.length }}</span>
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

    <!-- TAB: LỚP HỌC PHẦN -->
    <section v-else-if="activeTab === 'class-sections'" class="tab-pane">
      <ClassSectionManager
        :course-id="course.id"
        :sections="classSections"
        :selected-id="selectedSectionId"
        @changed="reloadSections"
        @select="selectSection"
      />
    </section>

    <!-- TAB 2: TÀI LIỆU -->
    <section v-else-if="activeTab === 'documents'" class="tab-pane">
      <header class="section-header">
        <div>
          <h2>Tài liệu giảng dạy</h2>
          <p>Hỗ trợ định dạng PDF, DOC hoặc DOCX dung lượng tối đa {{ documentSettings.max_mb }} MB.</p>
        </div>
        <span class="count-chip">{{ documents.length }} tài liệu</span>
      </header>

      <FileDropzone v-if="!uploading" :max-mb="documentSettings.max_mb" @selected="upload" />
      <AppState
        v-else
        type="loading"
        title="Đang tải lên tài liệu"
        :message="uploadProgress || 'Tệp tin đang được kiểm tra và lưu lại.'"
      />

      <form class="toolbar" @submit.prevent="loadDocumentsOnly">
        <input
          v-model="searchQuery"
          placeholder="Tìm kiếm tài liệu theo tên..."
          aria-label="Tìm kiếm tài liệu"
        />
        <BaseButton type="submit" variant="secondary">Tìm kiếm</BaseButton>
      </form>

      <div v-if="selectedDocuments.length" class="selection-bar" role="toolbar" aria-label="Thao tác với tài liệu đã chọn">
        <strong>Đã chọn {{ selectedDocuments.length }} tài liệu</strong>
        <BaseButton variant="secondary" @click="downloadSelectedDocuments">Tải về</BaseButton>
        <BaseButton
          variant="secondary"
          :disabled="!selectedProcessable.length"
          :title="selectedProcessable.length ? '' : 'Các tài liệu đã chọn đang được xử lý'"
          @click="openProcessModal(selectedProcessable)"
        >
          Xử lý / Xử lý lại ({{ selectedProcessable.length }})
        </BaseButton>
        <BaseButton variant="danger-ghost" @click="confirmBulkDelete = true">Xóa</BaseButton>
        <button type="button" class="link-button" @click="toggleAllDocuments(false)">Bỏ chọn</button>
      </div>

      <div v-if="documents.length" class="document-table-wrap">
        <table class="document-table">
          <thead>
            <tr>
              <th class="select-cell">
                <input
                  type="checkbox"
                  :checked="allDocumentsSelected"
                  :indeterminate="selectedDocuments.length > 0 && !allDocumentsSelected"
                  aria-label="Chọn tất cả tài liệu"
                  @change="toggleAllDocuments($event.target.checked)"
                />
              </th>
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
              <td class="select-cell">
                <input v-model="selectedDocumentIds" type="checkbox" :value="doc.id" :aria-label="`Chọn ${doc.original_name}`" />
              </td>
              <td>
                <strong>{{ doc.original_name }}</strong>
                <small>{{ doc.mime_type }}<template v-if="doc.extraction_summary"> · {{ doc.extraction_summary.extracted_pages }} trang · {{ doc.extraction_summary.chunk_count }} đoạn</template></small>
                <small v-if="skippedPagesWarning(doc.extraction_summary)" class="document-warning" role="note" :title="SKIPPED_PAGES_HINT">
                  {{ skippedPagesWarning(doc.extraction_summary) }}
                </small>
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
                  {{ processLabel(doc) }}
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
          <h2>Học liệu của {{ selectedSection?.name || 'khóa học' }}</h2>
          <p>Quiz, Flashcard, Mindmap và Slide của lớp đang chọn. Sinh viên chỉ thấy học liệu đã xuất bản của lớp mình.</p>
        </div>
        <div class="header-action-group">
          <RouterLink
            class="button button--secondary"
            :to="createRoute('flashcard')"
          >
            + Tạo Flashcard
          </RouterLink>
          <RouterLink
            class="button"
            :to="createRoute('quiz')"
          >
            + Tạo Quiz
          </RouterLink>
          <RouterLink class="button button--secondary" :to="createRoute('mindmap')">+ Tạo Mindmap</RouterLink>
          <RouterLink class="button button--secondary" :to="createRoute('slide')">+ Tạo Slide</RouterLink>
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
            <h3>Mã tham gia {{ selectedSection?.name }}</h3>
            <span
              class="status-chip"
              :class="selectedSection?.is_enrollment_open ? 'status-chip--active' : 'status-chip--inactive'"
            >
              {{ selectedSection?.is_enrollment_open ? 'Đang mở tham gia' : 'Đã đóng tham gia' }}
            </span>
          </div>
          <p class="enrollment-code-card__desc">
            Sinh viên nhập mã này sẽ vào đúng {{ selectedSection?.name }}. Mỗi lớp có mã riêng; một sinh viên chỉ thuộc một lớp trong khóa học.
          </p>
          <div class="enrollment-code-display">
            <span class="code-value">{{ selectedSection?.enrollment_code || '—' }}</span>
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
            {{ selectedSection?.is_enrollment_open ? 'Tạm đóng tham gia' : 'Mở lại tham gia' }}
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
          <h2>Sinh viên {{ selectedSection?.name }}</h2>
          <p>Sinh viên của lớp đang chọn. Họ chỉ thấy học liệu đã xuất bản của lớp này.</p>
        </div>
        <BaseButton @click="openEnrollModal">+ Thêm sinh viên vào lớp</BaseButton>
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
                <RouterLink class="student-link" :to="{ name: 'profile', params: { id: student.id } }"><strong>{{ student.name }}</strong></RouterLink>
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
                  Bớt khỏi lớp
                </BaseButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <AppState
        v-else
        :title="`${selectedSection?.name || 'Lớp'} chưa có sinh viên`"
        message="Thêm sinh viên vào lớp, hoặc gửi mã tham gia của lớp để sinh viên tự vào."
        action-label="Ghi danh sinh viên"
        @action="openEnrollModal"
      />
    </section>
  </template>

  <!-- MODAL: XÓA NHIỀU TÀI LIỆU -->
  <AppModal
    v-model="confirmBulkDelete"
    title="Xác nhận xóa tài liệu"
    :confirm-label="`Xóa ${selectedDocuments.length} tài liệu`"
    :danger="true"
    :loading="deleting"
    @confirm="removeSelectedDocuments"
  >
    <p>Bạn có chắc chắn muốn xóa {{ selectedDocuments.length }} tài liệu sau? Tệp và nội dung đã đọc từ các tệp này sẽ bị xóa.</p>
    <ul class="bulk-delete-list">
      <li v-for="doc in selectedDocuments" :key="doc.id">{{ doc.original_name }}</li>
    </ul>
  </AppModal>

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
    v-model="processDialogOpen"
    :title="singleProcessTarget
      ? (singleProcessTarget.processing_status === 'processed' ? 'Xử lý lại tài liệu' : 'Tùy chọn xử lý RAG tài liệu')
      : `Xử lý ${processTargets.length} tài liệu`"
    :confirm-label="singleProcessTarget?.processing_status === 'processed' ? 'Xử lý lại' : 'Bắt đầu xử lý'"
    :loading="processingDocument"
    @confirm="confirmProcessDocument"
  >
    <p>
      <template v-if="singleProcessTarget">Chọn chế độ xử lý ngữ cảnh cho tài liệu <strong>{{ singleProcessTarget.original_name }}</strong>:</template>
      <template v-else>Chọn chế độ xử lý cho {{ processTargets.length }} tài liệu. Tài liệu đã xử lý sẽ được xử lý lại.</template>
    </p>
    <ul v-if="!singleProcessTarget" class="bulk-delete-list">
      <li v-for="doc in processTargets" :key="doc.id">{{ doc.original_name }}</li>
    </ul>
    <p v-if="anyProcessTargetProcessed" class="reprocess-note">
      {{ singleProcessTarget ? 'Tài liệu này đã được xử lý.' : 'Có tài liệu đã được xử lý.' }} Xử lý lại sẽ đọc lại tệp và tạo lại toàn bộ đoạn nội dung cùng tóm tắt mục. Học liệu đã tạo vẫn giữ nguyên
      nội dung và trích dẫn. Trong lúc xử lý, chưa thể dùng tài liệu này để tạo học liệu mới.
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
    :title="`Thêm sinh viên vào ${selectedSection?.name || 'lớp'}`"
    :hide-confirm="true"
    cancel-label="Đóng"
  >
    <div class="enroll-modal">
      <p class="enroll-modal__desc">
        Tìm sinh viên có tài khoản đang hoạt động và chưa thuộc lớp nào của khóa học.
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
              Thêm vào lớp
            </BaseButton>
          </li>
        </ul>
        <div v-if="otherSectionStudents.length" class="enroll-other">
          <p class="enroll-other__title">Đã thuộc lớp khác của khóa học</p>
          <ul class="enroll-list">
            <li v-for="student in otherSectionStudents" :key="`other-${student.id}`" class="enroll-item enroll-item--disabled">
              <div class="enroll-item__info">
                <strong>{{ student.name }}</strong>
                <small>{{ student.email }} · Đang ở {{ student.class_section?.name || 'lớp khác' }}</small>
              </div>
              <span class="count-chip">Không thể thêm</span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </AppModal>

  <!-- MODAL: HỦY GHI DANH SINH VIÊN -->
  <AppModal
    v-model="studentToUnenroll"
    title="Bớt sinh viên khỏi lớp"
    confirm-label="Bớt khỏi lớp"
    :danger="true"
    :loading="unenrolling"
    @confirm="confirmUnenroll"
  >
    <p>
      Bớt sinh viên <strong>{{ studentToUnenroll?.name }}</strong> ({{ studentToUnenroll?.email }}) khỏi {{ studentToUnenroll?.class_section?.name || 'lớp' }}? Sinh viên sẽ mất quyền truy cập khóa học.
    </p>
    <p class="modal-notice">
      Lưu ý: Toàn bộ lịch sử làm bài kiểm tra và điểm số của sinh viên này trong khóa học vẫn được bảo lưu an toàn trong hệ thống.
    </p>
  </AppModal>

  <!-- MODAL: XÁC NHẬN ĐỔI MÃ GHI DANH -->
  <AppModal
    v-model="showRegenerateConfirm"
    title="Xác nhận đổi mã tham gia"
    confirm-label="Đổi mã mới"
    :danger="true"
    :loading="regeneratingCode"
    @confirm="confirmRegenerateCode"
  >
    <p>
      Bạn có chắc chắn muốn tạo mã tham gia mới cho <strong>{{ selectedSection?.name }}</strong>?
    </p>
    <p class="modal-notice">
      Lưu ý: Mã cũ (<code>{{ selectedSection?.enrollment_code }}</code>) sẽ hết hiệu lực ngay lập tức. Những sinh viên đã ghi danh trước đó vẫn được giữ nguyên quyền truy cập khóa học bình thường.
    </p>
  </AppModal>
</template>

<style scoped>
/* Back link, tabs and tab badges use the shared styles in main.css. */
.section-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2) 16px;
  margin: 16px 0 4px;
  padding: 12px 16px;
  border: 1px solid var(--color-accent-border);
  border-radius: var(--radius-md);
  background: var(--color-accent-subtle);
}
.section-bar__hint { color: var(--color-text-2); font-size: 0.85rem; }
.enroll-other { margin-top: 16px; }
.student-link { color: inherit; text-decoration: none; }
.student-link:hover, .student-link:focus-visible { color: var(--color-accent); text-decoration: underline; }
.select-cell { width: 36px; }
.selection-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: -8px 0 16px; padding: 10px 14px; border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); background: var(--color-surface-2, var(--color-surface)); }
.selection-bar strong { margin-right: auto; }
.select-cell input { width: 16px; height: 16px; cursor: pointer; }
.bulk-delete-list { max-height: 220px; overflow: auto; margin: 8px 0 0; padding-left: 20px; }
.document-warning { display: block; margin-top: 4px; color: var(--color-warning); font-weight: 600; }
.enroll-other__title { margin: 0 0 8px; color: var(--color-text-3); font-size: 0.8rem; font-weight: 700; text-transform: uppercase; }
.enroll-item--disabled { opacity: 0.7; }
.course-hero {
  align-items: flex-start;
}

.course-hero__info {
  flex: 1;
  min-width: 0;
}

.course-hero__desc {
  max-width: 680px;
  margin: 0;
  color: var(--color-text-2);
  font-size: 0.9375rem;
  line-height: 1.6;
}

.course-hero__meta {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  min-width: 220px;
  align-items: flex-end;
}

.meta-item {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  color: var(--color-text-3);
  font-size: 0.8125rem;
}

.meta-item strong {
  color: var(--color-text);
  font-size: 0.9375rem;
}

.course-hero__buttons {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--space-2);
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

.reprocess-note {
  margin: 0 0 12px;
  border-left: 3px solid var(--color-accent);
  padding: 8px 12px;
  background: var(--color-accent-soft);
  color: var(--color-text);
  font-size: 0.875rem;
  line-height: 1.5;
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
