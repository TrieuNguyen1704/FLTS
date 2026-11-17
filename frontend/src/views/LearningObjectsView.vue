<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppBreadcrumb from '../components/AppBreadcrumb.vue'
import AppModal from '../components/AppModal.vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import BaseInput from '../components/BaseInput.vue'
import ClassSectionPicker from '../components/ClassSectionPicker.vue'
import { useClassSections } from '../composables/useClassSections'
import { SKIPPED_PAGES_HINT, skippedPagesWarning } from '../composables/useDocumentSettings'
import { courseService } from '../services/courseService'
import { documentService } from '../services/documentService'
import { learningObjectService } from '../services/learningObjectService'
import { calendarService } from '../services/calendarService'
import { backgroundTasks } from '../stores/backgroundTasks'
import { toast } from '../stores/toast'
import { createRequestId } from '../utils/uuid'

const route = useRoute()
const router = useRouter()
// New learning objects are created for the selected class section; the list follows it too.
const {
  sections: classSections,
  selectedId: selectedSectionId,
  selected: selectedSection,
  load: loadSections,
  select: selectSection,
} = useClassSections(route.params.courseId)
const course = ref(null)
const documents = ref([])
const objects = ref([])
const supportedTypes = ['quiz', 'flashcard', 'mindmap', 'slide']
const activeType = ref(supportedTypes.includes(route.query.type) ? route.query.type : 'quiz')
const loading = ref(true)
const submitting = ref(false)
const retryingId = ref(null)
const objectToDelete = ref(null)
const deleting = ref(false)
const error = ref('')
const activeObjectId = ref(null)
const sourcePreview = ref(null)
const sourcePreviewLoading = ref(false)
const sourcePreviewError = ref('')
const verifiedPreviewFingerprint = ref('')
let pollTimer = null

const quizForm = reactive({ title: '', topic: '', difficulty: 'medium', question_count: 5, source_scope: 'balanced', scope_mode: 'topic', top_k: 8, passing_score: 60, time_limit_minutes: null, document_ids: [], section_ids: [] })
const flashcardForm = reactive({ title: '', topic: '', difficulty: 'medium', card_count: 8, source_scope: 'balanced', scope_mode: 'topic', top_k: 10, max_pages: 5, document_ids: [], section_ids: [] })
const mindmapForm = reactive({ title: '', topic: '', difficulty: 'medium', depth: 3, source_scope: 'balanced', scope_mode: 'topic', target_node_count: 30, top_k: 10, max_pages: 5, document_ids: [], section_ids: [] })
const slideForm = reactive({ title: '', topic: '', difficulty: 'medium', slide_count: 6, source_scope: 'balanced', scope_mode: 'topic', top_k: 10, max_pages: 5, document_ids: [], section_ids: [] })
const forms = { quiz: quizForm, flashcard: flashcardForm, mindmap: mindmapForm, slide: slideForm }
const activeForm = computed(() => forms[activeType.value])
const processedDocuments = computed(() => documents.value.filter((document) => document.processing_status === 'processed'))
const visibleObjects = computed(() => objects.value.filter((object) => object.type === activeType.value
  && (selectedSectionId.value == null || object.class_section_id === selectedSectionId.value)))
const hasPendingGeneration = computed(() => objects.value.some((object) => ['queued', 'generating'].includes(object.generation?.status)))

const sourceScopeOptions = [
  {
    value: 'focused',
    label: 'Tập trung',
    description: 'Phù hợp khi chủ đề hẹp và cần tạo nhanh từ một phần tài liệu.',
    topK: 6,
    quizTopK: 5,
    maxPages: 3,
  },
  {
    value: 'balanced',
    label: 'Cân bằng',
    description: 'Mức đề xuất cho đa số bài học, cân bằng độ phủ và thời gian xử lý.',
    topK: 10,
    quizTopK: 8,
    maxPages: 5,
  },
  {
    value: 'broad',
    label: 'Mở rộng',
    description: 'Đọc nhiều ngữ cảnh hơn; phù hợp chủ đề rộng nhưng xử lý lâu hơn.',
    topK: 15,
    quizTopK: 15,
    maxPages: 10,
  },
]

const generationSettings = {
  quiz: {
    difficultyLabel: 'Mức độ tư duy',
    difficultyOptions: [
      { value: 'easy', label: 'Nhận biết', description: 'Ưu tiên ghi nhớ khái niệm, thuật ngữ và dữ kiện trực tiếp.' },
      { value: 'medium', label: 'Thông hiểu & vận dụng', description: 'Kết hợp giải thích khái niệm và áp dụng vào tình huống quen thuộc.' },
      { value: 'hard', label: 'Phân tích', description: 'Yêu cầu so sánh, suy luận hoặc vận dụng nhiều bước từ nguồn.' },
    ],
    outputKey: 'question_count',
    outputLabel: 'câu hỏi',
    scopeCaps: { focused: 6, balanced: 12, broad: 20 },
  },
  flashcard: {
    difficultyLabel: 'Mức độ ghi nhớ',
    difficultyOptions: [
      { value: 'easy', label: 'Cơ bản', description: 'Thuật ngữ và định nghĩa ngắn, phù hợp lần học đầu.' },
      { value: 'medium', label: 'Tiêu chuẩn', description: 'Kết hợp khái niệm, giải thích và mối liên hệ quan trọng.' },
      { value: 'hard', label: 'Chuyên sâu', description: 'Nội dung chi tiết hơn, cần liên hệ hoặc suy luận khi nhớ lại.' },
    ],
    outputKey: 'card_count',
    outputLabel: 'thẻ',
    scopeCaps: { focused: 8, balanced: 12, broad: 15 },
  },
  mindmap: {
    difficultyLabel: 'Mức độ chi tiết',
    difficultyOptions: [
      { value: 'easy', label: 'Tổng quan', description: 'Chỉ giữ các nhóm kiến thức và ý chính dễ quan sát.' },
      { value: 'medium', label: 'Tiêu chuẩn', description: 'Thể hiện ý chính cùng các nhánh giải thích cần thiết.' },
      { value: 'hard', label: 'Chuyên sâu', description: 'Mở rộng thêm khái niệm con và quan hệ chi tiết giữa các ý.' },
    ],
    outputKey: 'depth',
    outputLabel: 'tầng sơ đồ',
    scopeCaps: { focused: 2, balanced: 3, broad: 4 },
  },
  slide: {
    difficultyLabel: 'Mức độ bài giảng',
    difficultyOptions: [
      { value: 'easy', label: 'Nhập môn', description: 'Trình bày nền tảng, ít thuật ngữ và ưu tiên ví dụ dễ hiểu.' },
      { value: 'medium', label: 'Trung cấp', description: 'Cân bằng lý thuyết, giải thích và ví dụ minh họa.' },
      { value: 'hard', label: 'Nâng cao', description: 'Nội dung cô đọng hơn, nhấn mạnh quan hệ và phân tích chuyên sâu.' },
    ],
    outputKey: 'slide_count',
    outputLabel: 'slide',
    scopeCaps: { focused: 6, balanced: 8, broad: 10 },
  },
}

