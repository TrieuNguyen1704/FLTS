<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import MathText from './MathText.vue'

const props = defineProps({ root: { type: Object, required: true } })
const emit = defineEmits(['select-node'])

const NODE_WIDTH = 250
const NODE_HEIGHT = 76
const LEVEL_GAP = 92
const ROW_GAP = 34
const MIN_SCALE = 0.45
const MAX_SCALE = 2.4

const viewer = ref(null)
const canvas = ref(null)
const collapsed = ref(new Set())
const scale = ref(1)
const offset = ref({ x: 32, y: 32 })
const dragging = ref(false)
const dragMoved = ref(false)
const dragStart = ref({ x: 0, y: 0 })
const selectedId = ref(null)
const focusedRootId = ref(null)
const search = ref('')
const isFullscreen = ref(false)

/**
 * Duyệt đệ quy toàn bộ cây sơ đồ tư duy theo thứ tự tiền tự và gọi callback cho từng nút.
 */
function walk(node, callback, depth = 0) {
  callback(node, depth)
  ;(node.children || []).forEach((child) => walk(child, callback, depth + 1))
}

const allNodes = computed(() => {
  const values = []
  walk(props.root, (node, depth) => values.push({ node, depth }))
  return values
})

/**
 * Tìm một nút trong sơ đồ tư duy theo ID.
 */
function findNode(id) {
  return allNodes.value.find((item) => item.node.id === id)?.node || null
}

const displayRoot = computed(() => findNode(focusedRootId.value) || props.root)
const selected = computed(() => findNode(selectedId.value))
watch(selected, (node) => emit('select-node', node || null), { immediate: true })

const searchResults = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('vi')
  if (query.length < 2) return []
  return allNodes.value
    .filter(({ node }) => String(node.label || '').toLocaleLowerCase('vi').includes(query))
    .slice(0, 8)
})

const layout = computed(() => {
  const nodes = []
  const edges = []
  let nextLeafY = 24

  /**
   * Tính toán tọa độ (x, y) cho từng nút hiển thị và thu thập các cạnh nối cha-con.
   */
  function place(node, depth = 0, parent = null) {
    const visibleChildren = collapsed.value.has(node.id) ? [] : (node.children || [])
    const childItems = visibleChildren.map((child) => place(child, depth + 1))
    let y
    if (childItems.length) {
      y = (childItems[0].y + childItems[childItems.length - 1].y) / 2
    } else {
      y = nextLeafY
      nextLeafY += NODE_HEIGHT + ROW_GAP
    }
    const item = { ...node, x: 24 + depth * (NODE_WIDTH + LEVEL_GAP), y, depth }
    nodes.push(item)
    if (parent) edges.push({ from: parent, to: item })
    childItems.forEach((child) => edges.push({ from: item, to: child }))
    return item
  }

  // Edges are added after children are positioned; the root has no synthetic parent.
  const rootItem = place(displayRoot.value)
  const deduplicatedEdges = edges.filter((edge, index, values) =>
    index === values.findIndex((candidate) => candidate.from.id === edge.from.id && candidate.to.id === edge.to.id),
  )
  return {
    nodes,
    edges: deduplicatedEdges,
    rootItem,
    width: Math.max(920, ...nodes.map((node) => node.x + NODE_WIDTH + 80)),
    height: Math.max(560, ...nodes.map((node) => node.y + NODE_HEIGHT + 40)),
  }
})

/**
 * Tạo tập ID các nút cần thu gọn mặc định (thu gọn từ cấp 1 trở xuống nếu có nút con).
 */
function initialCollapsed(root) {
  const values = new Set()
  walk(root, (node, depth) => {
    // Show the document root and chapter level first; deeper knowledge is opened on demand.
    if (depth >= 1 && node.children?.length) values.add(node.id)
  })
  return values
}

/**
 * Đặt lại góc nhìn, mức thu phóng và trạng thái thu gọn về mặc định rồi căn giữa nút gốc.
 */
function resetView() {
  focusedRootId.value = null
  selectedId.value = null
  collapsed.value = initialCollapsed(props.root)
  scale.value = 1
  offset.value = { x: 32, y: 32 }
  nextTick(() => centerNode(props.root.id))
}

