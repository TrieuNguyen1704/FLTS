<script>
import { reactive } from 'vue'

// Module scope: one lookup per course per page load, shared by every page that shows the breadcrumb.
const names = reactive({})
const pending = new Set()
</script>

<script setup>
import { computed, watch } from 'vue'
import { authStore } from '../stores/auth'
import { courseService } from '../services/courseService'

// "Khóa học › <tên khóa> › <mục> › <trang hiện tại>". The root and course links follow the viewer's role.
const props = defineProps({
  courseId: { type: [String, Number], required: true },
  courseName: { type: String, default: '' }, // a page that already has the course passes it, so a rename shows at once
  section: { type: Object, default: null }, // { label, to }
  current: { type: String, default: '' },
})

watch(() => props.courseName, (name) => { if (name) names[String(props.courseId)] = name }, { immediate: true })

watch(() => String(props.courseId), (id) => {
  if (!id || id in names || pending.has(id)) return
  pending.add(id)
  courseService.get(id)
    .then(({ course }) => { names[id] = course.name })
    .catch(() => {})
    .finally(() => pending.delete(id))
}, { immediate: true })

const items = computed(() => {
  const id = String(props.courseId)
  const student = authStore.role.value === 'student'
  const list = [
    student ? { label: 'Khóa học của tôi', to: { name: 'student-dashboard' } } : { label: 'Khóa học', to: { name: 'course-management' } },
    { label: names[id] || 'Khóa học', to: student ? { name: 'student-course', params: { courseId: id } } : { name: 'course-detail', params: { id } } },
  ]
  if (props.section) list.push(props.section)
  if (props.current) list.push({ label: props.current })
  return list
})
</script>

<template>
  <nav class="breadcrumb" aria-label="Vị trí trang">
    <ol>
      <li v-for="(item, index) in items" :key="index">
        <span v-if="index === items.length - 1" aria-current="page">{{ item.label }}</span>
        <RouterLink v-else :to="item.to">{{ item.label }}</RouterLink>
      </li>
    </ol>
  </nav>
</template>

<style scoped>
.breadcrumb { margin-bottom: var(--space-4); font-size: var(--font-size-sm); }
.breadcrumb ol { display: flex; flex-wrap: wrap; gap: var(--space-1) 0; margin: 0; padding: 0; list-style: none; }
.breadcrumb li { display: flex; align-items: center; min-width: 0; color: var(--color-text-2); }
.breadcrumb li + li::before { content: '›'; margin: 0 var(--space-2); color: var(--color-text-3); }
.breadcrumb a { border-radius: var(--radius-sm); color: var(--color-text-2); font-weight: var(--font-weight-regular); text-decoration: none; }
.breadcrumb a:hover, .breadcrumb a:focus-visible { color: var(--color-text); text-decoration: underline; }
.breadcrumb a:focus-visible { outline: 2px solid var(--color-accent); outline-offset: 2px; }
.breadcrumb [aria-current='page'] { overflow: hidden; max-width: 42ch; color: var(--color-text); font-weight: var(--font-weight-semibold); text-overflow: ellipsis; white-space: nowrap; }
</style>
