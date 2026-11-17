<script setup>
import { computed } from 'vue'

// Learning activity per day as a 26-week grid (Monday first, oldest week on the left).
const props = defineProps({
  days: { type: Array, default: () => [] }, // [{ date: 'YYYY-MM-DD', count }]
  weeks: { type: Number, default: 26 },
})

const grid = computed(() => {
  const counts = new Map(props.days.map((day) => [day.date, day.count]))
  const today = new Date()
  const start = new Date(today)
  start.setDate(today.getDate() - ((today.getDay() + 6) % 7) - (props.weeks - 1) * 7)
  const weeks = []
  for (let week = 0; week < props.weeks; week += 1) {
    const days = []
    for (let day = 0; day < 7; day += 1) {
      const date = new Date(start)
      date.setDate(start.getDate() + week * 7 + day)
      const key = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
      const count = counts.get(key) || 0
      days.push({ key, count, future: date > today, level: count === 0 ? 0 : count < 3 ? 1 : count < 6 ? 2 : count < 10 ? 3 : 4 })
    }
    const month = days[0].key.slice(5, 7)
    weeks.push({ days, label: week === 0 || weeks[week - 1].days[0].key.slice(5, 7) !== month ? `Th${Number(month)}` : '' })
  }
  return weeks
})
</script>

<template>
  <div class="heatmap" role="img" :aria-label="`Lịch hoạt động: ${days.length} ngày có học trong ${weeks} tuần`">
    <div class="heatmap__months" :style="{ gridTemplateColumns: `repeat(${weeks}, 14px)` }">
      <span v-for="(week, index) in grid" :key="index">{{ week.label }}</span>
    </div>
    <div class="heatmap__grid" :style="{ gridTemplateColumns: `repeat(${weeks}, 14px)` }">
      <div v-for="(week, index) in grid" :key="index" class="heatmap__week">
        <span
          v-for="day in week.days"
          :key="day.key"
          class="heatmap__day"
          :class="[`heatmap__day--${day.level}`, { 'heatmap__day--future': day.future }]"
          :title="`${day.key}: ${day.count} hoạt động`"
        />
      </div>
    </div>
  </div>
  <p class="heatmap__legend">Ít <span v-for="level in 5" :key="level" class="heatmap__day" :class="`heatmap__day--${level - 1}`" /> Nhiều</p>
</template>

<style scoped>
.heatmap { overflow-x: auto; padding-bottom: 6px; }
.heatmap__months, .heatmap__grid { display: grid; gap: 3px; width: max-content; }
.heatmap__months span { font-size: 0.7rem; color: var(--color-text-2); white-space: nowrap; height: 16px; }
.heatmap__week { display: grid; grid-template-rows: repeat(7, 14px); gap: 3px; }
.heatmap__day { display: inline-block; width: 14px; height: 14px; border-radius: 50%; background: var(--color-border); }
.heatmap__day--1 { background: #14532d; }
.heatmap__day--2 { background: #15803d; }
.heatmap__day--3 { background: #22c55e; }
.heatmap__day--4 { background: #4ade80; }
.heatmap__day--future { opacity: 0.25; }
.heatmap__legend { display: flex; gap: 4px; align-items: center; margin: 10px 0 0; color: var(--color-text-2); font-size: 0.8rem; }
</style>