watch(() => props.root, resetView, { immediate: true, deep: false })

/**
 * Thu gọn hoặc mở rộng các nút con của một nút được chọn.
 */
function toggle(node) {
  if (!node.children?.length) return
  const next = new Set(collapsed.value)
  next.has(node.id) ? next.delete(node.id) : next.add(node.id)
  collapsed.value = next
}

/**
 * Mở rộng toàn bộ các nhánh trong sơ đồ tư duy.
 */
function expandAll() {
  collapsed.value = new Set()
}

/**
 * Thu gọn sơ đồ tư duy về mức chương mục ban đầu.
 */
function collapseToChapters() {
  collapsed.value = initialCollapsed(displayRoot.value)
}

/**
 * Cập nhật tỉ lệ thu phóng trong giới hạn cho phép và giữ nguyên vị trí con trỏ khi zoom.
 */
function setScale(nextScale, clientX = null, clientY = null) {
  const bounded = Math.min(MAX_SCALE, Math.max(MIN_SCALE, nextScale))
  const rect = canvas.value?.getBoundingClientRect()
  if (!rect || clientX === null || clientY === null) {
    scale.value = bounded
    return
  }
  const pointerX = clientX - rect.left
  const pointerY = clientY - rect.top
  const worldX = (pointerX - offset.value.x) / scale.value
  const worldY = (pointerY - offset.value.y) / scale.value
  offset.value = { x: pointerX - worldX * bounded, y: pointerY - worldY * bounded }
  scale.value = bounded
}

/**
 * Phóng to hoặc thu nhỏ sơ đồ tư duy theo bước delta quanh tâm khung nhìn.
 */
function zoom(delta) {
  const rect = canvas.value?.getBoundingClientRect()
  setScale(scale.value + delta, rect ? rect.left + rect.width / 2 : null, rect ? rect.top + rect.height / 2 : null)
}

/**
 * Xử lý cuộn chuột để phóng to hoặc thu nhỏ tại vị trí con trỏ.
 */
function wheelZoom(event) {
  event.preventDefault()
  setScale(scale.value * (event.deltaY < 0 ? 1.12 : 0.89), event.clientX, event.clientY)
}

/**
 * Bắt đầu thao tác kéo (pan) khung vẽ khi nhấn chuột trái ngoài nút.
 */
function startPan(event) {
  if (event.button !== 0 || event.target.closest?.('.mindmap-node')) return
  dragging.value = true
  dragMoved.value = false
  dragStart.value = { x: event.clientX - offset.value.x, y: event.clientY - offset.value.y }
  canvas.value?.setPointerCapture?.(event.pointerId)
}

/**
 * Cập nhật vị trí dịch chuyển khung vẽ trong khi đang kéo chuột.
 */
function pan(event) {
  if (!dragging.value) return
  const next = { x: event.clientX - dragStart.value.x, y: event.clientY - dragStart.value.y }
  if (Math.abs(next.x - offset.value.x) > 2 || Math.abs(next.y - offset.value.y) > 2) dragMoved.value = true
  offset.value = next
}

/**
 * Kết thúc thao tác kéo khung vẽ và giải phóng pointer capture.
 */
function stopPan(event) {
  dragging.value = false
  canvas.value?.releasePointerCapture?.(event.pointerId)
}

/**
 * Chọn nút khi người dùng click mà không kéo chuột.
 */
function selectNode(node) {
  if (!dragMoved.value) selectedId.value = node.id
}

/**
 * Căn giữa khung nhìn vào một nút cụ thể theo ID.
 */
async function centerNode(nodeId) {
  const node = layout.value.nodes.find((item) => item.id === nodeId)
  const rect = canvas.value?.getBoundingClientRect()
  if (!node || !rect) return
  offset.value = {
    x: rect.width / 2 - (node.x + NODE_WIDTH / 2) * scale.value,
    y: rect.height / 2 - (node.y + NODE_HEIGHT / 2) * scale.value,
  }
  await nextTick()
}

/**
 * Tập trung hiển thị nhánh của nút được chọn từ kết quả tìm kiếm.
 */