const activeSettings = computed(() => generationSettings[activeType.value])
const isWholeDocument = computed(() => activeForm.value.scope_mode === 'whole_document')
const activeScope = computed(() => sourceScopeOptions.find((scope) => scope.value === activeForm.value.source_scope) || sourceScopeOptions[1])
const activeOutputMax = computed(() => isWholeDocument.value
  ? (activeType.value === 'mindmap' ? 5 : activeSettings.value.scopeCaps.broad)
  : activeSettings.value.scopeCaps[activeForm.value.source_scope])
const activeDifficulty = computed(() => activeSettings.value.difficultyOptions.find((option) => option.value === activeForm.value.difficulty))
const selectedDocumentCount = computed(() => activeForm.value.document_ids.length)
// Whole-document mode can be limited to chapters of the selected documents; none ticked = whole documents.
function scopeSectionIds(form) {
  if (form.scope_mode !== 'whole_document') return []
  const selected = processedDocuments.value.filter((document) => form.document_ids.map(Number).includes(document.id))
  const allowed = new Set(selected.flatMap((document) => (document.chapters || []).map((chapter) => chapter.id)))
  return form.section_ids.map(Number).filter((id) => allowed.has(id)).sort((left, right) => left - right)
}
const sourceSelectionSummary = computed(() => selectedDocumentCount.value
  ? `${selectedDocumentCount.value} tài liệu được chọn`
  : `Toàn bộ ${processedDocuments.value.length} tài liệu đã xử lý`)
const outputSummary = computed(() => `${activeForm.value[activeSettings.value.outputKey]} ${activeSettings.value.outputLabel}`)
const scopeSummary = computed(() => isWholeDocument.value
  ? (activeType.value === 'mindmap' ? `Toàn tài liệu · khoảng ${mindmapForm.target_node_count} nút` : 'Toàn tài liệu · tổng hợp phân cấp')
  : `${activeScope.value.label}${isSourceScopeCustomized.value ? ' · đã tùy chỉnh' : ''}`)
const previewFingerprint = computed(() => JSON.stringify({
  type: activeType.value,
  topic: activeForm.value.topic.trim(),
  requested_count: Number(activeForm.value[activeSettings.value.outputKey]),
  document_ids: activeForm.value.document_ids.map(Number).sort((left, right) => left - right),
  top_k: Number(activeForm.value.top_k),
  max_pages: 'max_pages' in activeForm.value ? Number(activeForm.value.max_pages) : null,
  scope_mode: activeForm.value.scope_mode,
  section_ids: scopeSectionIds(activeForm.value),
  target_node_count: activeType.value === 'mindmap' ? Number(mindmapForm.target_node_count) : null,
}))
const hasCurrentSourcePreview = computed(() => Boolean(sourcePreview.value)
  && verifiedPreviewFingerprint.value === previewFingerprint.value)
const canGenerateFromPreview = computed(() => hasCurrentSourcePreview.value
  && sourcePreview.value.assessment !== 'insufficient')
const isSourceScopeCustomized = computed(() => {
  const form = activeForm.value
  const scope = activeScope.value
  const expectedTopK = activeType.value === 'quiz' ? scope.quizTopK : scope.topK
  return Number(form.top_k) !== expectedTopK || ('max_pages' in form && Number(form.max_pages) !== scope.maxPages)
})

function setSourceScope(scopeValue) {
  const form = activeForm.value
  const scope = sourceScopeOptions.find((option) => option.value === scopeValue)
  if (!scope) return

  form.source_scope = scopeValue
  form.top_k = activeType.value === 'quiz' ? scope.quizTopK : scope.topK
  if ('max_pages' in form) form.max_pages = scope.maxPages

  const outputKey = activeSettings.value.outputKey
  const maximum = activeSettings.value.scopeCaps[scopeValue]
  if (Number(form[outputKey]) > maximum) form[outputKey] = maximum
}

function clampActiveOutput() {
  const form = activeForm.value
  const outputKey = activeSettings.value.outputKey
  if (Number(form[outputKey]) > activeOutputMax.value) form[outputKey] = activeOutputMax.value
}

function switchType(type) {
  activeType.value = type
  router.replace({ query: { ...route.query, type } })
}

watch(
  () => route.query.type,
  (newType) => {
    if (newType && supportedTypes.includes(newType) && newType !== activeType.value) {
      activeType.value = newType
    }
  }
)

watch(previewFingerprint, (currentFingerprint) => {
  if (verifiedPreviewFingerprint.value && verifiedPreviewFingerprint.value !== currentFingerprint) {
    sourcePreview.value = null
    sourcePreviewError.value = ''
    verifiedPreviewFingerprint.value = ''
  }
})

function canOpenEditor(object) {
  const genStatus = object.generation?.status
  if (genStatus === 'queued' || genStatus === 'generating' || genStatus === 'failed') return false
  return true
}

function typeLabel(type) { return ({ quiz: 'Quiz', flashcard: 'Flashcard', mindmap: 'Mindmap', slide: 'Slide' })[type] || 'Học liệu' }
function editorRoute(object) {
  const names = { quiz: 'quiz-editor', flashcard: 'flashcard-editor', mindmap: 'mindmap-editor', slide: 'slide-editor' }
  return { name: names[object.type], params: { courseId: course.value.id, objectId: object.id } }
}
function generationLabel(object) {
  const status = object.generation?.status
  if (status === 'queued') return 'Đang chờ xử lý'
  if (status === 'generating') return `Đang tạo ${typeLabel(object.type)}`
  if (status === 'failed') return 'Tạo học liệu thất bại'
  if (object.status === 'published') return 'Đã xuất bản'
  if (object.status === 'archived') return 'Đã lưu trữ'
  return 'Bản nháp'
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [courseResult, objectResult, documentResult] = await Promise.all([
      courseService.get(route.params.courseId),
      learningObjectService.list(route.params.courseId),
      documentService.list(route.params.courseId),
      loadSections(),
    ])
    // A link from the course page or the task center names the section to open.
    if (route.query.class_section_id) selectSection(Number(route.query.class_section_id))
    course.value = courseResult.course
    objects.value = objectResult.learning_objects || []
    documents.value = documentResult.documents || []
    prefillFromSession()
  } catch (requestError) { error.value = requestError.message || 'Không thể tải thư viện học liệu.' }
  finally { loading.value = false }
}

