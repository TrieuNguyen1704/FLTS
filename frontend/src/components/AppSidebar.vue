<script setup>
import BrandLogo from './BrandLogo.vue'
import { computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { PhBooks, PhCalendarDots, PhChartBar, PhClockCounterClockwise, PhGear, PhPulse, PhSquaresFour, PhTrophy, PhUsers, PhX } from '@phosphor-icons/vue'
import { authStore } from '../stores/auth'
import { pendingUsers, refreshAdminAlerts } from '../stores/adminAlerts'

defineEmits(['close'])

const route = useRoute()

const icons = {
  dashboard: PhSquaresFour,
  book: PhBooks,
  users: PhUsers,
  progress: PhChartBar,
  history: PhClockCounterClockwise,
  operations: PhPulse,
  ranking: PhTrophy,
  calendar: PhCalendarDots,
  settings: PhGear,
}

// Re-check on every admin page change so the badge never needs F5.
watch(() => route.path, () => { if (authStore.role.value === 'admin') refreshAdminAlerts() }, { immediate: true })

const navigation = computed(() => {
  if (authStore.role.value === 'student') {
    return [
      { label: 'Khóa học của tôi', to: { name: 'student-dashboard' }, icon: 'book' },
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
      { label: 'Tài khoản', to: { name: 'admin-users' }, icon: 'users', badge: pendingUsers.value },
      { label: 'Khóa học', to: { name: 'admin-courses' }, icon: 'book' },
      { label: 'Vận hành & Hàng đợi', to: { name: 'admin-operations' }, icon: 'operations' },
      { label: 'Cài đặt & Hạn mức', to: { name: 'admin-settings' }, icon: 'settings' },
      { label: 'Lịch sử quản trị', to: { name: 'admin-audit-logs' }, icon: 'history' },
    ]
  }
  return []
})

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

    <p class="sidebar__caption">Menu</p>

    <nav class="sidebar__nav" aria-label="Menu chính">
      <RouterLink v-for="item in navigation" :key="item.label" :to="item.to" class="sidebar__link">
        <span class="sidebar__icon" aria-hidden="true">
          <component :is="icons[item.icon]" :size="20" />
        </span>
        <span class="sidebar__label">{{ item.label }}</span>
        <span v-if="item.badge > 0" class="sidebar__badge" :aria-label="`${item.badge} chờ duyệt`">{{ item.badge }}</span>
      </RouterLink>
    </nav>

    <p class="sidebar__footer">Flipped Learning Teaching System</p>
  </aside>
</template>

<style scoped>
.sidebar__label {
  flex: 1;
  min-width: 0;
}
.sidebar__badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 20px;
  height: 20px;
  padding: 0 6px;
  border-radius: 999px;
  background: var(--color-danger);
  color: #ffffff;
  font-size: 0.72rem;
  font-weight: 700;
  line-height: 1;
}
</style>