function chooseSearchResult(node) {
  focusedRootId.value = node.id
  selectedId.value = node.id
  search.value = ''
  collapsed.value = initialCollapsed(node)
  scale.value = 1
  offset.value = { x: 32, y: 32 }
}

/**
 * Thu hẹp khung nhìn chỉ hiển thị nhánh của nút đang được chọn.
 */
function focusSelected() {
  if (!selected.value) return
  focusedRootId.value = selected.value.id
  collapsed.value = initialCollapsed(selected.value)
  scale.value = 1
  offset.value = { x: 32, y: 32 }
}

/**
 * Hiển thị lại toàn bộ sơ đồ tư duy từ nút gốc ban đầu.
 */
function showWholeMap() {
  focusedRootId.value = null
  collapsed.value = initialCollapsed(props.root)
  scale.value = 1
  offset.value = { x: 32, y: 32 }
  nextTick(() => centerNode(props.root.id))
}

/**
 * Bật hoặc thoát chế độ toàn màn hình cho trình xem sơ đồ tư duy.
 */
async function toggleFullscreen() {
  if (!document.fullscreenElement) await viewer.value?.requestFullscreen?.()
  else await document.exitFullscreen?.()
}

/**
 * Đồng bộ trạng thái toàn màn hình khi sự kiện fullscreenchange xảy ra.
 */
function onFullscreenChange() {
  isFullscreen.value = document.fullscreenElement === viewer.value
}

document.addEventListener('fullscreenchange', onFullscreenChange)
onBeforeUnmount(() => document.removeEventListener('fullscreenchange', onFullscreenChange))
</script>

<template>
  <section ref="viewer" class="mindmap-viewer">
    <header class="mindmap-toolbar">
      <div class="mindmap-toolbar__group">
        <button type="button" @click="zoom(.15)">Phóng to</button>
        <button type="button" @click="zoom(-.15)">Thu nhỏ</button>
        <button type="button" @click="resetView">Đặt lại</button>
        <button type="button" @click="collapseToChapters">Thu gọn theo chương</button>
        <button type="button" @click="expandAll">Mở tất cả</button>
      </div>
      <div class="mindmap-toolbar__group mindmap-toolbar__group--right">
        <button v-if="focusedRootId" type="button" @click="showWholeMap">Toàn bộ sơ đồ</button>
        <button type="button" @click="toggleFullscreen">{{ isFullscreen ? 'Thoát toàn màn hình' : 'Toàn màn hình' }}</button>
      </div>
    </header>

    <div class="mindmap-search">
      <label for="mindmap-search-input">Tìm trong sơ đồ</label>
      <input id="mindmap-search-input" v-model="search" type="search" placeholder="Nhập tên chương, mục hoặc khái niệm" />
      <div v-if="searchResults.length" class="mindmap-search__results">
        <button v-for="result in searchResults" :key="result.node.id" type="button" @click="chooseSearchResult(result.node)">
          <span>{{ result.node.label }}</span><small>Cấp {{ result.depth + 1 }}</small>
        </button>
      </div>
    </div>

    <div class="mindmap-workspace" :class="{ 'mindmap-workspace--with-panel': selected }">
      <div
        ref="canvas"
        class="mindmap-canvas"
        :class="{ 'mindmap-canvas--dragging': dragging }"
        @pointerdown="startPan"
        @pointermove="pan"
        @pointerup="stopPan"
        @pointercancel="stopPan"
        @wheel="wheelZoom"
      >
        <svg
          class="mindmap-stage"
          :width="layout.width"
          :height="layout.height"
          :style="{ transform: `translate(${offset.x}px, ${offset.y}px) scale(${scale})` }"
        >
          <path
            v-for="edge in layout.edges"
            :key="`${edge.from.id}-${edge.to.id}`"
            :d="`M ${edge.from.x + NODE_WIDTH} ${edge.from.y + NODE_HEIGHT / 2} C ${edge.from.x + NODE_WIDTH + 42} ${edge.from.y + NODE_HEIGHT / 2}, ${edge.to.x - 42} ${edge.to.y + NODE_HEIGHT / 2}, ${edge.to.x} ${edge.to.y + NODE_HEIGHT / 2}`"
          />
          <g
            v-for="node in layout.nodes"
            :key="node.id"
            :data-node-id="node.id"
            :transform="`translate(${node.x}, ${node.y})`"
            class="mindmap-node"
            :class="{ 'mindmap-node--selected': selectedId === node.id }"
            @click.stop="selectNode(node)"
            @dblclick.stop="toggle(node)"
          >
            <rect :width="NODE_WIDTH" :height="NODE_HEIGHT" rx="8" />
            <foreignObject x="14" y="10" :width="NODE_WIDTH - 42" :height="NODE_HEIGHT - 20">
              <div class="mindmap-node__label"><MathText :text="node.label" /></div>
            </foreignObject>
            <g
              v-if="node.children?.length"
              class="mindmap-fold"
              :transform="`translate(${NODE_WIDTH - 16}, ${NODE_HEIGHT / 2})`"
              @click.stop="toggle(node)"
            >
              <circle r="12" />
              <text text-anchor="middle" dominant-baseline="central">{{ collapsed.has(node.id) ? '+' : '−' }}</text>
            </g>
          </g>
        </svg>
        <div class="mindmap-zoom-status">{{ Math.round(scale * 100) }}%</div>
      </div>

      <aside v-if="selected" class="mindmap-source">
        <header><strong>Chi tiết nút</strong><button type="button" @click="selectedId = null">Đóng</button></header>
        <h3><MathText :text="selected.label" /></h3>
        <div class="mindmap-source__actions">
          <button v-if="selected.children?.length" type="button" @click="toggle(selected)">
            {{ collapsed.has(selected.id) ? 'Mở nhánh' : 'Thu gọn nhánh' }}
          </button>
          <button v-if="selected.children?.length" type="button" @click="focusSelected">Tập trung nhánh này</button>
          <button type="button" @click="centerNode(selected.id)">Đưa vào giữa</button>
        </div>
        <div class="mindmap-source__citations">
          <strong>Nguồn học liệu</strong>
          <p v-if="!selected.citations?.length">Nút này kế thừa cấu trúc từ nhánh cha.</p>
          <ul v-else>
            <li v-for="citation in selected.citations" :key="citation.vector_id">
              <span>{{ citation.document_name }}</span>
              <small>{{ citation.source_locator || 'Không rõ trang' }}</small>
            </li>
          </ul>
        </div>
      </aside>
    </div>
  </section>