async function pollPending() {
  const pending = objects.value.filter((object) => ['queued', 'generating'].includes(object.generation?.status))
  if (!pending.length) return
  await Promise.all(pending.map(async (object) => {
    try {
      const result = await learningObjectService.get(route.params.courseId, object.id)
      const updated = result.learning_object
      const index = objects.value.findIndex((item) => item.id === object.id)
      if (index !== -1) objects.value[index] = updated
      if (updated.generation?.status === 'completed' && activeObjectId.value === object.id) {
        activeObjectId.value = null
        toast.show(`${typeLabel(updated.type)} đã được tạo. Hãy kiểm tra nội dung trước khi xuất bản.`)
        await router.push(editorRoute(updated))
      } else if (updated.generation?.status === 'failed' && activeObjectId.value === object.id) {
        activeObjectId.value = null
        toast.show(updated.generation.error_message || 'Không thể tạo học liệu.', 'error')
      }
    } catch { /* Polling retries on the next interval. */ }
  }))
}

function generationPayload(form, type) {
  const common = {
    title: form.title.trim() || null,
    topic: form.topic.trim(),
    difficulty: form.difficulty,
    top_k: Number(form.top_k),
    document_ids: form.document_ids.map(Number),
    request_id: createRequestId(),
    scope_mode: form.scope_mode,
    section_ids: scopeSectionIds(form),
    class_section_id: selectedSectionId.value,
  }
  if (type === 'flashcard') return { ...common, card_count: Number(form.card_count), max_pages: Number(form.max_pages) }
  if (type === 'mindmap') return {
    ...common,
    depth: Number(form.depth),
    max_pages: Number(form.max_pages),
    scope_mode: form.scope_mode,
    target_node_count: Number(form.target_node_count),
  }
  if (type === 'slide') return { ...common, slide_count: Number(form.slide_count), max_pages: Number(form.max_pages) }
  return { ...common, question_count: Number(form.question_count), passing_score: Number(form.passing_score), time_limit_minutes: form.time_limit_minutes ? Number(form.time_limit_minutes) : null }
}

function sourcePreviewPayload() {
  const form = activeForm.value
  return {
    topic: form.topic.trim(),
    learning_object_type: activeType.value,
    requested_count: Number(form[activeSettings.value.outputKey]),
    document_ids: form.document_ids.map(Number),
    top_k: Number(form.top_k),
    max_pages: 'max_pages' in form ? Number(form.max_pages) : null,
    scope_mode: form.scope_mode,
    section_ids: scopeSectionIds(form),
  }
}

async function checkSources() {
  const form = activeForm.value
  sourcePreviewError.value = ''
  error.value = ''
  if (isWholeDocument.value && !form.document_ids.length) {
    sourcePreviewError.value = 'Hãy chọn ít nhất một tài liệu đã xử lý để kiểm tra phạm vi toàn tài liệu.'
    return
  }
  if (form.topic.trim().length < 3) {
    sourcePreviewError.value = 'Hãy nhập chủ đề có ít nhất 3 ký tự trước khi kiểm tra nguồn.'
    return
  }

  sourcePreviewLoading.value = true
  const requestedFingerprint = previewFingerprint.value
  try {
    const result = await learningObjectService.previewSources(route.params.courseId, sourcePreviewPayload())
    if (requestedFingerprint !== previewFingerprint.value) return
    sourcePreview.value = result
    verifiedPreviewFingerprint.value = requestedFingerprint
  } catch (requestError) {
    if (requestedFingerprint !== previewFingerprint.value) return
    sourcePreview.value = null
    verifiedPreviewFingerprint.value = ''
    sourcePreviewError.value = requestError.message || 'Không thể kiểm tra nguồn lúc này.'
  } finally {
    sourcePreviewLoading.value = false
  }
}

function applySuggestedOutput() {
  if (!sourcePreview.value?.suggested_max_output) return
  activeForm.value[activeSettings.value.outputKey] = sourcePreview.value.suggested_max_output
}

function topicSupportLabel(value) {
  return ({ full: 'Có', partial: 'Một phần', none: 'Không có' })[value] || 'Chưa đánh giá'
}

function relevanceLabel(relevance) {
  return ({ high: 'Phù hợp cao', medium: 'Phù hợp khá', low: 'Phù hợp thấp' })[relevance] || 'Chưa đánh giá'
}

// Hierarchical chunking: each source excerpt belongs to one section of the document outline.
function sectionLabel(match) {
  const path = Array.isArray(match.heading_path) ? match.heading_path.filter(Boolean) : []
  return path.length ? path.join(' › ') : (match.section_title || '')
}

async function generate() {
  const form = activeForm.value
  error.value = ''
  if (isWholeDocument.value && !form.document_ids.length) {
    error.value = 'Hãy chọn ít nhất một tài liệu đã xử lý để tổng hợp học liệu toàn tài liệu.'
    return
  }
  if (form.topic.trim().length < 3) { error.value = 'Chủ đề cần có ít nhất 3 ký tự.'; return }
  const outputKey = activeSettings.value.outputKey
  if (Number(form[outputKey]) > activeOutputMax.value) {
    error.value = `Phạm vi ${activeScope.value.label.toLowerCase()} hỗ trợ tối đa ${activeOutputMax.value} ${activeSettings.value.outputLabel}. Hãy giảm số lượng hoặc chọn phạm vi rộng hơn.`
    return
  }
  if (!hasCurrentSourcePreview.value) {
    error.value = 'Hãy kiểm tra nguồn với cấu hình hiện tại trước khi tạo học liệu.'
    return
  }
  if (!canGenerateFromPreview.value) {
    error.value = sourcePreview.value?.topic_supported === 'none'
      ? 'Chủ đề không nằm trong tài liệu nguồn đã chọn. Hãy nhập chủ đề thuộc nội dung tài liệu rồi kiểm tra lại.'
      : 'Nguồn hiện tại chưa đủ liên quan. Hãy điều chỉnh chủ đề hoặc tài liệu rồi kiểm tra lại.'
    return
  }
  submitting.value = true
  try {
    const payload = generationPayload(form, activeType.value)
    const generators = {
      quiz: learningObjectService.generateQuiz,
      flashcard: learningObjectService.generateFlashcards,
      mindmap: learningObjectService.generateMindmap,
      slide: learningObjectService.generateSlides,
    }
    const result = await generators[activeType.value](route.params.courseId, payload)
    activeObjectId.value = result.learning_object.id
    objects.value.unshift(result.learning_object)
    toast.show(`Yêu cầu tạo ${typeLabel(activeType.value)} đã được đưa vào hàng đợi. Bạn có thể chuyển trang trong khi hệ thống xử lý.`)
    if (sessionContext.value) {
      try {
        await calendarService.attach(route.params.courseId, sessionContext.value.id, result.learning_object.id)
        toast.show(`Đã gắn học liệu vào buổi "${sessionContext.value.title}". Nhớ xuất bản để sinh viên chuẩn bị trước buổi học.`)
      } catch (attachError) {
        toast.show(attachError.message || 'Không gắn được học liệu vào buổi học.', 'error')
      }
    }
    backgroundTasks.fetchTasks()
  } catch (requestError) { error.value = requestError.message || 'Không thể gửi yêu cầu tạo học liệu.' }
  finally { submitting.value = false }
}

