<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import MathText from './MathText.vue'

const props = defineProps({
  cards: { type: Array, default: () => [] },
  reviewMode: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
})
const emit = defineEmits(['rated', 'toggle-star'])

const root = ref(null)
const currentIndex = ref(0)
const flipped = ref(false)
const reversed = ref(false)
const hintVisible = ref(false)
const shuffledCards = ref([])
const reviewState = ref({})
const activeCards = computed(() => shuffledCards.value.length ? shuffledCards.value : props.cards)
const currentCard = computed(() => activeCards.value[currentIndex.value] || null)
const reviewedCount = computed(() => Object.keys(reviewState.value).length)
const frontText = computed(() => reversed.value ? currentCard.value?.back : currentCard.value?.front)
const backText = computed(() => reversed.value ? currentCard.value?.front : currentCard.value?.back)

watch(() => props.cards, () => {
  shuffledCards.value = []
  if (currentIndex.value >= props.cards.length) currentIndex.value = Math.max(0, props.cards.length - 1)
}, { deep: true })

/**
 * Chuyển đến thẻ tại vị trí chỉ định và đặt lại trạng thái lật/gợi ý.
 */
function goTo(index) {
  if (!activeCards.value.length) return
  currentIndex.value = Math.min(Math.max(index, 0), activeCards.value.length - 1)
  flipped.value = false
  hintVisible.value = false
}
/**
 * Lật qua lại giữa mặt trước và mặt sau của thẻ hiện tại.
 */
function toggleCard() { if (currentCard.value) flipped.value = !flipped.value }
/**
 * Ghi nhận mức đánh giá cho thẻ hiện tại, phát sự kiện và chuyển sang thẻ kế tiếp.
 */
function rate(rating) {
  if (!currentCard.value || !flipped.value || props.busy) return
  reviewState.value = { ...reviewState.value, [currentCard.value.card_uuid || currentIndex.value]: rating }
  emit('rated', { card: currentCard.value, rating })
  if (currentIndex.value < activeCards.value.length - 1) goTo(currentIndex.value + 1)
}
/**
 * Xáo trộn ngẫu nhiên thứ tự bộ thẻ và quay về thẻ đầu tiên.
 */
function shuffle() {
  shuffledCards.value = [...activeCards.value].sort(() => Math.random() - .5)
  goTo(0)
}
/**
 * Bật hoặc thoát chế độ hiển thị toàn màn hình cho trình học flashcard.
 */
function toggleFullscreen() {
  if (!document.fullscreenElement) root.value?.requestFullscreen?.()
  else document.exitFullscreen?.()
}
/**
 * Xử lý phím tắt (Space, mũi tên, H, R, S, F, 1-4) để điều khiển trình học flashcard.
 */
function handleKeyboard(event) {
  const tag = event.target?.tagName
  if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || event.target?.isContentEditable) return
  if (event.code === 'Space') { event.preventDefault(); toggleCard() }
  else if (event.key === 'ArrowLeft') goTo(currentIndex.value - 1)
  else if (event.key === 'ArrowRight') goTo(currentIndex.value + 1)
  else if (event.key.toLowerCase() === 'h') hintVisible.value = !hintVisible.value
  else if (event.key.toLowerCase() === 'r') { reversed.value = !reversed.value; flipped.value = false }
  else if (event.key.toLowerCase() === 's') emit('toggle-star', currentCard.value)
  else if (event.key.toLowerCase() === 'f') toggleFullscreen()
  else if (['1', '2', '3', '4'].includes(event.key)) rate(Number(event.key))
}

onMounted(() => window.addEventListener('keydown', handleKeyboard))
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeyboard))
</script>

