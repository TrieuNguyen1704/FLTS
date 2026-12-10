<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import FullCalendar from '@fullcalendar/vue3'
import dayGridPlugin from '@fullcalendar/daygrid'
import timeGridPlugin from '@fullcalendar/timegrid'
import listPlugin from '@fullcalendar/list'
import interactionPlugin from '@fullcalendar/interaction'
import viLocale from '@fullcalendar/core/locales/vi'
import { PhCalendarPlus, PhDownloadSimple, PhLink, PhWarningCircle } from '@phosphor-icons/vue'
import AppModal from '../components/AppModal.vue'
import BaseButton from '../components/BaseButton.vue'
import { calendarService } from '../services/calendarService'
import { courseService } from '../services/courseService'
import { classSectionService } from '../services/classSectionService'
import { documentService } from '../services/documentService'
import { learningObjectService } from '../services/learningObjectService'
import { authStore } from '../stores/auth'
import { toast } from '../stores/toast'

const isLecturer = computed(() => authStore.role.value === 'lecturer')
const TYPE_LABELS = { quiz: 'Quiz', flashcard: 'Flashcard', mindmap: 'Mindmap', slide: 'Slide' }
const STUDENT_ROUTES = { quiz: 'quiz-attempt', flashcard: 'student-flashcards', mindmap: 'student-mindmap', slide: 'student-slides' }
const EDITOR_ROUTES = { quiz: 'quiz-editor', flashcard: 'flashcard-editor', mindmap: 'mindmap-editor', slide: 'slide-editor' }
const READINESS = {
  ready: { label: 'Đã có học liệu', color: '#16a34a' },
  partial: { label: 'Còn học liệu nháp', color: '#d97706' },
  draft: { label: 'Học liệu chưa xuất bản', color: '#d97706' },
  missing: { label: 'Chưa có học liệu', color: '#dc2626' },
}

const calendar = ref(null)
const sessions = ref([])
const upcoming = ref([])
const filterCourseId = ref('')
const selected = ref(null)
const working = ref(false)

// --- Lecturer data for the create/edit form ---------------------------------------------------
const courses = ref([])
const formOpen = ref(false)
const editing = ref(null)
const form = reactive(emptyForm())
const formCourse = ref(null)
const formSections = ref([])
const formDocuments = ref([])
const formObjects = ref([])
const formErrors = ref({})

/** Khởi tạo đối tượng dữ liệu mặc định cho biểu mẫu buổi học. */
function emptyForm(date = '') {
  return { course_id: '', class_section_id: '', title: '', date, start_time: '07:00', end_time: '09:00', repeat_weekly_until: '',
    location: '', meeting_url: '', notes: '', chapter_ids: [], learning_object_ids: [], scope: 'this' }
}

