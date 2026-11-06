<script setup>
import { PhChalkboardTeacher } from '@phosphor-icons/vue'

defineProps({
  course: { type: Object, required: true },
  compact: Boolean,
})
</script>

<template>
  <article class="course-card" :class="{ 'course-card--compact': compact }">
    <div class="course-card__body">
      <span class="course-card__code">{{ course.code }}</span>

      <h3 class="course-card__title" :title="course.name">
        {{ course.name }}
      </h3>

      <p class="course-card__desc">
        {{ course.description || 'Chưa có mô tả cho khóa học này.' }}
      </p>

      <div v-if="course.lecturer" class="course-card__instructor">
        <PhChalkboardTeacher :size="16" aria-hidden="true" />
        <span>{{ course.lecturer.name }}</span>
      </div>
    </div>

    <footer class="course-card__footer">
      <slot />
    </footer>
  </article>
</template>

<style scoped>
.course-card {
  min-height: 210px;
  padding: 0;
  overflow: hidden;
}

.course-card__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  padding: 20px 20px 16px;
}

.course-card__title {
  display: -webkit-box;
  overflow: hidden;
  margin: 0 0 6px;
  color: var(--color-text);
  font-size: 1.0625rem;
  font-weight: 650;
  line-height: 1.35;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.course-card__desc {
  display: -webkit-box;
  flex-grow: 1;
  overflow: hidden;
  margin: 0 0 14px;
  color: var(--color-text-2);
  font-size: 0.875rem;
  line-height: 1.55;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.course-card__instructor {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-top: auto;
  color: var(--color-text-3);
  font-size: 0.8125rem;
}

.course-card__footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin: 0;
  border-top: 1px solid var(--color-border-subtle);
  padding: 10px 14px;
}
</style>
