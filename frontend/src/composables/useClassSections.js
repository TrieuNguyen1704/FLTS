import { computed, ref } from 'vue'
import { classSectionService } from '../services/classSectionService'

// The selected section is remembered per course so the course page, library and analytics agree.
// Storage can be unavailable (private mode, blocked site data), so every access is guarded.
const storageKey = (courseId) => `flts.classSection.${courseId}`

function readStored(courseId) {
  try {
    const value = window.localStorage.getItem(storageKey(courseId))
    return value ? Number(value) : null
  } catch {
    return null
  }
}

function writeStored(courseId, sectionId) {
  try {
    if (sectionId == null) window.localStorage.removeItem(storageKey(courseId))
    else window.localStorage.setItem(storageKey(courseId), String(sectionId))
  } catch {
    // The choice simply is not remembered.
  }
}

/**
 * @param {string|number} courseId
 * @param {{ allowAll?: boolean }} options allowAll lets the selection be null, meaning "every section".
 */
export function useClassSections(courseId, { allowAll = false } = {}) {
  const sections = ref([])
  const selectedId = ref(null)
  const loading = ref(false)
  const selected = computed(() => sections.value.find((section) => section.id === selectedId.value) || null)
  const hasSeveral = computed(() => sections.value.length > 1)

  function resolveSelection() {
    const stored = readStored(courseId)
    if (stored != null && sections.value.some((section) => section.id === stored)) selectedId.value = stored
    else if (allowAll) selectedId.value = null
    else selectedId.value = sections.value[0]?.id ?? null
  }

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

  function select(sectionId) {
    selectedId.value = sectionId === '' || sectionId == null ? null : Number(sectionId)
    if (selectedId.value != null || allowAll) writeStored(courseId, selectedId.value)
  }

  return { sections, selectedId, selected, hasSeveral, loading, load, select }
}