// Opened from the calendar: fill topic and chapters of the session; new material is attached to it.
const sessionContext = computed(() => (route.query.session_id ? {
  id: Number(route.query.session_id),
  title: String(route.query.session_title || ''),
  date: String(route.query.session_date || ''),
} : null))

function prefillFromSession() {
  if (!sessionContext.value) return
  const documentIds = String(route.query.chapter_documents || '').split(',').filter(Boolean).map(Number)
  const sectionIds = String(route.query.chapter_sections || '').split(',').filter(Boolean).map(Number)
  for (const form of [quizForm, flashcardForm, mindmapForm, slideForm]) {
    if (!form.topic) form.topic = sessionContext.value.title
    if (documentIds.length) {
      form.scope_mode = 'whole_document'
      form.document_ids = documentIds.filter((id) => processedDocuments.value.some((document) => document.id === id))
      form.section_ids = sectionIds
    }
  }
}

async function retryGeneration(object) {
  retryingId.value = object.id
  try {
    const result = await learningObjectService.retryGeneration(route.params.courseId, object.id)
    const index = objects.value.findIndex((item) => item.id === object.id)
    if (index !== -1) objects.value[index] = result.learning_object
    activeObjectId.value = object.id
    toast.show(`Yêu cầu tạo lại ${typeLabel(object.type)} đã được đưa vào hàng đợi.`)
    backgroundTasks.fetchTasks()
  } catch (requestError) { toast.show(requestError.message || 'Không thể thử lại tác vụ.', 'error') }
  finally { retryingId.value = null }
}

async function removeObject() {
  if (!objectToDelete.value) return
  deleting.value = true
  try {
    const target = objectToDelete.value
    await learningObjectService.delete(route.params.courseId, target.id)
    objects.value = objects.value.filter((item) => item.id !== target.id)
    toast.show(`Đã xóa ${typeLabel(target.type)}.`)
    objectToDelete.value = null
  } catch (requestError) { toast.show(requestError.message || 'Không thể xóa học liệu.', 'error') }
  finally { deleting.value = false }
}

onMounted(async () => { await load(); pollTimer = window.setInterval(pollPending, 3500) })
onBeforeUnmount(() => window.clearInterval(pollTimer))
</script>

