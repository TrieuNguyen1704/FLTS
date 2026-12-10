<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { PhChatCircleDots, PhPaperPlaneRight, PhTrash, PhX } from '@phosphor-icons/vue'
import MathText from './MathText.vue'
import { studyQaService } from '../services/studyQaService'

const props = defineProps({
  courseId: { type: [String, Number], required: true },
  learningObjectTitle: { type: String, default: '' },
  contextLabel: { type: String, default: '' },
  contextHint: { type: String, default: '' },
})

const open = ref(false)
const question = ref('')
const loading = ref(false)
const error = ref('')
const messages = ref([])
const messagesEl = ref(null)

const quota = ref(null)

const quotaLabel = computed(() => {
  if (!quota.value || !quota.value.limit) return ''
  return `Hôm nay: ${quota.value.used}/${quota.value.limit} câu`
})

const starterPrompts = computed(() => {
  const target = props.contextLabel ? `"${props.contextLabel}"` : 'mục đang xem'
  return [
    `Giải thích kỹ hơn ${target} dựa trên giáo trình`,
    `Tóm tắt các ý chính của ${target}`,
    `Cho ví dụ minh họa về ${target} từ giáo trình`,
  ]
})

/**
 * Cuộn khung hội thoại xuống tin nhắn mới nhất.
 */
function scrollToBottom() {
  nextTick(() => {
    if (messagesEl.value) {
      messagesEl.value.scrollTop = messagesEl.value.scrollHeight
    }
  })
}

watch(open, async (isOpen) => {
  if (isOpen) {
    scrollToBottom()
    if (!quota.value) {
      try {
        const snapshot = await studyQaService.quota()
        if (snapshot?.study_qa) quota.value = snapshot.study_qa
      } catch {
        // Non-blocking quota hint.
      }
    }
  }
})

/**
 * Gửi câu hỏi tới trợ lý giáo trình theo ngữ cảnh hiện tại và hiển thị câu trả lời kèm trích dẫn.
 */
async function sendMessage(promptText = question.value) {
  const trimmed = String(promptText || '').trim()
  if (trimmed.length < 3 || loading.value) return

  const history = messages.value
    .slice(-6)
    .map((m) => ({
      role: m.role,
      content: String(m.text || '').slice(0, 1200),
    }))

  error.value = ''
  question.value = ''
  open.value = true
  messages.value.push({ id: `u-${Date.now()}`, role: 'user', text: trimmed })
  scrollToBottom()
  loading.value = true

  try {
    const res = await studyQaService.ask(props.courseId, {
      question: trimmed,
      context_hint: props.contextHint ? props.contextHint.slice(0, 1000) : undefined,
      history,
    })
    messages.value.push({
      id: `a-${Date.now()}`,
      role: 'assistant',
      supported: Boolean(res.supported),
      text: res.supported
        ? res.answer
        : (res.refusal_reason || 'Không tìm thấy thông tin phù hợp trong giáo trình.'),
      citations: res.citations || [],
    })
    if (res.quota) quota.value = res.quota
  } catch (requestError) {
    error.value = requestError.message || 'Không thể kết nối trợ lý giáo trình.'
  } finally {
    loading.value = false
    scrollToBottom()
  }
}

/**
 * Xóa toàn bộ lịch sử hội thoại và thông báo lỗi hiện tại.
 */
function clearHistory() {
  messages.value = []
  error.value = ''
}
</script>

