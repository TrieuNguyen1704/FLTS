<script setup>
defineProps({ title: { type: String, default: '' }, description: { type: String, default: '' } })
</script>
<template>
  <header class="page-heading">
    <div class="page-heading__text">
      <h1><slot name="title">{{ title }}</slot></h1>
      <p v-if="description || $slots.description"><slot name="description">{{ description }}</slot></p>
    </div>
    <div v-if="$slots.actions" class="page-heading__actions"><slot name="actions" /></div>
  </header>
</template>