<template>
  <AppBreadcrumb :course-id="route.params.courseId" current="Học liệu" />
  <AppState v-if="loading" type="loading" title="Đang tải học liệu" message="Đang lấy tài liệu nguồn và danh sách học liệu." />
  <AppState v-else-if="error && !course" type="error" title="Không thể mở thư viện học liệu" :message="error" action-label="Thử lại" @action="load" />

  <template v-else>
    <section class="page-heading">
      <div><span class="eyebrow eyebrow--keep">{{ course.code }} · BIÊN SOẠN HỌC LIỆU</span><h1>Thư viện học liệu</h1><p>Tạo, kiểm tra và xuất bản nội dung học tập từ tài liệu đã xử lý của khóa học.</p></div>
      <ClassSectionPicker v-if="classSections.length" :sections="classSections" :model-value="selectedSectionId" label="Lớp" @update:model-value="selectSection" />
    </section>
    <p v-if="sessionContext" class="session-banner" role="status">
      Đang chuẩn bị học liệu cho buổi <strong>{{ sessionContext.title }}</strong><template v-if="sessionContext.date"> ({{ sessionContext.date }})</template>.
      Học liệu tạo ở đây sẽ tự gắn vào buổi học; nhớ xuất bản trước giờ học.
      <RouterLink :to="{ name: 'calendar' }">Về lịch dạy</RouterLink>
    </p>

    <div class="learning-tabs" role="tablist" aria-label="Loại học liệu">
      <button :class="{ active: activeType === 'quiz' }" role="tab" @click="switchType('quiz')">Quiz trắc nghiệm</button>
      <button :class="{ active: activeType === 'flashcard' }" role="tab" @click="switchType('flashcard')">Flashcard ôn tập</button>
      <button :class="{ active: activeType === 'mindmap' }" role="tab" @click="switchType('mindmap')">Sơ đồ tư duy</button>
      <button :class="{ active: activeType === 'slide' }" role="tab" @click="switchType('slide')">Slide bài giảng</button>
    </div>

    <section class="learning-panel">
      <header class="section-header"><div><h2>Tạo {{ typeLabel(activeType) }} mới cho {{ selectedSection?.name || 'lớp đang chọn' }}</h2><p>Chọn chủ đề và tài liệu nguồn dùng chung của khóa học. Học liệu thuộc riêng lớp này và được lưu ở trạng thái bản nháp để giảng viên kiểm tra.</p></div></header>
      <form class="generation-form" @submit.prevent="generate">
        <template v-if="activeType === 'quiz'">
          <BaseInput v-model="quizForm.title" label="Tiêu đề (không bắt buộc)" placeholder="Ví dụ: Kiểm tra tuần 1" />
          <BaseInput v-model="quizForm.topic" label="Chủ đề" placeholder="Ví dụ: Ma trận nghịch đảo" required />
          <label class="field"><span class="field__label">{{ activeSettings.difficultyLabel }}</span><select v-model="quizForm.difficulty"><option v-for="option in activeSettings.difficultyOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select><small class="field__hint">{{ activeDifficulty.description }}</small></label>
          <label class="field"><span class="field__label">Số câu hỏi</span><input v-model.number="quizForm.question_count" type="number" min="3" :max="activeOutputMax" @change="clampActiveOutput" /><small class="field__hint">Tối đa {{ activeOutputMax }} câu với phạm vi nguồn đang chọn.</small></label>
          <label class="field"><span class="field__label">Điểm đạt (%)</span><input v-model.number="quizForm.passing_score" type="number" min="0" max="100" /></label>
          <label class="field"><span class="field__label">Thời gian (phút)</span><input v-model.number="quizForm.time_limit_minutes" type="number" min="1" max="480" placeholder="Không giới hạn" /></label>
        </template>
        <template v-else-if="activeType === 'flashcard'">
          <BaseInput v-model="flashcardForm.title" label="Tiêu đề (không bắt buộc)" placeholder="Ví dụ: Khái niệm Đại số tuyến tính" />
          <BaseInput v-model="flashcardForm.topic" label="Chủ đề" placeholder="Ví dụ: Không gian vector và cơ sở" required />
          <label class="field"><span class="field__label">{{ activeSettings.difficultyLabel }}</span><select v-model="flashcardForm.difficulty"><option v-for="option in activeSettings.difficultyOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select><small class="field__hint">{{ activeDifficulty.description }}</small></label>
          <label class="field"><span class="field__label">Số thẻ</span><input v-model.number="flashcardForm.card_count" type="number" min="5" :max="activeOutputMax" @change="clampActiveOutput" /><small class="field__hint">Tối đa {{ activeOutputMax }} thẻ với phạm vi nguồn đang chọn.</small></label>
        </template>
        <template v-else-if="activeType === 'mindmap'">
          <BaseInput v-model="mindmapForm.title" label="Tiêu đề (không bắt buộc)" placeholder="Ví dụ: Sơ đồ Không gian vector" />
          <BaseInput v-model="mindmapForm.topic" label="Chủ đề" placeholder="Ví dụ: Không gian vector và cơ sở" required />
          <label class="field"><span class="field__label">{{ activeSettings.difficultyLabel }}</span><select v-model="mindmapForm.difficulty"><option v-for="option in activeSettings.difficultyOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select><small class="field__hint">{{ activeDifficulty.description }}</small></label>
          <label class="field"><span class="field__label">Độ sâu sơ đồ</span><input v-model.number="mindmapForm.depth" type="number" min="2" :max="activeOutputMax" @change="clampActiveOutput" /><small class="field__hint">Phạm vi hiện tại hỗ trợ tối đa {{ activeOutputMax }} tầng.</small></label>
          <label v-if="mindmapForm.scope_mode === 'whole_document'" class="field"><span class="field__label">Mức độ chi tiết mục tiêu</span><input v-model.number="mindmapForm.target_node_count" type="number" min="10" max="120" /><small class="field__hint">Số nút định hướng; hệ thống ưu tiên đủ chương mục và loại bỏ nội dung trùng lặp.</small></label>
        </template>
        <template v-else>
          <BaseInput v-model="slideForm.title" label="Tiêu đề (không bắt buộc)" placeholder="Ví dụ: Bài giảng Không gian vector" />
          <BaseInput v-model="slideForm.topic" label="Chủ đề" placeholder="Ví dụ: Không gian vector và cơ sở" required />
          <label class="field"><span class="field__label">{{ activeSettings.difficultyLabel }}</span><select v-model="slideForm.difficulty"><option v-for="option in activeSettings.difficultyOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select><small class="field__hint">{{ activeDifficulty.description }}</small></label>
          <label class="field"><span class="field__label">Số slide</span><input v-model.number="slideForm.slide_count" type="number" min="5" :max="activeOutputMax" @change="clampActiveOutput" /><small class="field__hint">Tối đa {{ activeOutputMax }} slide với phạm vi nguồn đang chọn.</small></label>
        </template>

        <fieldset class="mindmap-mode">
          <legend>Phạm vi tổng hợp</legend>
          <label :class="{ active: activeForm.scope_mode === 'topic' }">
            <input v-model="activeForm.scope_mode" type="radio" value="topic" />
            <span><strong>Theo chủ đề</strong><small>Truy xuất các đoạn liên quan nhất để tạo học liệu tập trung vào yêu cầu đã nhập.</small></span>
          </label>
          <label :class="{ active: activeForm.scope_mode === 'whole_document' }">
            <input v-model="activeForm.scope_mode" type="radio" value="whole_document" />
            <span><strong>Toàn tài liệu</strong><small>Phân tích tuần tự toàn bộ tài liệu đã chọn, xây dựng đề cương có dẫn chứng rồi mới biên soạn học liệu.</small></span>
          </label>
        </fieldset>

        <fieldset v-if="!isWholeDocument" class="source-scope-panel">
          <legend>Phạm vi tài liệu AI sử dụng</legend>
          <p class="source-scope-panel__intro">Chọn mức độ bao quát phù hợp. Mức rộng hơn có thể tăng thời gian xử lý và lượng nội dung gửi tới mô hình.</p>
          <div class="source-scope-options">
            <button
              v-for="scope in sourceScopeOptions"
              :key="scope.value"
              type="button"
              class="source-scope-option"
              :class="{ 'source-scope-option--active': activeForm.source_scope === scope.value }"
              :aria-pressed="activeForm.source_scope === scope.value"
              @click="setSourceScope(scope.value)"
            >
              <span>{{ scope.label }} <small v-if="scope.value === 'balanced'">Đề xuất</small></span>
              <p>{{ scope.description }}</p>
            </button>
          </div>
          <details class="advanced-source-settings">
            <summary>Cài đặt nguồn nâng cao</summary>
            <p>Chỉ thay đổi khi cần kiểm soát kỹ ngữ cảnh RAG. Giá trị mặc định của phạm vi đã phù hợp cho phần lớn trường hợp.</p>
            <div class="advanced-source-settings__grid">
              <label class="field"><span class="field__label">Số đoạn nguồn (Top K)</span><input v-model.number="activeForm.top_k" type="number" min="3" max="15" /><small class="field__hint">Số đoạn văn liên quan nhất được truy xuất từ ChromaDB để làm căn cứ.</small></label>
              <label v-if="activeType !== 'quiz'" class="field"><span class="field__label">Giới hạn trang được tổng hợp</span><input v-model.number="activeForm.max_pages" type="number" min="1" max="10" /><small class="field__hint">Giới hạn độ phủ trang nguồn để giữ tác vụ trong thời gian và hạn mức hợp lý.</small></label>
            </div>
          </details>
        </fieldset>

        <fieldset class="document-picker">
          <legend>Tài liệu nguồn</legend>
          <p v-if="processedDocuments.length && !isWholeDocument" class="document-picker__help">Không chọn riêng tài liệu nào thì hệ thống sử dụng tất cả tài liệu đã xử lý trong khóa học.</p>
          <p v-if="processedDocuments.length && isWholeDocument" class="document-picker__help">Hãy chọn rõ tài liệu cần tổng hợp. Hệ thống sẽ phân tích toàn bộ các đoạn đã xử lý của những tài liệu này.</p>
          <p v-if="!processedDocuments.length" class="muted">Chưa có tài liệu sẵn sàng. Hãy xử lý ít nhất một tài liệu trước.</p>
          <template v-for="document in processedDocuments" :key="document.id">
            <label>
              <input v-model="activeForm.document_ids" type="checkbox" :value="document.id" />
              <span>
                {{ document.original_name }}
                <small v-if="document.extraction_summary" class="document-picker__meta">{{ document.extraction_summary.extracted_pages }} trang</small>
                <small v-if="skippedPagesWarning(document.extraction_summary)" class="document-picker__warning" :title="SKIPPED_PAGES_HINT">{{ skippedPagesWarning(document.extraction_summary) }}</small>
              </span>
            </label>
            <div
              v-if="isWholeDocument && document.chapters?.length && activeForm.document_ids.map(Number).includes(document.id)"
              class="chapter-picker"
              role="group"
              :aria-label="`Chương của ${document.original_name}`"
            >
              <small class="chapter-picker__help">Chỉ dùng các chương được chọn. Không chọn chương nào thì dùng cả tài liệu.</small>
              <label v-for="chapter in document.chapters" :key="chapter.id">
                <input v-model="activeForm.section_ids" type="checkbox" :value="chapter.id" />
                <span>
                  {{ chapter.title }}
                  <small v-if="chapter.page_start" class="document-picker__meta">trang {{ chapter.page_start }}<template v-if="chapter.page_end && chapter.page_end !== chapter.page_start">–{{ chapter.page_end }}</template></small>
                </span>
              </label>
            </div>
          </template>
        </fieldset>

        <section class="source-preview" aria-labelledby="source-preview-title">
          <div class="source-preview__header">
            <div>
              <span class="generation-summary__eyebrow">Bước kiểm tra trước khi tạo</span>
              <h3 id="source-preview-title">Kiểm tra nguồn RAG</h3>
              <p>Hệ thống tìm các đoạn liên quan trong tài liệu đã xử lý, rồi dùng AI đánh giá chủ đề có thực sự nằm trong tài liệu hay không. Bước này không sinh học liệu.</p>
            </div>
            <BaseButton type="button" variant="secondary" :loading="sourcePreviewLoading" :disabled="!processedDocuments.length || sourcePreviewLoading" @click="checkSources">
              {{ hasCurrentSourcePreview ? 'Kiểm tra lại' : 'Kiểm tra nguồn' }}
            </BaseButton>
          </div>

          <p v-if="sourcePreviewError" class="form-error">{{ sourcePreviewError }}</p>
          <div v-else-if="hasCurrentSourcePreview" class="source-preview__result" :class="`source-preview__result--${sourcePreview.assessment}`">
            <div class="source-preview__assessment">
              <div>
                <strong>{{ sourcePreview.assessment === 'sufficient' ? 'Nguồn phù hợp' : sourcePreview.assessment === 'limited' ? 'Nguồn còn hạn chế' : 'Nguồn chưa đủ' }}</strong>
                <p>{{ sourcePreview.message }}</p>
              </div>
              <BaseButton
                v-if="sourcePreview.assessment === 'limited' && sourcePreview.suggested_max_output"
                type="button"
                variant="secondary"
                @click="applySuggestedOutput"
              >
                Dùng mức đề xuất {{ sourcePreview.suggested_max_output }}
              </BaseButton>
            </div>

            <dl class="source-preview__metrics">
              <div v-if="sourcePreview.topic_supported">
                <dt>Chủ đề trong tài liệu</dt>
                <dd>{{ topicSupportLabel(sourcePreview.topic_supported) }}</dd>
              </div>
              <div>
                <dt>{{ sourcePreview.retrieval?.scope_mode === 'whole_document' ? 'Đoạn đại diện' : 'Đoạn tìm thấy' }}</dt>
                <dd>{{ sourcePreview.match_count }}</dd>
              </div>
              <div v-if="sourcePreview.retrieval?.scope_mode === 'whole_document'">
                <dt>Tổng đoạn trong phạm vi</dt>
                <dd>{{ sourcePreview.retrieval.total_scope_chunks }}</dd>
              </div>
              <div><dt>Đoạn đủ liên quan</dt><dd>{{ sourcePreview.usable_match_count }}</dd></div>
              <div><dt>Tài liệu đóng góp</dt><dd>{{ sourcePreview.document_count }}</dd></div>
              <div><dt>Vị trí nguồn</dt><dd>{{ sourcePreview.source_locator_count }}</dd></div>
            </dl>

            <div v-if="sourcePreview.matches.length" class="source-preview__matches">
              <details v-for="(match, index) in sourcePreview.matches" :key="match.vector_id" class="source-preview__match" :open="index === 0">
                <summary>
                  <span>
                    <strong>{{ match.document_name }}</strong>
                    <small v-if="sectionLabel(match)" :title="sectionLabel(match)">Mục: {{ sectionLabel(match) }}</small>
                    <small>{{ match.source_locator || 'Không xác định vị trí' }}</small>
                  </span>
                  <span class="relevance-label" :class="`relevance-label--${match.relevance}`">{{ relevanceLabel(match.relevance) }}</span>
                </summary>
                <p>{{ match.excerpt }}</p>
                <small>Độ tương đồng {{ Number(match.similarity ?? match.score).toFixed(3) }} — dùng để so sánh tương đối giữa các đoạn, không phải phần trăm chính xác.</small>
              </details>
            </div>
          </div>
          <p v-else class="source-preview__empty">Sau khi thay đổi chủ đề, tài liệu hoặc phạm vi nguồn, cần kiểm tra lại để kết quả luôn khớp với cấu hình hiện tại.</p>
        </section>

        <section class="generation-summary" aria-label="Tóm tắt cấu hình tạo học liệu">
          <div>
            <span class="generation-summary__eyebrow">Tóm tắt trước khi tạo</span>
            <strong>{{ typeLabel(activeType) }} · {{ outputSummary }}</strong>
          </div>
          <dl>
            <div><dt>Chủ đề</dt><dd>{{ activeForm.topic.trim() || 'Chưa nhập' }}</dd></div>
            <div><dt>{{ activeSettings.difficultyLabel }}</dt><dd>{{ activeDifficulty.label }}</dd></div>
            <div><dt>Phạm vi nguồn</dt><dd>{{ scopeSummary }}</dd></div>
            <div><dt>Tài liệu</dt><dd>{{ sourceSelectionSummary }}</dd></div>
          </dl>
        </section>
        <p v-if="error" class="form-error">{{ error }}</p>
        <BaseButton type="submit" :loading="submitting" :disabled="!processedDocuments.length || submitting || !canGenerateFromPreview">
          Tạo {{ typeLabel(activeType) }}
        </BaseButton>
      </form>
    </section>

    <section class="content-section">
      <header class="section-header"><div><h2>{{ typeLabel(activeType) }} của {{ selectedSection?.name || 'khóa học' }}</h2><p>Chỉ học liệu đã xuất bản mới hiển thị cho sinh viên của lớp này.</p></div><span class="count-chip">{{ visibleObjects.length }} mục</span></header>
      <div v-if="visibleObjects.length" class="learning-object-list">
        <article v-for="object in visibleObjects" :key="object.id" class="learning-card">
          <div class="learning-card__header"><span class="status-chip" :class="`status-chip--${object.status}`">{{ generationLabel(object) }}</span><span v-if="object.current_version" class="object-spec">Phiên bản {{ object.current_version }} · {{ object.type === 'flashcard' ? `${object.total_cards} thẻ` : object.type === 'mindmap' ? `${object.total_nodes} nút` : object.type === 'slide' ? `${object.total_slides} slide` : `${object.total_questions} câu` }}</span></div>
          <h3>{{ object.title }}</h3><p>{{ object.description || `Chưa có mô tả cho ${typeLabel(object.type)} này.` }}</p>
          <p v-if="object.generation?.status === 'failed'" class="form-error">{{ object.generation.error_message }}</p>
          <div class="table-actions">
            <RouterLink v-if="canOpenEditor(object)" class="button button--secondary" :to="editorRoute(object)">Mở {{ typeLabel(object.type) }}</RouterLink>
            <BaseButton v-if="object.generation?.status === 'failed'" variant="secondary" :loading="retryingId === object.id" @click="retryGeneration(object)">Thử lại</BaseButton>
            <BaseButton variant="danger-ghost" @click="objectToDelete = object">Xóa</BaseButton>
          </div>
        </article>
      </div>
      <AppState v-else :title="`Chưa có ${typeLabel(activeType)}`" message="Sử dụng biểu mẫu phía trên để tạo học liệu đầu tiên." />
    </section>

    <AppModal v-model="objectToDelete" title="Xác nhận xóa học liệu" confirm-label="Xóa vĩnh viễn" :danger="true" :loading="deleting" @confirm="removeObject">
      <p>Bạn có chắc chắn muốn xóa <strong>{{ objectToDelete?.title }}</strong>? Dữ liệu liên quan không thể khôi phục.</p>
    </AppModal>
  </template>