<template>
  <div class="chatbot-dock">
    <section v-if="open" class="chatbot-window" aria-label="Trợ lý giáo trình AI">
      <header class="chatbot-header">
        <div class="chatbot-header__info">
          <div class="chatbot-header__title">
            <PhChatCircleDots :size="18" weight="fill" />
            <strong>Trợ lý giáo trình AI</strong>
            <span v-if="quotaLabel" class="chatbot-quota-pill">{{ quotaLabel }}</span>
          </div>
          <small v-if="contextLabel" class="chatbot-context-pill" :title="contextLabel">
            Đang xem: {{ contextLabel }}
          </small>
          <small v-else-if="learningObjectTitle" class="chatbot-context-pill" :title="learningObjectTitle">
            {{ learningObjectTitle }}
          </small>
        </div>
        <div class="chatbot-header__actions">
          <button
            v-if="messages.length"
            type="button"
            class="chatbot-icon-btn"
            title="Xóa cuộc trò chuyện"
            aria-label="Xóa cuộc trò chuyện"
            @click="clearHistory"
          >
            <PhTrash :size="16" />
          </button>
          <button
            type="button"
            class="chatbot-icon-btn"
            title="Đóng trợ lý"
            aria-label="Đóng trợ lý"
            @click="open = false"
          >
            <PhX :size="18" />
          </button>
        </div>
      </header>

      <div ref="messagesEl" class="chatbot-messages">
        <div v-if="!messages.length" class="chatbot-welcome">
          <p>Hỏi bất kỳ điều gì về nội dung bạn đang xem — câu trả lời luôn bám sát giáo trình và có trích dẫn nguồn.</p>
          <div class="chatbot-starters">
            <button
              v-for="starter in starterPrompts"
              :key="starter"
              type="button"
              class="chatbot-starter-btn"
              :disabled="loading"
              @click="sendMessage(starter)"
            >
              {{ starter }}
            </button>
          </div>
        </div>

        <article
          v-for="msg in messages"
          :key="msg.id"
          class="chat-bubble"
          :class="[
            `chat-bubble--${msg.role}`,
            msg.role === 'assistant' && !msg.supported ? 'chat-bubble--refusal' : '',
          ]"
        >
          <div class="chat-bubble__text">
            <MathText :text="msg.text" />
          </div>

          <details v-if="msg.citations?.length" class="chat-citations">
            <summary>Nguồn giáo trình ({{ msg.citations.length }})</summary>
            <ul>
              <li v-for="(cite, idx) in msg.citations" :key="`${cite.vector_id}-${idx}`">
                <div class="chat-cite-meta">
                  <strong>{{ cite.document_name || 'Giáo trình' }}</strong>
                  <span v-if="cite.source_locator"> · {{ cite.source_locator }}</span>
                  <span v-if="cite.heading_path?.length"> · {{ cite.heading_path.join(' › ') }}</span>
                </div>
                <p v-if="cite.excerpt">{{ cite.excerpt }}</p>
              </li>
            </ul>
          </details>
        </article>

        <div v-if="loading" class="chat-typing">
          <span>Đang tra cứu giáo trình...</span>
        </div>
      </div>

      <p v-if="error" class="chatbot-error">{{ error }}</p>

      <form class="chatbot-input" @submit.prevent="sendMessage()">
        <input
          v-model="question"
          type="text"
          placeholder="Nhập câu hỏi về phần đang học..."
          aria-label="Nhập câu hỏi cho trợ lý AI"
          :disabled="loading"
        />
        <button
          type="submit"
          class="chatbot-send-btn"
          :disabled="loading || question.trim().length < 3"
          aria-label="Gửi câu hỏi"
        >
          <PhPaperPlaneRight :size="18" weight="fill" />
        </button>
      </form>
    </section>

    <button
      type="button"
      class="chatbot-fab"
      :aria-expanded="open"
      aria-label="Mở trợ lý hỏi đáp giáo trình"
      @click="open = !open"
    >
      <PhChatCircleDots :size="22" weight="fill" />
      <span>{{ open ? 'Thu gọn' : 'Hỏi trợ lý AI' }}</span>
    </button>
  </div>
</template>

<style scoped>
.chatbot-dock {
  position: fixed;
  right: 24px;
  bottom: 24px;
  z-index: 60;
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 12px;
}

