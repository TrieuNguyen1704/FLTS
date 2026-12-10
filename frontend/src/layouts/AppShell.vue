<script setup>
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { PhInfo, PhWarning, PhWarningOctagon, PhX } from '@phosphor-icons/vue'
import AppSidebar from '../components/AppSidebar.vue'
import AppTopbar from '../components/AppTopbar.vue'
import { adminService } from '../services/adminService'

// UI-only state for the mobile navigation drawer; it never touches routing or data.
const navOpen = ref(false)
const route = useRoute()
const announcement = ref(null)
const announcementDismissed = ref(false)

watch(() => route.fullPath, () => { navOpen.value = false })

/**
 * Tải thông báo toàn hệ thống từ máy chủ để hiển thị trên banner đầu trang nếu đang bật.
 */
async function loadAnnouncement() {
  try {
    const data = await adminService.announcement()
    if (data?.enabled && data?.message) {
      announcement.value = {
        level: ['info', 'warning', 'danger'].includes(data.level) ? data.level : 'info',
        message: data.message,
      }
    } else {
      announcement.value = null
    }
  } catch {
    // Non-critical banner; ignore errors silently.
  }
}

onMounted(loadAnnouncement)
</script>

<template>
  <div class="app-shell" :class="{ 'app-shell--nav-open': navOpen }" @keydown.esc="navOpen = false">
    <AppSidebar @close="navOpen = false" />
    <div class="app-shell__backdrop" aria-hidden="true" @click="navOpen = false" />
    <div class="app-shell__content">
      <div
        v-if="announcement && !announcementDismissed"
        class="system-banner"
        :class="`system-banner--${announcement.level}`"
        role="status"
      >
        <div class="system-banner__body">
          <PhWarningOctagon v-if="announcement.level === 'danger'" :size="18" class="system-banner__icon" />
          <PhWarning v-else-if="announcement.level === 'warning'" :size="18" class="system-banner__icon" />
          <PhInfo v-else :size="18" class="system-banner__icon" />
          <span>{{ announcement.message }}</span>
        </div>
        <button
          type="button"
          class="system-banner__close"
          aria-label="Đóng thông báo"
          @click="announcementDismissed = true"
        >
          <PhX :size="16" />
        </button>
      </div>
      <AppTopbar :nav-open="navOpen" @toggle-nav="navOpen = !navOpen" />
      <main class="page-content"><slot /></main>
    </div>
  </div>
</template>

<style scoped>
.system-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 20px;
  border-bottom: 1px solid var(--color-border);
  font-size: 0.875rem;
  font-weight: 500;
}
.system-banner--info {
  background: var(--color-accent-subtle);
  color: var(--color-accent-active);
  border-bottom-color: var(--color-accent-border);
}
.system-banner--warning {
  background: var(--color-warning-bg);
  color: var(--color-warning);
  border-bottom-color: var(--color-warning-border);
}
.system-banner--danger {
  background: var(--color-danger-bg);
  color: var(--color-danger);
  border-bottom-color: var(--color-danger-border);
}
.system-banner__body {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}
.system-banner__icon {
  flex-shrink: 0;
}
.system-banner__close {
  border: 0;
  background: transparent;
  color: inherit;
  cursor: pointer;
  padding: 4px;
  border-radius: 4px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  opacity: 0.75;
}
.system-banner__close:hover {
  opacity: 1;
}
</style>
