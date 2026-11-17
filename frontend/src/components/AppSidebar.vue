<script setup>
import BrandLogo from './BrandLogo.vue'
import { computed } from 'vue'
import { PhBooks, PhCalendarDots, PhChartBar, PhClockCounterClockwise, PhSquaresFour, PhTrophy, PhUsers, PhX } from '@phosphor-icons/vue'
import { useRoute, useRouter } from 'vue-router'
import { authStore } from '../stores/auth'

defineEmits(['close'])

const route = useRoute()
const router = useRouter()

const icons = {
  dashboard: PhSquaresFour,
  book: PhBooks,
  users: PhUsers,
  progress: PhChartBar,
  history: PhClockCounterClockwise,
  ranking: PhTrophy,
  calendar: PhCalendarDots,
}

const navigation = computed(() => {
  if (authStore.role.value === 'student') {
    return [
      { label: 'Khóa học của tôi', to: { name: 'student-dashboard' }, icon: 'book', activePrefixes: ['/student/courses'] },
      { label: 'Tiến độ học tập', to: { name: 'student-progress' }, icon: 'progress' },
      { label: 'Lịch học', to: { name: 'calendar' }, icon: 'calendar' },
      { label: 'Xếp hạng', to: { name: 'ranking' }, icon: 'ranking' },
    ]
  }
  if (authStore.role.value === 'lecturer') {
    return [
      { label: 'Tổng quan', to: { name: 'lecturer-dashboard' }, icon: 'dashboard' },
      { label: 'Khóa học & Học liệu', to: { name: 'course-management' }, icon: 'book' },
      { label: 'Lịch dạy', to: { name: 'calendar' }, icon: 'calendar' },
      { label: 'Xếp hạng lớp', to: { name: 'ranking' }, icon: 'ranking' },
    ]
  }
  if (authStore.role.value === 'admin') {
    return [
      { label: 'Tổng quan', to: { name: 'admin-dashboard' }, icon: 'dashboard' },
      { label: 'Tài khoản', to: { name: 'admin-users' }, icon: 'users' },
      { label: 'Lịch sử quản trị', to: { name: 'admin-audit-logs' }, icon: 'history' },
    ]
  }
  return []
})

function isActive(item) {
  const base = router.resolve(item.to).path
  return [base, ...(item.activePrefixes || [])].some(
    (p) => route.path === p || route.path.startsWith(p + '/'),
  )
}

const homeRoute = computed(() => {
  if (authStore.role.value === 'student') return { name: 'student-dashboard' }
  if (authStore.role.value === 'lecturer') return { name: 'lecturer-dashboard' }
  if (authStore.role.value === 'admin') return { name: 'admin-dashboard' }
  return { name: 'access-unavailable' }
})

const workspaceLabel = computed(() => {
  if (authStore.role.value === 'student') return 'Không gian học tập'
  if (authStore.role.value === 'lecturer') return 'Không gian giảng viên'
  if (authStore.role.value === 'admin') return 'Quản trị hệ thống'
  return 'FLTS'
})
</script>

<template>
  <aside id="app-sidebar" class="sidebar" aria-label="Điều hướng chính">
    <div class="sidebar__header">
      <RouterLink class="brand" :to="homeRoute">
        <BrandLogo :size="32" />
        <span class="brand__text">FLTS<small>{{ workspaceLabel }}</small></span>
      </RouterLink>
      <button class="icon-button sidebar__close" type="button" aria-label="Đóng menu" @click="$emit('close')">
        <PhX :size="20" />
      </button>
    </div>

    <nav class="sidebar__nav" aria-label="Menu chính">
      <RouterLink v-for="item in navigation" :key="item.label" :to="item.to" class="sidebar__link" :class="{ 'router-link-active': isActive(item) }">
        <span class="sidebar__icon" aria-hidden="true">
          <component :is="icons[item.icon]" :size="20" />
        </span>
        <span>{{ item.label }}</span>
      </RouterLink>
    </nav>

    <p class="sidebar__footer">Flipped Learning Teaching System</p>
  </aside>
</template>
