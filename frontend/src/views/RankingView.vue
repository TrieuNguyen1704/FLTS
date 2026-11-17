<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { PhCards, PhCrown, PhEye, PhEyeSlash, PhFire, PhMedal } from '@phosphor-icons/vue'
import AppState from '../components/AppState.vue'
import { authService } from '../services/authService'
import { classSectionService } from '../services/classSectionService'
import { rankingService } from '../services/rankingService'
import { authStore } from '../stores/auth'
import { toast } from '../stores/toast'

const isStudent = computed(() => authStore.role.value === 'student')
const loading = ref(true)
const activity = ref(null)
const courses = ref([])
const courseId = ref(null)
const sectionId = ref(null)
const period = ref('week')
const board = ref(null)
const boardLoading = ref(false)
const savingToggle = ref(false)

const course = computed(() => courses.value.find((item) => item.id === courseId.value) || null)
const sections = computed(() => course.value?.class_sections || [])
const hiddenByMe = computed(() => Boolean(authStore.user.value?.profile?.ranking_anonymous))
const meOutsideTop = computed(() => board.value?.me && !board.value.rows.some((row) => row.is_me))

// 26 weeks of activity, Monday first, oldest column on the left.
const HEATMAP_WEEKS = 26
const heatmap = computed(() => {
  const counts = new Map((activity.value?.heatmap || []).map((day) => [day.date, day.count]))
  const today = new Date()
  const start = new Date(today)
  start.setDate(today.getDate() - ((today.getDay() + 6) % 7) - (HEATMAP_WEEKS - 1) * 7)
  const weeks = []
  for (let week = 0; week < HEATMAP_WEEKS; week += 1) {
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

function initials(name) {
  return (name || '?').trim().split(/\s+/).slice(-2).map((part) => part[0]).join('').toUpperCase()
}

async function loadBoard() {
  if (!courseId.value) return
  boardLoading.value = true
  try {
    board.value = await rankingService.ranking(courseId.value, { period: period.value, classSectionId: isStudent.value ? null : sectionId.value })
  } catch (error) {
    board.value = null
    toast.show(error.message || 'Không thể tải bảng xếp hạng.', 'error')
  } finally {
    boardLoading.value = false
  }
}

async function toggleAnonymous() {
  savingToggle.value = true
  try {
    const data = await authService.updateProfile({ name: authStore.user.value.name, ranking_anonymous: !hiddenByMe.value })
    authStore.setUser(data.user)
    toast.show(hiddenByMe.value ? 'Bạn đang ẩn danh trên bảng xếp hạng.' : 'Tên của bạn đã hiện lại trên bảng xếp hạng.')
    await loadBoard()
  } catch (error) {
    toast.show(error.message || 'Không thể đổi chế độ ẩn danh.', 'error')
  } finally {
    savingToggle.value = false
  }
}

async function toggleRankingEnabled() {
  const section = sections.value.find((item) => item.id === sectionId.value)
  if (!section) return
  savingToggle.value = true
  try {
    const data = await classSectionService.update(courseId.value, section.id, { ranking_enabled: !board.value.enabled })
    section.ranking_enabled = data.class_section.ranking_enabled
    toast.show(section.ranking_enabled ? 'Sinh viên lớp này đã thấy bảng xếp hạng.' : 'Đã ẩn bảng xếp hạng với sinh viên lớp này.')
    await loadBoard()
  } catch (error) {
    toast.show(error.message || 'Không thể đổi cài đặt bảng xếp hạng.', 'error')
  } finally {
    savingToggle.value = false
  }
}

watch(courseId, () => {
  sectionId.value = sections.value[0]?.id ?? null
  loadBoard()
})
watch([sectionId, period], loadBoard)

onMounted(async () => {
  try {
    const [scope, summary] = await Promise.all([
      rankingService.courses(),
      isStudent.value ? rankingService.activity() : Promise.resolve(null),
    ])
    courses.value = scope.courses
    activity.value = summary
    courseId.value = courses.value[0]?.id ?? null
  } catch (error) {
    toast.show(error.message || 'Không thể tải trang xếp hạng.', 'error')
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <section class="page-heading">
    <div>
      <span class="eyebrow">XẾP HẠNG</span>
      <h1>{{ isStudent ? 'Xếp hạng & hoạt động học tập' : 'Xếp hạng lớp học phần' }}</h1>
      <p>{{ isStudent ? 'Điểm đến từ việc học thật: làm quiz, ôn flashcard, xem hết mindmap và slide. Học đều mỗi ngày để tăng hệ số.' : 'Theo dõi mức độ học đều của sinh viên trong từng lớp học phần.' }}</p>
    </div>
  </section>

  <AppState v-if="loading" type="loading" title="Đang tải" message="Đang tổng hợp hoạt động học tập." />

  <template v-else>
    <div v-if="isStudent && activity" class="ranking-grid">
      <article class="ranking-card stats-card">
        <div class="stat">
          <span class="stat__value"><PhFire :size="28" weight="fill" class="flame" /> {{ activity.streak }}</span>
          <span class="stat__label">Chuỗi ngày học</span>
        </div>
        <div class="stat">
          <span class="ring" :style="{ '--progress': `${Math.min(100, (activity.today.cards_reviewed / activity.today.card_goal) * 100)}%` }">
            <span>{{ activity.today.cards_reviewed }}/{{ activity.today.card_goal }}</span>
          </span>
          <span class="stat__label"><PhCards :size="16" /> Thẻ đã ôn hôm nay</span>
        </div>
        <div class="points">
          <p class="points__label">Điểm tháng này</p>
          <p class="points__value">{{ activity.month_points }}</p>
          <p class="points__label">Hệ số hôm nay</p>
          <p class="points__formula">1 + <PhFire :size="16" weight="fill" class="flame" /> {{ (activity.today.multiplier - 1).toFixed(1) }} = <strong>{{ activity.today.multiplier.toFixed(1) }}</strong> <small>(tối đa {{ activity.rules.max_multiplier }})</small></p>
          <p class="points__label">Điểm hôm nay</p>
          <p class="points__formula">{{ activity.today.raw_points }} × {{ activity.today.multiplier.toFixed(1) }} = <strong>{{ activity.today.points }}</strong></p>
          <p class="points__hint">Tính lại từ đầu sau {{ activity.month_resets_in_days }} ngày.</p>
        </div>
      </article>

      <article class="ranking-card">
        <h2>Hoạt động 6 tháng gần đây</h2>
        <div class="heatmap" role="img" :aria-label="`Lịch hoạt động: ${activity.heatmap.length} ngày có học trong 6 tháng`">
          <div class="heatmap__months">
            <span v-for="(week, index) in heatmap" :key="index">{{ week.label }}</span>
          </div>
          <div class="heatmap__grid">
            <div v-for="(week, index) in heatmap" :key="index" class="heatmap__week">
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
        <details class="rules">
          <summary>Cách tính điểm</summary>
          <ul>
            <li>Quiz và bài kiểm tra flashcard: điểm ÷ 10 (tối đa 10), {{ activity.rules.attempts_per_day }} lần đầu mỗi ngày.</li>
            <li>Mỗi thẻ flashcard ôn: 1 điểm, tối đa {{ activity.rules.daily_card_cap }} thẻ/ngày.</li>
            <li>Xem hết mindmap hoặc slide: {{ activity.rules.completion_points }} điểm, 1 lần/học liệu/ngày.</li>
            <li>Hệ số: 1 + {{ activity.rules.streak_step }} cho mỗi ngày học liên tiếp, tối đa {{ activity.rules.max_multiplier }}.</li>
          </ul>
        </details>
      </article>
    </div>

    <article class="ranking-card board">
      <header class="board__header">
        <div>
          <h2>Bảng xếp hạng</h2>
          <p v-if="board">{{ board.class_section.name }} · {{ period === 'week' ? '7 ngày gần nhất' : 'Tháng này' }}</p>
        </div>
        <div class="board__filters">
          <select v-if="courses.length > 1" v-model="courseId" aria-label="Khóa học">
            <option v-for="item in courses" :key="item.id" :value="item.id">{{ item.name }}</option>
          </select>
          <select v-if="!isStudent && sections.length > 1" v-model="sectionId" aria-label="Lớp học phần">
            <option v-for="item in sections" :key="item.id" :value="item.id">{{ item.name }}</option>
          </select>
          <div class="segmented" role="group" aria-label="Khoảng thời gian">
            <button type="button" :class="{ active: period === 'week' }" @click="period = 'week'">7 ngày</button>
            <button type="button" :class="{ active: period === 'month' }" @click="period = 'month'">Tháng này</button>
          </div>
        </div>
      </header>

      <AppState v-if="!courses.length" title="Chưa có lớp nào" :message="isStudent ? 'Tham gia một khóa học để xem bảng xếp hạng của lớp.' : 'Tạo khóa học và lớp học phần để xem bảng xếp hạng.'" />
      <AppState v-else-if="boardLoading && !board" type="loading" title="Đang tải" message="Đang tính điểm của lớp." />
      <template v-else-if="board">
        <label v-if="board.viewer_is_lecturer" class="board__switch">
          <input type="checkbox" :checked="board.enabled" :disabled="savingToggle" @change="toggleRankingEnabled" />
          <span>Hiển thị bảng xếp hạng cho sinh viên lớp này</span>
        </label>
        <AppState v-if="!board.enabled && !board.viewer_is_lecturer" title="Bảng xếp hạng đang tắt" message="Giảng viên đã tắt bảng xếp hạng của lớp này." />
        <AppState v-else-if="!board.rows.length" title="Chưa có sinh viên" message="Lớp này chưa có sinh viên nào." />
        <ol v-else class="board__list">
          <li v-for="row in board.rows" :key="`${row.rank}-${row.user_id ?? row.name}`" class="board__row" :class="{ 'board__row--me': row.is_me }">
            <span class="board__rank">
              <PhCrown v-if="row.rank === 1" :size="22" weight="fill" class="rank-gold" />
              <PhMedal v-else-if="row.rank <= 3" :size="22" weight="fill" :class="row.rank === 2 ? 'rank-silver' : 'rank-bronze'" />
              <template v-else>{{ row.rank }}</template>
            </span>
            <img v-if="row.avatar_url" class="board__avatar" :src="row.avatar_url" alt="" />
            <span v-else class="board__avatar board__avatar--empty" aria-hidden="true">{{ row.user_id || row.is_me ? initials(row.name) : '?' }}</span>
            <span class="board__name">
              {{ row.name }}
              <small v-if="row.is_me">(bạn)</small>
              <small v-if="board.viewer_is_lecturer && row.anonymous" class="badge-anon">ẩn danh với lớp</small>
            </span>
            <span class="board__points"><strong>{{ row.points }}</strong><small>điểm</small></span>
          </li>
        </ol>
        <div v-if="board.me && isStudent && board.enabled" class="board__me">
          <span class="board__rank">{{ board.me.rank }}</span>
          <span class="board__name">
            <template v-if="meOutsideTop">Hạng của bạn: {{ board.me.rank }}/{{ board.student_count }} · </template>
            Bạn đang ở top {{ board.me_top_percent }}% của lớp
          </span>
          <span class="board__points"><strong>{{ board.me.points }}</strong><small>điểm</small></span>
          <button type="button" class="link-button board__anon" :disabled="savingToggle" @click="toggleAnonymous">
            <PhEye v-if="hiddenByMe" :size="18" /><PhEyeSlash v-else :size="18" />
            {{ hiddenByMe ? 'Hiện tên tôi' : 'Ẩn danh tôi' }}
          </button>
        </div>
      </template>
    </article>
  </template>
</template>

<style scoped>
.ranking-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 20px; margin-bottom: 20px; }
.ranking-card { border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); padding: 22px; background: var(--color-surface); min-width: 0; }
.ranking-card h2 { margin: 0 0 14px; font-size: 1.0625rem; }
.stats-card { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
.stat { display: grid; gap: 8px; justify-items: center; align-content: center; text-align: center; }
.stat__value { display: inline-flex; gap: 6px; align-items: center; font-size: 2rem; font-weight: 800; }
.stat__label { display: inline-flex; gap: 4px; align-items: center; color: var(--color-text-2); font-size: 0.875rem; }
.flame { color: #f97316; }
.ring { display: grid; width: 76px; height: 76px; place-items: center; border-radius: 50%; background: conic-gradient(var(--color-accent) var(--progress), var(--color-border) 0); }
.ring > span { display: grid; width: 62px; height: 62px; place-items: center; border-radius: 50%; background: var(--color-surface); font-weight: 700; font-size: 0.9rem; }
.points { grid-column: 1 / -1; display: grid; gap: 2px; padding-top: 14px; border-top: 1px solid var(--color-border); }
.points p { margin: 0; }
.points__label { color: var(--color-text-2); font-size: 0.8125rem; margin-top: 8px !important; }
.points__value { font-size: 1.75rem; font-weight: 800; }
.points__formula { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
.points__formula strong { color: #f97316; }
.points__formula small, .points__hint { color: var(--color-text-2); font-size: 0.8rem; }
.heatmap { overflow-x: auto; padding-bottom: 6px; }
.heatmap__months, .heatmap__grid { display: grid; grid-template-columns: repeat(26, 14px); gap: 3px; width: max-content; }
.heatmap__months span { font-size: 0.7rem; color: var(--color-text-2); white-space: nowrap; height: 16px; }
.heatmap__week { display: grid; grid-template-rows: repeat(7, 14px); gap: 3px; }
.heatmap__day { display: inline-block; width: 14px; height: 14px; border-radius: 50%; background: var(--color-border); }
.heatmap__day--1 { background: #14532d; }
.heatmap__day--2 { background: #15803d; }
.heatmap__day--3 { background: #22c55e; }
.heatmap__day--4 { background: #4ade80; }
.heatmap__day--future { opacity: 0.25; }
.heatmap__legend { display: flex; gap: 4px; align-items: center; margin: 10px 0 0; color: var(--color-text-2); font-size: 0.8rem; }
.rules { margin-top: 14px; font-size: 0.875rem; }
.rules summary { cursor: pointer; font-weight: 600; }
.rules ul { margin: 8px 0 0; padding-left: 20px; color: var(--color-text-2); line-height: 1.6; }
.board__header { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: flex-start; margin-bottom: 14px; }
.board__header h2 { margin: 0; }
.board__header p { margin: 4px 0 0; color: var(--color-text-2); font-size: 0.875rem; }
.board__filters { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.board__filters select { max-width: 220px; }
.segmented { display: inline-flex; border: 1px solid var(--color-border); border-radius: 999px; overflow: hidden; }
.segmented button { border: 0; padding: 6px 14px; background: transparent; color: var(--color-text-2); cursor: pointer; font-weight: 600; }
.segmented button.active { background: var(--color-accent); color: #fff; }
.board__switch { display: flex; gap: 10px; align-items: center; margin-bottom: 12px; font-size: 0.9rem; }
.board__list { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.board__row, .board__me { display: grid; grid-template-columns: 36px 40px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 10px 14px; border-radius: var(--radius-md, 10px); background: var(--color-surface-2, rgba(127, 127, 127, 0.06)); }
.board__row--me { outline: 2px solid var(--color-accent); }
.board__me { grid-template-columns: 36px minmax(0, 1fr) auto auto; margin-top: 14px; border: 2px solid var(--color-accent); background: transparent; }
.board__rank { display: grid; place-items: center; font-weight: 700; color: var(--color-text-2); }
.rank-gold { color: #eab308; }
.rank-silver { color: #94a3b8; }
.rank-bronze { color: #c2410c; }
.board__avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; }
.board__avatar--empty { display: grid; place-items: center; background: var(--color-accent-soft); color: var(--color-accent); font-weight: 700; font-size: 0.875rem; }
.board__name { overflow: hidden; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.board__name small { margin-left: 6px; color: var(--color-text-2); font-weight: 500; }
.badge-anon { padding: 1px 6px; border-radius: 999px; background: var(--color-accent-soft); }
.board__points { display: grid; justify-items: end; line-height: 1.1; }
.board__points strong { font-size: 1.125rem; }
.board__points small { color: var(--color-text-2); font-size: 0.75rem; }
.board__anon { display: inline-flex; gap: 6px; align-items: center; font-weight: 600; }
@media (max-width: 640px) {
  .stats-card { grid-template-columns: 1fr; }
  .board__me { grid-template-columns: 36px minmax(0, 1fr) auto; }
  .board__anon { grid-column: 1 / -1; justify-self: start; }
}
</style>
