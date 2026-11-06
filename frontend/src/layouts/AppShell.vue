<script setup>
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppSidebar from '../components/AppSidebar.vue'
import AppTopbar from '../components/AppTopbar.vue'

// UI-only state for the mobile navigation drawer; it never touches routing or data.
const navOpen = ref(false)
const route = useRoute()
watch(() => route.fullPath, () => { navOpen.value = false })
</script>

<template>
  <div class="app-shell" :class="{ 'app-shell--nav-open': navOpen }" @keydown.esc="navOpen = false">
    <AppSidebar @close="navOpen = false" />
    <div class="app-shell__backdrop" aria-hidden="true" @click="navOpen = false" />
    <div class="app-shell__content">
      <AppTopbar :nav-open="navOpen" @toggle-nav="navOpen = !navOpen" />
      <main class="page-content"><slot /></main>
    </div>
  </div>
</template>