</template>

<style scoped>
.learning-tabs { display: flex; gap: var(--space-5); overflow-x: auto; margin-bottom: var(--space-5); border-bottom: 1px solid var(--color-border); scrollbar-width: none; }
.learning-tabs::-webkit-scrollbar { display: none; }
.learning-tabs button { flex: 0 0 auto; margin-bottom: -1px; padding: 10px 2px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--color-text-2); font-size: .9375rem; font-weight: 500; white-space: nowrap; cursor: pointer; transition: color .15s ease, border-color .15s ease; }
.learning-tabs button:hover { color: var(--color-text); }
.learning-tabs button.active { border-bottom-color: var(--color-accent); color: var(--color-text); font-weight: 600; }
.object-spec { color: var(--color-text-2); font-size: .78rem; }

.source-scope-panel,
.mindmap-mode,
.source-preview,
.generation-summary {
  grid-column: 1 / -1;
}

.mindmap-mode {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  margin: 2px 0 4px;
  padding: 0;
  border: 0;
}

.mindmap-mode legend {
  grid-column: 1 / -1;
  margin-bottom: 5px;
  color: var(--color-text);
  font-size: .82rem;
  font-weight: 700;
}

.mindmap-mode label {
  display: grid;
  grid-template-columns: 16px minmax(0, 1fr);
  gap: 9px;
  align-items: start;
  min-height: 64px;
  padding: 12px 14px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  cursor: pointer;
  transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
}

