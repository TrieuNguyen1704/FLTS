<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppBreadcrumb from '../components/AppBreadcrumb.vue'
import AppState from '../components/AppState.vue'
import MindmapViewer from '../components/MindmapViewer.vue'
import StudyQaAssistant from '../components/StudyQaAssistant.vue'
import { learningObjectService } from '../services/learningObjectService'

const route = useRoute()
const object = ref(null)
const loading = ref(true)
const error = ref('')
const completed = ref(false)
const selectedNode = ref(null)

const contextLabel = computed(() => selectedNode.value?.label || object.value?.mindmap?.root?.label || object.value?.title || '')
const contextHint = computed(() => {
  if (selectedNode.value) {
    const parts = [selectedNode.value.label, selectedNode.value.summary].filter(Boolean)
    return `Mindmap "${object.value?.title || ''}" — Nhánh đang chọn: ${parts.join(' — ')}`
  }
  const root = object.value?.mindmap?.root
  return root ? `Mindmap "${object.value?.title || ''}": ${root.label}` : ''
})

/** Tải dữ liệu Mindmap và ghi nhận sự kiện sinh viên đã mở học liệu. */
async function load() {
  loading.value = true
  error.value = ''
  try {
    const value = (await learningObjectService.get(route.params.courseId, route.params.objectId)).learning_object
    if (value.type !== 'mindmap') throw new Error('Học liệu này không phải Mindmap.')
    object.value = value
    learningObjectService.trackEvent(route.params.courseId, route.params.objectId, 'learning_object_opened').catch(() => {})
  } catch (e) {
    error.value = e.message || 'Không thể tải Mindmap.'
  } finally {
    loading.value = false
  }
}

/** Ghi nhận sự kiện sinh viên đã hoàn thành việc xem Mindmap. */
async function markCompleted() {
  try {
    await learningObjectService.trackEvent(route.params.courseId, route.params.objectId, 'mindmap_completed')
    completed.value = true
  } catch (e) {
    error.value = e.message || 'Không thể ghi nhận hoàn thành.'
  }
}

onMounted(load)
</script>

<template>
  <AppBreadcrumb :course-id="route.params.courseId" :current="object?.title || 'Mindmap'" />
  <AppState v-if="loading" type="loading" title="Đang tải Mindmap" message="Đang chuẩn bị sơ đồ kiến thức." />
  <AppState v-else-if="error" type="error" title="Không thể mở Mindmap" :message="error" action-label="Thử lại" @action="load" />
  <template v-else>
    <section class="page-heading">
      <div>
        <span class="eyebrow">SƠ ĐỒ TƯ DUY</span>
        <h1>{{ object.title }}</h1>
        <p>{{ object.description || 'Khám phá cấu trúc kiến thức của bài học.' }}</p>
      </div>
    </section>
    <MindmapViewer :root="object.mindmap.root" @select-node="selectedNode = $event" />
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
