<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import MathText from './MathText.vue'

const props = defineProps({ slides: { type: Array, required: true }, showSpeakerNotes: { type: Boolean, default: true } })
const emit = defineEmits(['slide-change'])
const index = ref(0)
const notesOpen = ref(false)
const player = ref(null)
const current = computed(() => props.slides[index.value] || null)
const progress = computed(() => props.slides.length ? ((index.value + 1) / props.slides.length) * 100 : 0)
/**
 * Chuyển về slide trước đó nếu chưa ở slide đầu tiên.
 */
function previous() { if (index.value > 0) index.value -= 1 }
/**
 * Chuyển sang slide kế tiếp nếu chưa ở slide cuối cùng.
 */
function next() { if (index.value < props.slides.length - 1) index.value += 1 }
/**
 * Xử lý phím mũi tên trái/phải để điều hướng qua lại giữa các slide.
 */
function onKey(event) {
  const tag = event.target?.tagName
  if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || event.target?.isContentEditable) return
  if (event.key === 'ArrowLeft') previous()
  if (event.key === 'ArrowRight') next()
}
watch(current, (slide) => emit('slide-change', slide), { immediate: true })
/**
 * Kích hoạt chế độ toàn màn hình cho trình chiếu slide.
 */
async function fullscreen() { if (player.value?.requestFullscreen) await player.value.requestFullscreen() }
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <section ref="player" class="slide-player" tabindex="0">
    <div class="slide-progress"><span :style="{ width: `${progress}%` }" /></div>
    <article v-if="current" class="slide-stage">
      <span class="slide-number">Slide {{ index + 1 }} / {{ slides.length }}</span>
      <h2><MathText :text="current.title" /></h2>
      <ul><li v-for="(point, pointIndex) in current.bullet_points" :key="pointIndex"><MathText :text="point" /></li></ul>
      <footer><span>{{ current.citations?.[0]?.document_name }}</span><span>{{ current.citations?.[0]?.source_locator }}</span></footer>
    </article>
    <aside v-if="notesOpen && current?.speaker_notes" class="speaker-notes"><strong>Ghi chú giảng viên</strong><MathText :text="current.speaker_notes" /></aside>
    <nav class="slide-controls">
      <button type="button" :disabled="index === 0" @click="previous">Slide trước</button>
      <div>
        <button v-if="showSpeakerNotes && current?.speaker_notes" type="button" @click="notesOpen = !notesOpen">{{ notesOpen ? 'Ẩn ghi chú' : 'Hiện ghi chú' }}</button>
        <button type="button" @click="fullscreen">Toàn màn hình</button>
      </div>
      <button type="button" :disabled="index === slides.length - 1" @click="next">Slide sau</button>
    </nav>
  </section>
</template>

<style scoped>
.slide-player { background: var(--color-surface-2); border: 1px solid var(--color-border); min-height: 600px; display: flex; flex-direction: column; outline: none; }
.slide-player:fullscreen { width: 100vw; height: 100vh; padding: 4vh 5vw; }
.slide-progress { height: 5px; background: var(--color-border-strong); }.slide-progress span { display: block; height: 100%; background: var(--color-accent); transition: width .2s ease; }
.slide-stage { width: min(900px, calc(100% - 48px)); min-height: 430px; margin: 28px auto 18px; padding: clamp(30px, 6vw, 70px); background: var(--color-surface); box-shadow: 0 12px 35px rgba(15,23,42,.14); display: flex; flex-direction: column; }
.slide-number { color: var(--color-accent); font-weight: 800; font-size: .78rem; text-transform: uppercase; letter-spacing: .06em; }
.slide-stage h2 { margin: 20px 0 26px; font-size: clamp(1.7rem, 4vw, 2.8rem); line-height: 1.15; }
.slide-stage ul { display: grid; gap: 18px; padding-left: 24px; font-size: clamp(1rem, 2vw, 1.3rem); line-height: 1.5; }
.slide-stage footer { display: flex; justify-content: space-between; margin-top: auto; padding-top: 24px; border-top: 1px solid var(--color-border); color: var(--color-text-3); font-size: .75rem; }
.speaker-notes { width: min(900px, calc(100% - 48px)); margin: 0 auto 16px; padding: 16px 20px; border-left: 4px solid var(--color-accent); background: var(--color-surface); color: var(--color-text-2); }
.speaker-notes strong { display: block; margin-bottom: 6px; color: var(--color-text); }
.slide-controls { display: flex; justify-content: space-between; gap: 10px; margin-top: auto; padding: 16px 24px; background: var(--color-surface); border-top: 1px solid var(--color-border); }
.slide-controls div { display: flex; gap: 8px; }.slide-controls button { min-height: 36px; border: 1px solid var(--color-border-strong); border-radius: var(--radius-sm); padding: 7px 14px; background: var(--color-surface); color: var(--color-text); font-size: .875rem; font-weight: 500; cursor: pointer; transition: background-color .15s ease, border-color .15s ease; }.slide-controls button:hover:not(:disabled) { border-color: var(--color-text-3); background: var(--color-surface-2); }.slide-controls button:disabled { color: var(--color-text-3); background: var(--color-surface-2); opacity: 1; cursor: not-allowed; }
@media (max-width: 650px) { .slide-player { min-height: 520px; }.slide-stage { width: calc(100% - 24px); min-height: 360px; margin-top: 12px; padding: 24px; }.slide-controls { padding: 12px; }.slide-controls div { display: none; } }
</style>
