<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppBreadcrumb from '../components/AppBreadcrumb.vue'
import AppState from '../components/AppState.vue'
import SlidePlayer from '../components/SlidePlayer.vue'
import StudyQaAssistant from '../components/StudyQaAssistant.vue'
import { learningObjectService } from '../services/learningObjectService'

const route = useRoute()
const object = ref(null)
const loading = ref(true)
const error = ref('')
const completed = ref(false)
const currentSlide = ref(null)

const contextLabel = computed(() => currentSlide.value?.title || object.value?.title || '')
const contextHint = computed(() => {
  if (!currentSlide.value) return object.value?.title || ''
  const bullets = (currentSlide.value.bullet_points || []).slice(0, 4).join('; ')
  return `Slide "${currentSlide.value.title}": ${bullets}`
})

/** Tải dữ liệu bài giảng Slide và ghi nhận sự kiện sinh viên đã mở học liệu. */
async function load() {
  loading.value = true
  error.value = ''
  try {
    const value = (await learningObjectService.get(route.params.courseId, route.params.objectId)).learning_object
    if (value.type !== 'slide') throw new Error('Học liệu này không phải bài giảng Slide.')
    object.value = value
    learningObjectService.trackEvent(route.params.courseId, route.params.objectId, 'learning_object_opened').catch(() => {})
  } catch (e) {
    error.value = e.message || 'Không thể tải bài giảng.'
  } finally {
    loading.value = false
  }
}

/** Ghi nhận sự kiện sinh viên đã hoàn thành bài giảng Slide. */
async function markCompleted() {
  try {
    await learningObjectService.trackEvent(route.params.courseId, route.params.objectId, 'slide_completed')
    completed.value = true
  } catch (e) {
    error.value = e.message || 'Không thể ghi nhận hoàn thành.'
  }
}

onMounted(load)
</script>

<template>
  <AppBreadcrumb :course-id="route.params.courseId" :current="object?.title || 'Bài giảng'" />
  <AppState v-if="loading" type="loading" title="Đang tải bài giảng" message="Đang chuẩn bị nội dung trình chiếu." />
  <AppState v-else-if="error" type="error" title="Không thể mở bài giảng" :message="error" action-label="Thử lại" @action="load" />
  <template v-else>
    <section class="page-heading">
      <div>
        <span class="eyebrow">BÀI GIẢNG TƯƠNG TÁC</span>
        <h1>{{ object.title }}</h1>
        <p>{{ object.description || 'Nội dung chuẩn bị trước giờ học.' }}</p>
      </div>
    </section>
    <SlidePlayer :slides="object.slides.slides" :show-speaker-notes="false" @slide-change="currentSlide = $event" />
    <button class="complete-button" :disabled="completed" @click="markCompleted">
      {{ completed ? 'Đã ghi nhận hoàn thành' : 'Đánh dấu đã hoàn thành' }}
    </button>
    <StudyQaAssistant
      :course-id="route.params.courseId"
      :learning-object-title="object.title"
      :context-label="contextLabel"
      :context-hint="contextHint"
    />
  </template>
</template>

<style scoped>
.complete-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 40px;
  margin: 20px 0 0;
  border: 1px solid transparent;
  border-radius: var(--radius-sm);
  padding: 8px 18px;
  background: var(--color-accent);
  color: var(--color-on-accent);
  font-size: .875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background-color .15s ease, transform .12s var(--ease);
}
.complete-button:hover:not(:disabled) { background: var(--color-accent-hover); transform: translateY(-1px); }
.complete-button:active:not(:disabled) { transform: scale(.98); }
.complete-button:disabled { border-color: var(--color-success-border); background: var(--color-success-bg); color: var(--color-success); opacity: 1; cursor: default; }
</style>