.chatbot-fab {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 46px;
  padding: 10px 18px;
  border: 0;
  border-radius: 999px;
  background: var(--color-accent, #1d4ed8);
  color: var(--color-on-accent, #fff);
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  box-shadow: 0 10px 26px rgba(15, 23, 42, 0.22);
  transition: transform 0.15s ease, background-color 0.15s ease;
}

.chatbot-fab:hover {
  background: var(--color-accent-hover, #1e40af);
  transform: translateY(-1px);
}

.chatbot-window {
  width: 390px;
  max-width: calc(100vw - 32px);
  height: 540px;
  max-height: calc(100vh - 110px);
  display: flex;
  flex-direction: column;
  background: var(--color-surface, #fff);
  border: 1px solid var(--color-border, #e2e8f0);
  border-radius: 12px;
  box-shadow: 0 18px 42px rgba(15, 23, 42, 0.2);
  overflow: hidden;
}

.chatbot-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  background: var(--color-accent, #1d4ed8);
  color: var(--color-on-accent, #fff);
}

.chatbot-header__info {
  min-width: 0;
  flex: 1;
}

.chatbot-header__title {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 0.94rem;
  flex-wrap: wrap;
}

.chatbot-quota-pill {
  font-size: 0.7rem;
  font-weight: 600;
  padding: 2px 7px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.2);
}

.chatbot-context-pill {
  display: block;
  margin-top: 3px;
  font-size: 0.76rem;
  opacity: 0.9;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.chatbot-header__actions {
  display: flex;
  gap: 4px;
}

.chatbot-icon-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border: 0;
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.14);
  color: inherit;
  cursor: pointer;
}

.chatbot-icon-btn:hover {
  background: rgba(255, 255, 255, 0.25);
}

.chatbot-messages {
  flex: 1;
  overflow-y: auto;
  padding: 14px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  background: var(--color-bg, #f8fafc);
}

.chatbot-welcome p {
  margin: 0 0 10px;
  font-size: 0.85rem;
  color: var(--color-text-2, #475569);
  line-height: 1.45;
}

.chatbot-starters {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.chatbot-starter-btn {
  text-align: left;
  padding: 8px 11px;
  border: 1px solid var(--color-border, #cbd5e1);
  border-radius: 8px;
  background: var(--color-surface, #fff);
  font-size: 0.82rem;
  color: var(--color-text, #0f172a);
  cursor: pointer;
}

.chatbot-starter-btn:hover:not(:disabled) {
  border-color: var(--color-accent, #1d4ed8);
  color: var(--color-accent, #1d4ed8);
}

.chat-bubble {
  max-width: 88%;
  padding: 10px 12px;
  border-radius: 10px;
  font-size: 0.88rem;
  line-height: 1.5;
}

.chat-bubble--user {
  align-self: flex-end;
  background: var(--color-accent, #1d4ed8);
  color: var(--color-on-accent, #fff);
  border-bottom-right-radius: 3px;
}

.chat-bubble--assistant {
  align-self: flex-start;
  background: var(--color-surface, #fff);
  border: 1px solid var(--color-border, #e2e8f0);
  color: var(--color-text, #0f172a);
  border-bottom-left-radius: 3px;
}

.chat-bubble--refusal {
  background: #fffbeb;
  border-color: #fde68a;
}

.chat-citations {
  margin-top: 8px;
  padding-top: 6px;
  border-top: 1px dashed var(--color-border, #cbd5e1);
  font-size: 0.78rem;
}

.chat-citations summary {
  cursor: pointer;
  font-weight: 600;
  color: var(--color-accent, #1d4ed8);
}

.chat-citations ul {
  margin: 6px 0 0;
  padding-left: 16px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.chat-citations p {
  margin: 3px 0 0;
  color: var(--color-text-2, #475569);
}

.chat-typing {
  align-self: flex-start;
  padding: 8px 12px;
  border-radius: 10px;
  background: var(--color-surface, #fff);
  border: 1px solid var(--color-border, #e2e8f0);
  font-size: 0.8rem;
  color: var(--color-text-2, #64748b);
}

.chatbot-error {
  margin: 0;
  padding: 6px 12px;
  font-size: 0.8rem;
  color: #b91c1c;
  background: #fef2f2;
  border-top: 1px solid #fecaca;
}

.chatbot-input {
  display: flex;
  gap: 8px;
  padding: 10px 12px;
  border-top: 1px solid var(--color-border, #e2e8f0);
  background: var(--color-surface, #fff);
}

.chatbot-input input {
  flex: 1;
  min-height: 38px;
  border: 1px solid var(--color-border, #cbd5e1);
  border-radius: 8px;
  padding: 6px 10px;
  font-size: 0.88rem;
  background: var(--color-surface, #fff);
}

.chatbot-send-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 38px;
  height: 38px;
  border: 0;
  border-radius: 8px;
  background: var(--color-accent, #1d4ed8);
  color: var(--color-on-accent, #fff);
  cursor: pointer;
}

.chatbot-send-btn:disabled {
  opacity: 0.45;
  cursor: default;
}

@media (max-width: 520px) {
  .chatbot-dock {
    right: 12px;
    bottom: 12px;
  }
  .chatbot-window {
    width: calc(100vw - 24px);
    height: 70vh;
  }
}
</style>