.mindmap-mode label:hover { background: var(--color-surface-2); }

.mindmap-mode label.active {
  border-color: var(--color-accent);
  background: var(--color-accent-soft);
  box-shadow: inset 0 0 0 1px var(--color-accent);
}

.mindmap-mode label:focus-within {
  outline: 2px solid color-mix(in srgb, var(--color-accent) 30%, transparent);
  outline-offset: 1px;
}

.mindmap-mode input[type='radio'] {
  width: 16px;
  height: 16px;
  margin: 2px 0 0;
  padding: 0;
  border: 0;
  border-radius: 50%;
  box-shadow: none;
  accent-color: var(--color-accent);
  cursor: pointer;
}

.mindmap-mode span { display: grid; gap: 2px; min-width: 0; }
.mindmap-mode strong { font-size: .875rem; font-weight: 600; line-height: 1.3; }
.mindmap-mode small { color: var(--color-text-2); font-size: .8125rem; line-height: 1.45; }

.source-scope-panel {
  margin: 12px 0 6px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: 18px;
}

.source-scope-panel legend {
  padding: 0 8px;
  color: var(--color-text);
  font-size: .88rem;
  font-weight: 700;
}

.source-scope-panel__intro,
.advanced-source-settings > p,
.document-picker__help {
  margin: 0 0 14px;
  color: var(--color-text-2);
  font-size: .8rem;
  line-height: 1.5;
}

.source-scope-options {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  overflow: hidden;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
}

