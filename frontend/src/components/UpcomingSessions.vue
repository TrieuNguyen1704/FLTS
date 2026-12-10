<script setup>
import { computed, onMounted, ref } from 'vue'
import { PhCalendarDots } from '@phosphor-icons/vue'
import { calendarService } from '../services/calendarService'
import { authStore } from '../stores/auth'

// Reminder on the dashboards (L3): sessions of the next 7 days that still need preparing.
const sessions = ref([])
const attention = ref(0)
const loaded = ref(false)
const isLecturer = computed(() => authStore.role.value === 'lecturer')

/**
 * Định dạng mốc thời gian ISO sang chuỗi ngày giờ ngắn gọn theo tiếng Việt.
 */
const formatWhen = (iso) => new Date(iso).toLocaleString('vi-VN', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

/**
 * Trả về nhãn trạng thái chuẩn bị học liệu của buổi học theo vai trò người dùng.
 */
function status(session) {
  if (isLecturer.value) {
    return { missing: 'Chưa có học liệu', draft: 'Học liệu chưa xuất bản', partial: 'Còn học liệu nháp', ready: 'Đã sẵn sàng' }[session.readiness]
  }
  if (!session.learning_objects.length) return 'Không có học liệu'
  const done = session.learning_objects.filter((object) => object.done).length
  return done === session.learning_objects.length ? 'Đã chuẩn bị xong' : `Còn ${session.learning_objects.length - done} học liệu chưa làm`
}

/**
 * Kiểm tra xem buổi học sắp tới còn cần chuẩn bị thêm học liệu hoặc bài tập hay không.
 */
function needsWork(session) {
  return isLecturer.value ? session.readiness !== 'ready' : session.learning_objects.some((object) => !object.done)
}

onMounted(async () => {
  try {
    const data = await calendarService.upcoming()
    sessions.value = data.sessions
    attention.value = data.attention_count
  } catch {
    sessions.value = []
  } finally {
    loaded.value = true
  }
})
</script>

<template>
  <section v-if="loaded && sessions.length" class="upcoming-sessions" :class="{ 'upcoming-sessions--attention': attention }">
    <header>
      <h2><PhCalendarDots :size="20" /> {{ isLecturer ? 'Buổi học sắp tới' : 'Cần chuẩn bị trước buổi học' }}</h2>
      <RouterLink :to="{ name: 'calendar' }">Mở lịch</RouterLink>
    </header>
    <p v-if="attention" class="upcoming-sessions__alert">
      {{ isLecturer ? `${attention} buổi học trong 7 ngày tới chưa sẵn sàng học liệu.` : `Bạn còn ${attention} học liệu cần làm trước giờ học trong 7 ngày tới.` }}
    </p>
    <ul>
      <li v-for="session in sessions" :key="session.id">
        <span class="upcoming-sessions__when">{{ formatWhen(session.starts_at) }}</span>
        <span class="upcoming-sessions__title">{{ session.title }} <small>· {{ session.course.name }}, {{ session.class_section.name }}</small></span>
        <span class="upcoming-sessions__status" :class="{ 'upcoming-sessions__status--todo': needsWork(session) }">{{ status(session) }}</span>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.upcoming-sessions { margin-bottom: 20px; padding: 16px 18px; border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); background: var(--color-surface); }
.upcoming-sessions--attention { border-color: #d97706; }
.upcoming-sessions header { display: flex; gap: 12px; align-items: center; justify-content: space-between; }
.upcoming-sessions h2 { display: flex; gap: 6px; align-items: center; margin: 0; font-size: 1rem; }
.upcoming-sessions header a { font-size: 0.875rem; font-weight: 600; }
.upcoming-sessions__alert { margin: 8px 0 0; color: #b45309; font-weight: 600; font-size: 0.875rem; }
.upcoming-sessions ul { display: grid; gap: 8px; margin: 12px 0 0; padding: 0; list-style: none; }
.upcoming-sessions li { display: grid; grid-template-columns: 150px minmax(0, 1fr) auto; gap: 12px; align-items: center; font-size: 0.875rem; }
.upcoming-sessions__when { color: var(--color-text-2); }
.upcoming-sessions__title { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
.upcoming-sessions__title small { color: var(--color-text-2); font-weight: 400; }
.upcoming-sessions__status { color: #16a34a; font-weight: 600; font-size: 0.8125rem; }
.upcoming-sessions__status--todo { color: #d97706; }
@media (max-width: 640px) {
  .upcoming-sessions li { grid-template-columns: 1fr; gap: 2px; }
}
</style>
