import { computed, ref } from 'vue'
import { classSectionService } from '../services/classSectionService'

// The selected section is remembered per course so the course page, library and analytics agree.
// Storage can be unavailable (private mode, blocked site data), so every access is guarded.
/** Tạo khóa `localStorage` để lưu lớp học phần đang chọn theo từng khóa học. */
const storageKey = (courseId) => `flts.classSection.${courseId}`

/** Đọc ID lớp học phần đã lưu trong `localStorage` cho khóa học. */
function readStored(courseId) {
  try {
    const value = window.localStorage.getItem(storageKey(courseId))
    return value ? Number(value) : null
  } catch {
    return null
  }
}

/** Lưu hoặc xóa ID lớp học phần đang chọn vào `localStorage`. */
function writeStored(courseId, sectionId) {
  try {
    if (sectionId == null) window.localStorage.removeItem(storageKey(courseId))
    else window.localStorage.setItem(storageKey(courseId), String(sectionId))
  } catch {
    // The choice simply is not remembered.
  }
}

/**
 * Quản lý danh sách lớp học phần và lớp đang được chọn của một khóa học.
 * @param {string|number} courseId ID khóa học.
 * @param {{ allowAll?: boolean }} options Cho phép `selectedId` bằng `null` (tất cả lớp).
 */
export function useClassSections(courseId, { allowAll = false } = {}) {
  const sections = ref([])
  const selectedId = ref(null)
  const loading = ref(false)
  const selected = computed(() => sections.value.find((section) => section.id === selectedId.value) || null)
  const hasSeveral = computed(() => sections.value.length > 1)

  /** Xác định lớp học phần mặc định từ `localStorage` hoặc phần tử đầu tiên. */
  function resolveSelection() {
    const stored = readStored(courseId)
    if (stored != null && sections.value.some((section) => section.id === stored)) selectedId.value = stored
    else if (allowAll) selectedId.value = null
    else selectedId.value = sections.value[0]?.id ?? null
  }

  /** Tải danh sách lớp học phần từ API và đồng bộ lựa chọn hiện tại. */
  async function load() {
    loading.value = true
    try {
      const result = await classSectionService.list(courseId)
      sections.value = result.class_sections || []
      if (selectedId.value == null || !sections.value.some((section) => section.id === selectedId.value)) resolveSelection()
    } finally {
      loading.value = false
    }
  }

  /** Chọn một lớp học phần và ghi nhớ lựa chọn vào `localStorage`. */
  function select(sectionId) {
    selectedId.value = sectionId === '' || sectionId == null ? null : Number(sectionId)
    if (selectedId.value != null || allowAll) writeStored(courseId, selectedId.value)
  }

  return { sections, selectedId, selected, hasSeveral, loading, load, select }
}