.source-scope-option {
  min-height: 112px;
  border: 0;
  border-right: 1px solid var(--color-border);
  padding: 16px;
  background: var(--color-surface);
  color: var(--color-text);
  text-align: left;
  cursor: pointer;
}

.source-scope-option:last-child { border-right: 0; }
.source-scope-option:hover { background: var(--color-surface-2); }

.source-scope-option--active {
  box-shadow: inset 0 -3px 0 var(--color-accent);
  background: var(--color-accent-soft);
}

.source-scope-option > span {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  font-weight: 700;
}

.source-scope-option small {
  color: var(--color-accent);
  font-size: .68rem;
  text-transform: uppercase;
}

.source-scope-option p {
  margin: 8px 0 0;
  color: var(--color-text-2);
  font-size: .8125rem;
  line-height: 1.45;
}

.advanced-source-settings {
  margin-top: 14px;
  border-top: 1px solid var(--color-border);
  padding-top: 12px;
}

.advanced-source-settings summary {
  color: var(--color-accent);
  font-size: .82rem;
  font-weight: 700;
  cursor: pointer;
}

.advanced-source-settings > p { margin-top: 10px; }

.advanced-source-settings__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0 18px;
}

.source-preview {
  margin: 2px 0 18px;
  border-top: 1px solid var(--color-border);
  border-bottom: 1px solid var(--color-border);
  padding: 18px 0;
}

.source-preview__header,
.source-preview__assessment {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 20px;
}

.source-preview__header h3 {
  margin: 0 0 5px;
  font-size: 1rem;
}

.source-preview__header p,
.source-preview__assessment p,
.source-preview__empty {
  margin: 0;
  color: var(--color-text-2);
  font-size: .8rem;
  line-height: 1.5;
}

.source-preview__header .button,
.source-preview__assessment .button {
  flex: 0 0 auto;
}

.source-preview__empty {
  margin-top: 14px;
  border-left: 3px solid var(--color-border);
  padding: 9px 12px;
  background: var(--color-surface-2);
}

.source-preview__result {
  margin-top: 16px;
  border-left: 3px solid var(--color-border);
  border-radius: var(--radius-sm);
  padding: 14px 16px;
  background: var(--color-surface-2);
}

.source-preview__result--sufficient { border-left-color: var(--color-success); }
.source-preview__result--limited { border-left-color: var(--color-warning); }
.source-preview__result--insufficient { border-left-color: var(--color-danger); }

.source-preview__assessment strong { font-size: .9rem; }
.source-preview__assessment p { margin-top: 4px; }

.source-preview__metrics {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  margin: 16px 0 0;
  border-top: 1px solid var(--color-border);
  border-bottom: 1px solid var(--color-border);
}

.source-preview__metrics div {
  border-right: 1px solid var(--color-border);
  padding: 11px 12px;
}

.source-preview__metrics div:last-child { border-right: 0; }
.source-preview__metrics dt { color: var(--color-text-2); font-size: .7rem; }
.source-preview__metrics dd { margin: 3px 0 0; font-size: .95rem; font-weight: 700; }

.source-preview__matches { margin-top: 12px; }

.source-preview__match {
  border-bottom: 1px solid var(--color-border);
  background: var(--color-surface);
}

.source-preview__match summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 12px;
  cursor: pointer;
}

.source-preview__match summary > span:first-child {
  display: grid;
  min-width: 0;
  gap: 2px;
}

.source-preview__match summary strong,
.source-preview__match summary small {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.source-preview__match summary strong { font-size: .8rem; }
.source-preview__match summary small,
.source-preview__match > small { color: var(--color-text-2); font-size: .7rem; }
.source-preview__match > p { margin: 0; padding: 2px 12px 8px; font-size: .8rem; line-height: 1.55; white-space: pre-wrap; }
.source-preview__match > small { display: block; padding: 0 12px 12px; }

.relevance-label {
  flex: 0 0 auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-pill);
  padding: 3px 7px;
  color: var(--color-text-2);
  font-size: .68rem;
  font-weight: 700;
}

.relevance-label--high { border-color: var(--color-success-border); color: var(--color-success); }
.relevance-label--medium { border-color: var(--color-warning-border); color: var(--color-warning); }
.relevance-label--low { border-color: var(--color-danger-border); color: var(--color-danger); }

.generation-summary {
  display: grid;
  grid-template-columns: minmax(180px, .7fr) minmax(0, 2fr);
  gap: 24px;
  margin: 4px 0 18px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: 16px 18px;
  background: var(--color-surface-2);
}

.generation-summary__eyebrow {
  display: block;
  margin-bottom: 5px;
  color: var(--color-text-2);
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .05em;
  text-transform: uppercase;
}

.generation-summary dl {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px 24px;
  margin: 0;
}

.generation-summary dl div { min-width: 0; }
.generation-summary dt { color: var(--color-text-2); font-size: .7rem; }
.generation-summary dd { overflow-wrap: anywhere; margin: 2px 0 0; color: var(--color-text); font-size: .8rem; font-weight: 600; }

@media (max-width: 760px) {
  .mindmap-mode,
  .source-scope-options,
  .advanced-source-settings__grid,
  .generation-summary,
  .generation-summary dl,
  .source-preview__metrics {
    grid-template-columns: 1fr;
  }

  .source-scope-option {
    min-height: auto;
    border-right: 0;
    border-bottom: 1px solid var(--color-border);
  }

  .source-scope-option:last-child { border-bottom: 0; }

  .source-preview__header,
  .source-preview__assessment,
  .source-preview__match summary {
    align-items: stretch;
    flex-direction: column;
  }

  .source-preview__header .button,
  .source-preview__assessment .button { width: 100%; }
  .source-preview__metrics div { border-right: 0; border-bottom: 1px solid var(--color-border); }
  .source-preview__metrics div:last-child { border-bottom: 0; }
}
.document-picker__meta { margin-left: 6px; color: var(--color-text-3); }
.session-banner { margin: 0 0 16px; padding: 12px 16px; border: 1px solid var(--color-accent); border-radius: var(--radius-md, 10px); background: var(--color-accent-soft); line-height: 1.5; }
.session-banner a { margin-left: 6px; font-weight: 600; }
.chapter-picker { display: grid; gap: 6px; margin: -2px 0 8px 28px; padding-left: 12px; border-left: 2px solid var(--color-border); }
.chapter-picker__help { color: var(--color-text-2); font-size: 0.8rem; }
.document-picker__warning { display: block; margin-top: 4px; color: var(--color-warning); font-size: 0.8rem; font-weight: 600; }
</style>
