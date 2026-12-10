<script setup>
import { onBeforeUnmount, onMounted } from 'vue'
import { RouterView, useRoute, useRouter } from 'vue-router'
import AppShell from './layouts/AppShell.vue'
import AppToast from './components/AppToast.vue'
import { SESSION_EXPIRED_EVENT } from './services/api'
import { authStore } from './stores/auth'

const route = useRoute()
const router = useRouter()

// Several requests can fail together; the first one handles the redirect.
let redirecting = false
/** Xử lý sự kiện hết phiên đăng nhập và chuyển hướng về trang login. */
async function onSessionExpired() {
  if (redirecting) return
  redirecting = true
  authStore.expire()
  try {
    if (route.name !== 'login') {
      const redirect = route.meta.requiresAuth ? route.fullPath : undefined
      await router.replace({ name: 'login', query: { reason: 'session-expired', redirect } })
    }
  } finally {
    redirecting = false
  }
}
onMounted(() => window.addEventListener(SESSION_EXPIRED_EVENT, onSessionExpired))
onBeforeUnmount(() => window.removeEventListener(SESSION_EXPIRED_EVENT, onSessionExpired))
</script>

<template>
  <RouterView v-slot="{ Component }">
    <AppShell v-if="route.meta.requiresAuth">
      <component :is="Component" />
    </AppShell>
    <component :is="Component" v-else />
  </RouterView>
  <AppToast />
</template>
