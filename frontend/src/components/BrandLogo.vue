<script setup>
// FLTS brand mark from flts-logo/ (served from public/logo). The icon reads on light and dark
// surfaces; the horizontal logo has a dark-ink and a white version, swapped by the active theme
// (or forced white with onDark for permanently dark panels such as the login hero).
defineProps({
  variant: { type: String, default: 'icon', validator: (value) => ['icon', 'full'].includes(value) },
  onDark: Boolean,
  size: { type: Number, default: 30 },
})
</script>

<template>
  <img
    v-if="variant === 'icon'"
    class="brand-logo brand-logo--icon"
    src="/logo/flts-icon.svg"
    alt=""
    :width="size"
    :height="size"
    aria-hidden="true"
  />
  <span v-else class="brand-logo brand-logo--full" :class="{ 'brand-logo--on-dark': onDark }" role="img" aria-label="FLTS – Flipped Learning Teaching System">
    <img class="brand-logo__ink" src="/logo/flts-logo-horizontal.svg" alt="" :height="size" aria-hidden="true" />
    <img class="brand-logo__white" src="/logo/flts-logo-horizontal-white.svg" alt="" :height="size" aria-hidden="true" />
  </span>
</template>

<style scoped>
.brand-logo--icon { display: block; flex: none; }
.brand-logo--full { display: inline-flex; line-height: 0; }
.brand-logo--full img { width: auto; }
.brand-logo__white { display: none; }
.brand-logo--on-dark .brand-logo__ink { display: none; }
.brand-logo--on-dark .brand-logo__white { display: block; }
/* The dark-theme swap lives in main.css: it depends on the theme attribute on <html>. */
</style>
