<script setup>
import BrandLogo from './BrandLogo.vue'
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { PhList, PhMoon, PhSignOut, PhSun } from '@phosphor-icons/vue'
import { authStore } from '../stores/auth'
import { toast } from '../stores/toast'
import { activeTheme, toggleTheme } from '../utils/theme'
import BackgroundTaskCenter from './BackgroundTaskCenter.vue'

defineProps({ navOpen: Boolean })
defineEmits(['toggle-nav'])

const router = useRouter()

/**
 * Đăng xuất tài khoản hiện tại, hiển thị thông báo và chuyển về trang đăng nhập.
 */
async function signOut() {
  await authStore.logout()
  toast.show('Bạn đã đăng xuất khỏi hệ thống.')
  router.push({ name: 'login' })
}

/**
 * Chuyển đổi mã vai trò thành nhãn hiển thị tiếng Việt tương ứng.
 */
function roleLabel(role) {
  if (role === 'admin') return 'Quản trị viên'
  if (role === 'lecturer') return 'Giảng viên'
  if (role === 'student') return 'Sinh viên'
  return role || 'Người dùng'
}

const userInitial = computed(() => {
  const name = authStore.user.value?.name || ''
  if (!name) return 'U'
  const parts = name.trim().split(/\s+/)
  if (parts.length === 1) return parts[0].charAt(0).toUpperCase()
  return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase()
})

const themeLabel = computed(() => (activeTheme.value === 'dark' ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối'))
</script>

<template>
  <header class="topbar">
    <div class="topbar__left">
      <button
        class="icon-button topbar__menu"
        type="button"
        aria-controls="app-sidebar"
        :aria-expanded="navOpen"
        aria-label="Mở menu điều hướng"
        @click="$emit('toggle-nav')"
      >
        <PhList :size="22" />
      </button>
      <span class="brand topbar__brand"><BrandLogo :size="28" />FLTS</span>
    </div>

    <div class="topbar__right">
      <BackgroundTaskCenter />

      <button class="icon-button" type="button" :aria-label="themeLabel" :title="themeLabel" @click="toggleTheme">
        <PhSun v-if="activeTheme === 'dark'" :size="20" />
        <PhMoon v-else :size="20" />
      </button>

      <div class="topbar__account">
        <RouterLink class="topbar__profile" :to="{ name: 'account' }" title="Tài khoản của tôi">
          <img v-if="authStore.user.value?.avatar_url" class="avatar avatar--image" :src="authStore.user.value.avatar_url" alt="" />
          <div v-else class="avatar" aria-hidden="true">{{ userInitial }}</div>
          <div class="topbar__identity">
            <strong>{{ authStore.user.value?.name }}</strong>
            <span>{{ roleLabel(authStore.user.value?.role) }}</span>
          </div>
        </RouterLink>
        <button class="icon-button" type="button" aria-label="Đăng xuất" title="Đăng xuất" @click="signOut">
          <PhSignOut :size="20" />
        </button>
      </div>
    </div>
  </header>
</template>