</template>

<style scoped>
.mindmap-viewer { border: 1px solid var(--color-border); background: var(--color-surface); box-shadow: var(--shadow-sm); min-width: 0; }
.mindmap-viewer:fullscreen { display: flex; flex-direction: column; width: 100vw; height: 100vh; background: var(--color-surface); }
.mindmap-viewer:fullscreen .mindmap-workspace { flex: 1; min-height: 0; }
.mindmap-viewer:fullscreen .mindmap-canvas { height: 100%; }
.mindmap-toolbar { display: flex; justify-content: space-between; gap: 12px; padding: 10px 14px; border-bottom: 1px solid var(--color-border); background: var(--color-surface); }
.mindmap-toolbar__group { display: flex; flex-wrap: wrap; gap: 6px; }
.mindmap-toolbar__group--right { justify-content: flex-end; }
.mindmap-toolbar button, .mindmap-source button { min-height: 32px; border: 1px solid var(--color-border-strong); border-radius: var(--radius-sm); padding: 5px 10px; background: var(--color-surface); color: var(--color-text); font-size: .8125rem; font-weight: 500; white-space: nowrap; cursor: pointer; transition: background-color .15s ease, border-color .15s ease; }
.mindmap-toolbar button:hover, .mindmap-source button:hover { border-color: var(--color-text-3); background: var(--color-surface-2); }
.mindmap-toolbar button:active, .mindmap-source button:active { background: var(--color-surface-3); }
.mindmap-search { position: relative; display: grid; grid-template-columns: auto minmax(220px, 420px); align-items: center; gap: 10px; padding: 10px 14px; border-bottom: 1px solid var(--color-border); background: var(--color-surface-2); }
.mindmap-search label { color: var(--color-text-2); font-size: .8rem; font-weight: 700; }
.mindmap-search input { height: 38px; border: 1px solid var(--color-border-strong); padding: 0 11px; background: var(--color-surface); color: var(--color-text); font: inherit; }
.mindmap-search input:focus { border-color: var(--color-accent); outline: 2px solid color-mix(in srgb, var(--color-accent) 14%, transparent); }
.mindmap-search__results { position: absolute; z-index: 8; top: 51px; left: 132px; width: min(520px, calc(100% - 150px)); border: 1px solid var(--color-border); background: var(--color-surface); box-shadow: 0 12px 30px rgba(15, 23, 42, .14); }
.mindmap-search__results button { display: flex; justify-content: space-between; width: 100%; border: 0; border-bottom: 1px solid var(--color-border); padding: 10px 12px; background: var(--color-surface); text-align: left; cursor: pointer; }
.mindmap-search__results button:hover { background: var(--color-accent-subtle); }
.mindmap-search__results small { color: var(--color-text-2); }
.mindmap-workspace { display: grid; grid-template-columns: minmax(0, 1fr); min-height: 620px; }
.mindmap-workspace--with-panel { grid-template-columns: minmax(0, 1fr) 310px; }
.mindmap-canvas { position: relative; height: 620px; overflow: hidden; background: radial-gradient(circle, var(--color-surface-3) 1px, transparent 1px); background-size: 22px 22px; cursor: grab; touch-action: none; user-select: none; }
.mindmap-canvas--dragging { cursor: grabbing; }
.mindmap-stage { position: absolute; top: 0; left: 0; overflow: visible; transform-origin: 0 0; will-change: transform; }
path { fill: none; stroke: var(--color-text-3); stroke-width: 2; }
.mindmap-node { cursor: pointer; }
.mindmap-node rect { fill: var(--color-surface); stroke: var(--color-text-3); stroke-width: 1.5; filter: drop-shadow(0 2px 4px rgba(15, 23, 42, .08)); }
.mindmap-node:hover rect, .mindmap-node--selected rect { stroke: var(--color-accent); stroke-width: 2; }
.mindmap-node--selected rect { fill: var(--color-accent-subtle); }
.mindmap-node__label { height: 100%; display: flex; align-items: center; color: var(--color-text); font-size: 13px; font-weight: 650; line-height: 1.32; overflow: hidden; }
.mindmap-fold circle { fill: var(--color-accent); }
.mindmap-fold text { fill: white; font-size: 16px; font-weight: 700; }
.mindmap-zoom-status { position: absolute; right: 12px; bottom: 10px; min-width: 52px; border: 1px solid var(--color-border); padding: 5px 8px; background: color-mix(in srgb, var(--color-surface) 94%, transparent); color: var(--color-text-2); font-size: .75rem; text-align: center; }
.mindmap-source { overflow-y: auto; max-height: 620px; border-left: 1px solid var(--color-border); padding: 16px; background: var(--color-surface); }
.mindmap-source header { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
.mindmap-source header button { border: 0; padding: 4px; }
.mindmap-source h3 { margin: 18px 0; font-size: 1rem; line-height: 1.45; }
.mindmap-source__actions { display: grid; gap: 8px; }
.mindmap-source__citations { margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--color-border); }
.mindmap-source__citations p { color: var(--color-text-2); font-size: .82rem; }
.mindmap-source ul { display: grid; gap: 9px; margin: 10px 0 0; padding: 0; list-style: none; }
.mindmap-source li { display: grid; gap: 2px; border-left: 3px solid var(--color-accent-border); padding-left: 9px; }
.mindmap-source li span { font-size: .82rem; font-weight: 650; overflow-wrap: anywhere; }
.mindmap-source li small { color: var(--color-text-2); }
@media (max-width: 900px) {
  .mindmap-toolbar { align-items: stretch; flex-direction: column; gap: 6px; }
  .mindmap-toolbar__group { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
  .mindmap-toolbar__group--right { justify-content: flex-start; }
  .mindmap-workspace--with-panel { grid-template-columns: 1fr; }
  .mindmap-source { max-height: none; border-top: 1px solid var(--color-border); border-left: 0; }
}
@media (max-width: 700px) {
  .mindmap-search { grid-template-columns: 1fr; }
  .mindmap-search__results { top: 81px; left: 14px; width: calc(100% - 28px); }
  .mindmap-canvas { height: 520px; }
}
</style>