/** Thêm số 0 ở đầu để định dạng số có 2 chữ số. */
const pad = (value) => String(value).padStart(2, '0')
/** Định dạng đối tượng Date thành chuỗi ngày YYYY-MM-DD. */
const dateKey = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
/** Định dạng đối tượng Date thành chuỗi giờ HH:MM. */
const timeKey = (date) => `${pad(date.getHours())}:${pad(date.getMinutes())}`
/** Định dạng chuỗi thời gian ISO thành giờ phút theo chuẩn tiếng Việt. */
const formatTime = (iso) => new Date(iso).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
/** Định dạng chuỗi thời gian ISO thành ngày đầy đủ theo chuẩn tiếng Việt. */
const formatDay = (iso) => new Date(iso).toLocaleDateString('vi-VN', { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' })

/** Tính chuỗi đếm ngược thời gian tới buổi học. */
function countdown(iso) {
  const hours = Math.round((new Date(iso) - new Date()) / 36e5)
  if (hours < 0) return 'đã diễn ra'
  if (hours < 24) return `còn ${hours} giờ`
  return `còn ${Math.floor(hours / 24)} ngày`
}

/** Xác định màu hiển thị của buổi học trên lịch theo trạng thái và mức độ sẵn sàng. */
function sessionColor(session) {
  if (session.status === 'cancelled') return '#94a3b8'
  if (isLecturer.value) return READINESS[session.readiness]?.color || '#64748b'
  if (!session.learning_objects.length) return '#2563eb'
  return session.prepared ? '#16a34a' : '#d97706'
}

const visibleSessions = computed(() => sessions.value.filter((session) => !filterCourseId.value || session.course.id === Number(filterCourseId.value)))

/** Tải danh sách buổi học và thẻ cần ôn cho khoảng thời gian hiển thị trên lịch. */
async function fetchEvents(info, success, failure) {
  try {
    const data = await calendarService.list(dateKey(info.start), dateKey(new Date(info.end.getTime() - 1)))
    sessions.value = data.sessions
    const events = visibleSessions.value.map((session) => ({
      id: String(session.id),
      title: `${session.title} · ${session.class_section.name}`,
      start: session.starts_at,
      end: session.ends_at,
      backgroundColor: sessionColor(session),
      borderColor: sessionColor(session),
      classNames: session.status === 'cancelled' ? ['event--cancelled'] : [],
      editable: isLecturer.value && session.status !== 'cancelled',
      extendedProps: { kind: 'session' },
    }))
    for (const day of data.due_cards || []) {
      events.push({ id: `cards-${day.date}`, title: `🃏 ${day.count} thẻ cần ôn`, start: day.date, allDay: true,
        backgroundColor: '#475569', borderColor: '#475569', editable: false, extendedProps: { kind: 'cards' } })
    }
    success(events)
  } catch (error) {
    toast.show(error.message || 'Không thể tải lịch.', 'error')
    failure(error)
  }
}

/** Làm mới sự kiện trên lịch và danh sách buổi học sắp tới. */
function refetch() {
  calendar.value?.getApi().refetchEvents()
  loadUpcoming()
}

/** Tải danh sách các buổi học sắp diễn ra. */
async function loadUpcoming() {
  try {
    upcoming.value = (await calendarService.upcoming()).sessions
  } catch {
    upcoming.value = []
  }
}

/** Mở hộp thoại chi tiết cho buổi học theo ID. */
function openSession(id) {
  selected.value = sessions.value.find((session) => session.id === Number(id)) || null
}

/** Cập nhật thời gian buổi học khi người dùng kéo thả hoặc thay đổi thời lượng trên lịch. */
async function moveSession(info) {
  const session = sessions.value.find((item) => item.id === Number(info.event.id))
  try {
    await calendarService.update(session.course.id, session.id, {
      date: dateKey(info.event.start),
      start_time: timeKey(info.event.start),
      end_time: timeKey(info.event.end || new Date(info.event.start.getTime() + (new Date(session.ends_at) - new Date(session.starts_at)))),
    })
    toast.show('Đã dời buổi học.')
    refetch()
  } catch (error) {
    info.revert()
    toast.show(error.message || 'Không thể dời buổi học.', 'error')
  }
}

const calendarOptions = computed(() => ({
  plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
  locale: viLocale,
  initialView: window.matchMedia('(max-width: 720px)').matches ? 'listWeek' : 'dayGridMonth',
  firstDay: 1,
  height: 'auto',
  nowIndicator: true,
  slotMinTime: '06:00:00',
  slotMaxTime: '22:00:00',
  headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,listWeek' },
  events: fetchEvents,
  eventClick: (info) => {
    if (info.event.extendedProps.kind === 'session') openSession(info.event.id)
  },
  dateClick: (info) => { if (isLecturer.value) openCreate(dateKey(info.date)) },
  eventDrop: moveSession,
  eventResize: moveSession,
}))

watch(filterCourseId, () => calendar.value?.getApi().refetchEvents())

// --- Lecturer actions ------------------------------------------------------------------------
/** Tải danh sách lớp học phần, tài liệu có chương và học liệu của khóa học đang chọn trong form. */
async function loadFormCourse(courseId) {
  formCourse.value = courses.value.find((course) => course.id === Number(courseId)) || null
  formSections.value = []
  formDocuments.value = []
  formObjects.value = []
  if (!formCourse.value) return
  const [sections, documents, objects] = await Promise.all([
    classSectionService.list(formCourse.value.id),
    documentService.list(formCourse.value.id),
    learningObjectService.list(formCourse.value.id),
  ])
  formSections.value = sections.class_sections || []
  formDocuments.value = (documents.documents || []).filter((document) => document.chapters?.length)
  formObjects.value = objects.learning_objects || []
  if (!form.class_section_id) form.class_section_id = formSections.value[0]?.id || ''
}

const sectionObjects = computed(() => formObjects.value.filter((object) => object.class_section_id === Number(form.class_section_id)))

/** Mở biểu mẫu tạo buổi học mới theo ngày được chọn. */
async function openCreate(date = '') {
  editing.value = null
  Object.assign(form, emptyForm(date || dateKey(new Date())))
  form.course_id = filterCourseId.value || courses.value[0]?.id || ''
  formErrors.value = {}
  formOpen.value = true
  await loadFormCourse(form.course_id)
}

/** Mở biểu mẫu chỉnh sửa với dữ liệu của buổi học đã chọn. */
async function openEdit(session) {
  editing.value = session
  selected.value = null
  Object.assign(form, emptyForm(), {
    course_id: session.course.id,
    class_section_id: session.class_section.id,
    title: session.title,
    date: dateKey(new Date(session.starts_at)),
    start_time: timeKey(new Date(session.starts_at)),
    end_time: timeKey(new Date(session.ends_at)),
    location: session.location || '',
    meeting_url: session.meeting_url || '',
    notes: session.notes || '',
    chapter_ids: session.chapters.map((chapter) => chapter.section_id),
    learning_object_ids: session.learning_objects.map((object) => object.id),
  })
  formErrors.value = {}
  formOpen.value = true
  await loadFormCourse(session.course.id)
}

/** Gom danh sách chương tài liệu đã chọn kèm mã tài liệu tương ứng. */
function chosenChapters() {
  return formDocuments.value.flatMap((document) => document.chapters
    .filter((chapter) => form.chapter_ids.includes(chapter.id))
    .map((chapter) => ({ document_id: document.id, section_id: chapter.id, title: chapter.title })))
}

/** Lưu thông tin tạo mới hoặc cập nhật buổi học. */
async function saveSession() {
  formErrors.value = {}
  working.value = true
  const payload = {
    title: form.title.trim(),
    date: form.date,
    start_time: form.start_time,
    end_time: form.end_time,
    location: form.location.trim() || null,
    meeting_url: form.meeting_url.trim() || null,
    notes: form.notes.trim() || null,
    chapters: chosenChapters(),
    learning_object_ids: form.learning_object_ids,
  }
  try {
    const result = editing.value
      ? await calendarService.update(editing.value.course.id, editing.value.id, { ...payload, scope: editing.value.series_id ? form.scope : 'this' })
      : await calendarService.create(form.course_id, { ...payload, class_section_id: form.class_section_id, repeat_weekly_until: form.repeat_weekly_until || null })
    toast.show(result.message)
    formOpen.value = false
    refetch()
  } catch (error) {
    formErrors.value = error.errors || {}
    if (!Object.keys(formErrors.value).length) toast.show(error.message || 'Không thể lưu buổi học.', 'error')
  } finally {
    working.value = false
  }
}

/** Hủy hoặc khôi phục trạng thái diễn ra của buổi học. */
async function setCancelled(session, cancelled) {
  working.value = true
  try {
    await calendarService.update(session.course.id, session.id, { status: cancelled ? 'cancelled' : 'scheduled' })
    toast.show(cancelled ? 'Đã hủy buổi học. Sinh viên sẽ thấy buổi này bị hủy.' : 'Đã khôi phục buổi học.')
    selected.value = null
    refetch()
  } catch (error) {
    toast.show(error.message || 'Không thể cập nhật buổi học.', 'error')
  } finally {
    working.value = false
  }
}

/** Xóa buổi học theo phạm vi một buổi hoặc cả chuỗi lặp lại. */
async function removeSession(session, scope) {
  working.value = true
  try {
    const result = await calendarService.remove(session.course.id, session.id, scope)
    toast.show(result.message)
    selected.value = null
    refetch()
  } catch (error) {
    toast.show(error.message || 'Không thể xóa buổi học.', 'error')
  } finally {
    working.value = false
  }
}

/** Tạo route điều hướng tới trang chuẩn bị học liệu với thông tin buổi học được điền sẵn. */
function prepareRoute(session) {
  const chapters = session.chapters || []
  return {
    name: 'learning-objects',
    params: { courseId: session.course.id },
    query: {
      class_section_id: session.class_section.id,
      session_id: session.id,
      session_title: session.title,
      session_date: new Date(session.starts_at).toLocaleDateString('vi-VN'),
      chapter_documents: [...new Set(chapters.map((chapter) => chapter.document_id))].join(',') || undefined,
      chapter_sections: chapters.map((chapter) => chapter.section_id).join(',') || undefined,
    },
  }
}

/** Trả về route xem hoặc chỉnh sửa học liệu tùy theo vai trò người dùng. */
function materialRoute(session, object) {
  return isLecturer.value
    ? { name: EDITOR_ROUTES[object.type], params: { courseId: session.course.id, objectId: object.id } }
    : { name: STUDENT_ROUTES[object.type], params: { courseId: session.course.id, objectId: object.id } }
}

// Subscription link: calendar apps poll it, so changes to sessions show up there by themselves.
const feedOpen = ref(false)
const feedUrl = ref('')
/** Tạo đường dẫn đăng ký lịch (iCal feed) cá nhân. */
async function createFeed() {
  working.value = true
  try {
    const result = await calendarService.createFeed()
    feedUrl.value = `${window.location.origin}${result.path}`
    toast.show(result.message)
  } catch (error) {
    toast.show(error.message || 'Không thể tạo link đăng ký lịch.', 'error')
  } finally {
    working.value = false
  }
}
/** Thu hồi đường dẫn đăng ký lịch hiện tại. */
async function revokeFeed() {
  working.value = true
  try {
    toast.show((await calendarService.revokeFeed()).message)
    feedUrl.value = ''
  } catch (error) {
    toast.show(error.message || 'Không thể tắt link đăng ký lịch.', 'error')
  } finally {
    working.value = false
  }
}
/** Sao chép đường dẫn đăng ký lịch vào clipboard. */
async function copyFeed() {
  try {
    await navigator.clipboard.writeText(feedUrl.value)
    toast.show('Đã sao chép link.')
  } catch {
    toast.show('Không sao chép được, hãy chọn và sao chép link thủ công.', 'error')
  }
}

/** Xuất toàn bộ lịch học ra tệp .ics để tải xuống. */
async function exportIcs() {
  try {
    await calendarService.exportIcs()
  } catch (error) {
    toast.show(error.message || 'Không thể tải lịch.', 'error')
  }
}

onMounted(async () => {
  loadUpcoming()
  if (isLecturer.value) {
    try {
      courses.value = (await courseService.list()).courses || []
    } catch {
      courses.value = []
    }
  }
})
</script>

<template>
  <section class="page-heading">
    <div>
      <span class="eyebrow">LỊCH</span>
      <h1>{{ isLecturer ? 'Lịch dạy' : 'Lịch học' }}</h1>
      <p>{{ isLecturer
        ? 'Lên lịch các buổi học và chuẩn bị học liệu trước mỗi buổi để sinh viên học trước ở nhà.'
        : 'Các buổi học của lớp bạn và những học liệu cần hoàn thành trước giờ học.' }}</p>
    </div>
    <div class="calendar-actions">
      <select v-if="isLecturer && courses.length > 1" v-model="filterCourseId" aria-label="Lọc theo khóa học">
        <option value="">Tất cả khóa học</option>
        <option v-for="course in courses" :key="course.id" :value="course.id">{{ course.name }}</option>
      </select>
      <BaseButton variant="secondary" @click="feedOpen = true"><PhLink :size="18" /> Đồng bộ lịch</BaseButton>
      <BaseButton variant="secondary" @click="exportIcs"><PhDownloadSimple :size="18" /> Tải lịch (.ics)</BaseButton>
      <BaseButton v-if="isLecturer" :disabled="!courses.length" @click="openCreate()"><PhCalendarPlus :size="18" /> Tạo buổi học</BaseButton>
    </div>
  </section>

  <div class="calendar-layout">
    <article class="calendar-card">
      <FullCalendar ref="calendar" :options="calendarOptions" />
      <p class="calendar-legend">
        <template v-if="isLecturer">
          <span v-for="(item, key) in READINESS" :key="key"><i :style="{ background: item.color }" />{{ item.label }}</span>
        </template>
        <template v-else>
          <span><i style="background:#16a34a" />Đã chuẩn bị xong</span>
          <span><i style="background:#d97706" />Còn học liệu chưa làm</span>
          <span><i style="background:#2563eb" />Không có học liệu</span>
          <span><i style="background:#475569" />Thẻ flashcard đến hạn ôn</span>
        </template>
        <span><i style="background:#94a3b8" />Buổi bị hủy</span>
      </p>
    </article>

    <aside class="calendar-card upcoming">
      <h2><PhWarningCircle :size="20" /> {{ isLecturer ? 'Cần chuẩn bị trong 7 ngày tới' : 'Cần chuẩn bị trước buổi học' }}</h2>
      <p v-if="!upcoming.length" class="muted">Không có buổi học nào trong 7 ngày tới.</p>
      <ul v-else class="upcoming__list">
        <li v-for="session in upcoming" :key="session.id">
          <button type="button" class="upcoming__item" @click="selected = session">
            <strong>{{ session.title }}</strong>
            <span>{{ formatDay(session.starts_at) }} · {{ formatTime(session.starts_at) }} · {{ countdown(session.starts_at) }}</span>
            <span class="muted">{{ session.course.name }} · {{ session.class_section.name }}</span>
            <span v-if="isLecturer" class="pill" :style="{ background: READINESS[session.readiness].color }">{{ READINESS[session.readiness].label }}</span>
            <span v-else-if="!session.learning_objects.length" class="pill" style="background:#2563eb">Không có học liệu</span>
            <span v-else class="pill" :style="{ background: session.prepared ? '#16a34a' : '#d97706' }">
              {{ session.learning_objects.filter((object) => object.done).length }}/{{ session.learning_objects.length }} học liệu đã làm
            </span>
          </button>
        </li>
      </ul>
    </aside>
  </div>

  <!-- Session details -->
  <AppModal :model-value="Boolean(selected)" :title="selected?.title || ''" cancel-label="Đóng" hide-confirm @update:model-value="selected = null">
    <template v-if="selected">
      <p class="detail-line"><strong>{{ formatDay(selected.starts_at) }}</strong>, {{ formatTime(selected.starts_at) }}–{{ formatTime(selected.ends_at) }}
        <span v-if="selected.status === 'cancelled'" class="pill" style="background:#94a3b8">Đã hủy</span></p>
      <p class="detail-line">{{ selected.course.name }} · {{ selected.class_section.name }}</p>
      <p v-if="selected.location" class="detail-line">Phòng: {{ selected.location }}</p>
      <p v-if="selected.meeting_url" class="detail-line">Link học online: <a :href="selected.meeting_url" target="_blank" rel="noopener noreferrer">{{ selected.meeting_url }}</a></p>
      <p v-if="selected.notes" class="detail-notes">{{ selected.notes }}</p>
      <p v-if="selected.chapters.length" class="detail-line">Chương: {{ selected.chapters.map((chapter) => chapter.title).join('; ') }}</p>

      <h3>Học liệu chuẩn bị trước buổi học</h3>
      <p v-if="!selected.learning_objects.length" class="muted">{{ isLecturer ? 'Chưa gắn học liệu nào.' : 'Buổi này không có học liệu cần chuẩn bị.' }}</p>
      <ul v-else class="detail-materials">
        <li v-for="object in selected.learning_objects" :key="object.id">
          <RouterLink :to="materialRoute(selected, object)">{{ TYPE_LABELS[object.type] }}: {{ object.title }}</RouterLink>
          <span v-if="isLecturer" class="pill" :style="{ background: object.status === 'published' ? '#16a34a' : '#d97706' }">{{ object.status === 'published' ? 'Đã xuất bản' : 'Bản nháp' }}</span>
          <span v-else class="pill" :style="{ background: !object.done ? '#d97706' : object.late ? '#64748b' : '#16a34a' }">{{ !object.done ? 'Chưa làm' : object.late ? 'Làm sau buổi học' : 'Đã làm' }}</span>
        </li>
      </ul>
      <p v-if="isLecturer && selected.learning_objects.length" class="detail-line">
        Sinh viên đã chuẩn bị đủ trước giờ học: <strong>{{ selected.prepared_count }}/{{ selected.student_count }}</strong>
      </p>

      <div v-if="isLecturer" class="detail-actions">
        <RouterLink v-if="selected.status !== 'cancelled'" class="button button--primary" :to="prepareRoute(selected)">Tạo học liệu cho buổi này</RouterLink>
        <BaseButton variant="secondary" @click="openEdit(selected)">Sửa</BaseButton>
        <BaseButton variant="secondary" :loading="working" @click="setCancelled(selected, selected.status !== 'cancelled')">{{ selected.status === 'cancelled' ? 'Khôi phục buổi' : 'Hủy buổi' }}</BaseButton>
        <BaseButton variant="danger-ghost" :loading="working" @click="removeSession(selected, 'this')">Xóa buổi này</BaseButton>
        <BaseButton v-if="selected.series_id" variant="danger-ghost" :loading="working" @click="removeSession(selected, 'following')">Xóa buổi này và các buổi sau</BaseButton>
      </div>
    </template>
  </AppModal>

  <!-- Subscription link -->
  <AppModal v-model="feedOpen" title="Đồng bộ với ứng dụng lịch" cancel-label="Đóng" hide-confirm>
    <p>Đưa {{ isLecturer ? 'lịch dạy' : 'lịch học' }} FLTS vào Google Calendar, Outlook hoặc lịch iPhone. Buổi học mới, đổi giờ hay bị hủy đều tự cập nhật; Google và Outlook thường làm mới sau vài giờ.</p>
    <ol class="feed-steps">
      <li>Bấm "Tạo link đăng ký lịch", rồi bấm "Sao chép".</li>
      <li>Google Calendar (mở calendar.google.com trên máy tính): "Lịch khác" → "+" → "Từ URL" → dán link → "Thêm lịch". Lịch cũng hiện trên điện thoại đăng nhập cùng tài khoản Google.</li>
      <li>Outlook: "Thêm lịch" → "Đăng ký từ web" → dán link.</li>
      <li>iPhone: Cài đặt → Lịch → Tài khoản → Thêm tài khoản → Khác → "Thêm lịch đã đăng ký" → dán link.</li>
    </ol>
    <p class="muted">Link này chỉ dành cho bạn: ai có link đều xem được lịch, vì vậy đừng chia sẻ. Nếu lỡ để lộ, bấm "Tạo link mới" để link cũ ngừng hoạt động. Bấm "Tắt đồng bộ" để ngừng cập nhật lịch sang ứng dụng khác.</p>
    <div v-if="feedUrl" class="feed-url">
      <input :value="feedUrl" readonly aria-label="Link đăng ký lịch" @focus="$event.target.select()" />
      <BaseButton variant="secondary" @click="copyFeed">Sao chép</BaseButton>
    </div>
    <div class="detail-actions">
      <BaseButton :loading="working" @click="createFeed">{{ feedUrl ? 'Tạo link mới' : 'Tạo link đăng ký lịch' }}</BaseButton>
      <BaseButton variant="danger-ghost" :loading="working" @click="revokeFeed">Tắt đồng bộ</BaseButton>
    </div>
  </AppModal>

  <!-- Create / edit (lecturer) -->
  <AppModal v-model="formOpen" :title="editing ? 'Sửa buổi học' : 'Tạo buổi học'" :confirm-label="editing ? 'Lưu' : 'Tạo'" :loading="working" @confirm="saveSession">
    <div class="session-form">
      <template v-if="!editing">
        <label class="field"><span class="field__label">Khóa học</span>
          <select v-model="form.course_id" @change="form.class_section_id = ''; loadFormCourse(form.course_id)">
            <option v-for="course in courses" :key="course.id" :value="course.id">{{ course.name }}</option>
          </select>
        </label>
        <label class="field"><span class="field__label">Lớp học phần</span>
          <select v-model="form.class_section_id">
            <option v-for="section in formSections" :key="section.id" :value="section.id">{{ section.name }}</option>
          </select>
        </label>
      </template>
      <label class="field session-form__wide"><span class="field__label">Tên buổi / chủ đề</span>
        <input v-model="form.title" maxlength="160" placeholder="Ví dụ: Chương 2 – Lý thuyết tổ hợp" required />
        <small v-if="formErrors.title" class="field__error">{{ formErrors.title[0] }}</small>
      </label>
      <label class="field"><span class="field__label">Ngày</span><input v-model="form.date" type="date" required /></label>
      <label class="field"><span class="field__label">Bắt đầu</span><input v-model="form.start_time" type="time" required /></label>
      <label class="field"><span class="field__label">Kết thúc</span><input v-model="form.end_time" type="time" required />
        <small v-if="formErrors.end_time" class="field__error">{{ formErrors.end_time[0] }}</small>
      </label>
      <label v-if="!editing" class="field"><span class="field__label">Lặp lại hằng tuần đến ngày (không bắt buộc)</span>
        <input v-model="form.repeat_weekly_until" type="date" :min="form.date" />
        <small v-if="formErrors.repeat_weekly_until" class="field__error">{{ formErrors.repeat_weekly_until[0] }}</small>
      </label>
      <fieldset v-if="editing?.series_id" class="field session-form__wide">
        <legend class="field__label">Áp dụng thay đổi về giờ, tên, phòng cho</legend>
        <label><input v-model="form.scope" type="radio" value="this" /> Chỉ buổi này</label>
        <label><input v-model="form.scope" type="radio" value="following" /> Buổi này và các buổi sau trong chuỗi</label>
      </fieldset>
      <label class="field"><span class="field__label">Phòng</span><input v-model="form.location" maxlength="160" placeholder="Ví dụ: 304 – K7/25 Quang Trung" /></label>
      <label class="field"><span class="field__label">Link học online</span><input v-model="form.meeting_url" type="url" placeholder="https://meet.google.com/…" />
        <small v-if="formErrors.meeting_url" class="field__error">{{ formErrors.meeting_url[0] }}</small>
      </label>
      <label class="field session-form__wide"><span class="field__label">Ghi chú cho sinh viên</span><textarea v-model="form.notes" rows="2" maxlength="2000" /></label>

      <fieldset v-if="formDocuments.length" class="field session-form__wide">
        <legend class="field__label">Chương của giáo trình (dùng để tạo học liệu cho buổi này)</legend>
        <div v-for="document in formDocuments" :key="document.id" class="choice-group">
          <small>{{ document.original_name }}</small>
          <label v-for="chapter in document.chapters" :key="chapter.id"><input v-model="form.chapter_ids" type="checkbox" :value="chapter.id" /> {{ chapter.title }}</label>
        </div>
      </fieldset>
      <fieldset class="field session-form__wide">
        <legend class="field__label">Học liệu sinh viên cần làm trước buổi học</legend>
        <p v-if="!sectionObjects.length" class="muted">Lớp này chưa có học liệu. Tạo buổi trước, rồi dùng "Tạo học liệu cho buổi này".</p>
        <div class="choice-group">
          <label v-for="object in sectionObjects" :key="object.id">
            <input v-model="form.learning_object_ids" type="checkbox" :value="object.id" />
            {{ TYPE_LABELS[object.type] }}: {{ object.title }} <small v-if="object.status !== 'published'">(bản nháp)</small>
          </label>
        </div>
        <small v-if="!editing && form.repeat_weekly_until" class="muted">Học liệu chọn ở đây chỉ gắn vào buổi đầu tiên của chuỗi.</small>
      </fieldset>
    </div>
  </AppModal>
</template>

<style scoped>
.calendar-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.calendar-actions :deep(.button) { display: inline-flex; gap: 6px; align-items: center; }
.calendar-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 20px; align-items: start; }
.calendar-card { min-width: 0; padding: 18px; border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); background: var(--color-surface); }
.calendar-card h2 { display: flex; gap: 6px; align-items: center; margin: 0 0 12px; font-size: 1rem; }
.calendar-legend { display: flex; flex-wrap: wrap; gap: 6px 14px; margin: 12px 0 0; color: var(--color-text-2); font-size: 0.8rem; }
.calendar-legend span { display: inline-flex; gap: 6px; align-items: center; }
.calendar-legend i { width: 10px; height: 10px; border-radius: 50%; }
.upcoming__list { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; }
.upcoming__item { display: grid; gap: 4px; width: 100%; padding: 12px; border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); background: transparent; color: inherit; text-align: left; cursor: pointer; }
.upcoming__item:hover, .upcoming__item:focus-visible { border-color: var(--color-accent); }
.upcoming__item span { font-size: 0.8125rem; }
.pill { display: inline-block; justify-self: start; padding: 2px 8px; border-radius: 999px; color: #fff; font-size: 0.75rem; font-weight: 600; }
.detail-line { margin: 4px 0; }
.feed-steps { margin: 8px 0; padding-left: 20px; line-height: 1.6; }
.feed-url { display: flex; gap: 8px; margin: 12px 0 0; }
.feed-url input { flex: 1; min-width: 0; }
.detail-notes { margin: 8px 0; padding: 8px 10px; border-left: 3px solid var(--color-accent); white-space: pre-line; }
.modal__body h3 { margin: 16px 0 8px; font-size: 0.95rem; }
.detail-materials { display: grid; gap: 6px; margin: 0; padding: 0; list-style: none; }
.detail-materials li { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; }
.detail-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; }
.detail-actions .button { text-decoration: none; }
.session-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.session-form__wide { grid-column: 1 / -1; }
.session-form fieldset { margin: 0; padding: 0; border: 0; }
.choice-group { display: grid; gap: 4px; margin-bottom: 8px; }
.choice-group small { color: var(--color-text-2); }
:deep(.event--cancelled .fc-event-title) { text-decoration: line-through; }
:deep(.fc) { --fc-border-color: var(--color-border); --fc-page-bg-color: var(--color-surface); --fc-neutral-bg-color: var(--color-surface-2, rgba(127, 127, 127, 0.08)); --fc-today-bg-color: rgba(37, 99, 235, 0.08); --fc-list-event-hover-bg-color: rgba(127, 127, 127, 0.12); font-size: 0.875rem; }
:deep(.fc .fc-toolbar-title) { font-size: 1.1rem; }
:deep(.fc .fc-button) { padding: 4px 10px; font-size: 0.8125rem; }
:deep(.fc-event) { cursor: pointer; }
@media (max-width: 1100px) { .calendar-layout { grid-template-columns: 1fr; } }
@media (max-width: 720px) { :deep(.fc .fc-toolbar) { flex-direction: column; gap: 8px; } }
</style>