<template>
  <section v-if="currentCard" ref="root" class="flashcard-player" aria-label="Trình học Flashcard">
    <div class="flashcard-toolbar">
      <span>Thẻ {{ currentIndex + 1 }} / {{ activeCards.length }}</span>
      <div><button type="button" @click="shuffle">Xáo trộn</button><button type="button" @click="reversed = !reversed; flipped = false">Đảo mặt</button><button type="button" @click="toggleFullscreen">Toàn màn hình</button></div>
    </div>
    <div class="flashcard-progress"><span :style="{ width: `${((currentIndex + 1) / activeCards.length) * 100}%` }" /></div>
    <button class="flashcard" :class="{ 'flashcard--flipped': flipped }" type="button" :aria-label="flipped ? 'Xem mặt trước' : 'Xem đáp án'" @click="toggleCard">
      <span class="flashcard__inner">
        <span class="flashcard__face flashcard__front"><small>Khái niệm / câu hỏi</small><MathText :text="frontText" /><span v-if="hintVisible && currentCard.hint" class="flashcard__hint"><MathText :text="currentCard.hint" /></span><em>Space để lật · H để xem gợi ý</em></span>
        <span class="flashcard__face flashcard__back"><small>Đáp án</small><MathText :text="backText" /><span v-if="currentCard.hint" class="flashcard__hint"><strong>Gợi ý ghi nhớ:</strong> <MathText :text="currentCard.hint" /></span></span>
      </span>
    </button>
    <div v-if="flipped && currentCard.citations?.length" class="flashcard-sources"><strong>Nguồn tham khảo</strong><span v-for="citation in currentCard.citations" :key="citation.vector_id">{{ citation.document_name || 'Tài liệu nguồn' }} · {{ citation.source_locator || 'Không rõ trang' }}</span></div>
    <div class="flashcard-player__controls">
      <button type="button" class="button button--secondary" :disabled="currentIndex === 0" @click="goTo(currentIndex - 1)">← Thẻ trước</button>
      <div v-if="reviewMode" class="flashcard-ratings" :class="{ disabled: !flipped || busy }">
        <button type="button" @click="rate(1)"><kbd>1</kbd> Quên</button><button type="button" @click="rate(2)"><kbd>2</kbd> Khó</button><button type="button" @click="rate(3)"><kbd>3</kbd> Nhớ</button><button type="button" @click="rate(4)"><kbd>4</kbd> Dễ</button>
      </div>
      <div v-else class="flashcard-utility"><button type="button" @click="emit('toggle-star', currentCard)">{{ currentCard.progress?.is_starred ? 'Bỏ đánh dấu' : 'Đánh dấu sao' }}</button><span>Đã xem {{ reviewedCount }}</span></div>
      <button type="button" class="button button--secondary" :disabled="currentIndex === activeCards.length - 1" @click="goTo(currentIndex + 1)">Thẻ sau →</button>
    </div>
    <p class="shortcut-help">Space: lật · ←/→: chuyển thẻ · 1–4: đánh giá · H: gợi ý · S: đánh dấu · R: đảo mặt · F: toàn màn hình</p>
  </section>
</template>

<style scoped>
.flashcard-player { max-width: 880px; margin: 0 auto; background: var(--color-surface-2); padding: 18px; }
.flashcard-player:fullscreen { max-width: none; padding: 5vh 8vw; overflow: auto; }
.flashcard-toolbar { display: flex; justify-content: space-between; gap: 16px; align-items: center; margin-bottom: 8px; color: var(--color-text-2); font-size: .85rem; }
.flashcard-toolbar div { display: flex; gap: 4px; }.flashcard-toolbar button, .flashcard-utility button { border: 0; background: transparent; color: var(--color-accent); padding: 6px 8px; cursor: pointer; }
.flashcard-progress { height: 3px; background: var(--color-surface-3); margin-bottom: 14px; }.flashcard-progress span { display: block; height: 100%; background: var(--color-accent); transition: width .2s; }
.flashcard { width: 100%; min-height: 340px; padding: 0; border: 0; background: transparent; perspective: 1200px; cursor: pointer; text-align: left; }
.flashcard__inner { position: relative; display: block; width: 100%; min-height: 340px; transition: transform .35s ease; transform-style: preserve-3d; }.flashcard--flipped .flashcard__inner { transform: rotateY(180deg); }
.flashcard__face { position: absolute; inset: 0; display: flex; flex-direction: column; justify-content: center; gap: 20px; padding: clamp(24px, 5vw, 48px); border: 1px solid var(--color-border-strong); background: var(--color-surface); backface-visibility: hidden; color: var(--color-text); font-size: clamp(1.05rem, 2vw, 1.45rem); line-height: 1.55; overflow-y: auto; word-break: break-word; }
.flashcard__face small { color: var(--color-accent); font-size: .75rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }.flashcard__face em { margin-top: auto; color: var(--color-text-2); font-size: .78rem; font-style: normal; }.flashcard__back { transform: rotateY(180deg); border-top: 5px solid var(--color-accent); }
.flashcard__hint { padding: 12px 14px; border-left: 3px solid var(--color-accent); background: var(--color-accent-subtle); font-size: .88rem; }.flashcard-sources { display: flex; flex-wrap: wrap; gap: 8px 14px; margin: 12px 0; padding: 12px 14px; border: 1px solid var(--color-surface-3); background: var(--color-surface); color: var(--color-text-2); font-size: .78rem; }
.flashcard-player__controls { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 12px; margin-top: 18px; }.flashcard-player__controls > :first-child { justify-self: start; }.flashcard-player__controls > :last-child { justify-self: end; }
.flashcard-ratings { display: flex; gap: 6px; }.flashcard-ratings.disabled { opacity: .45; pointer-events: none; }.flashcard-ratings button { min-width: 76px; border: 1px solid var(--color-border-strong); background: var(--color-surface); padding: 9px 10px; cursor: pointer; }.flashcard-ratings kbd { border: 1px solid var(--color-border-strong); padding: 1px 4px; background: var(--color-surface-2); }
.flashcard-utility { display: flex; align-items: center; gap: 10px; color: var(--color-text-2); font-size: .8rem; }.shortcut-help { margin: 14px 0 0; text-align: center; color: var(--color-text-2); font-size: .75rem; }
@media (max-width: 720px) { .flashcard-toolbar { align-items: flex-start; flex-direction: column; }.flashcard, .flashcard__inner { min-height: 380px; }.flashcard-player__controls { grid-template-columns: 1fr 1fr; }.flashcard-ratings, .flashcard-utility { grid-column: 1/-1; grid-row: 1; flex-wrap: wrap; justify-content: center; }.shortcut-help { display: none; } }
</style>
