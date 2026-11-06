import { ref } from 'vue'

// UI preference only. Stored under its own key so it never touches the auth session (flts_token / flts_user).
const STORAGE_KEY = 'flts_theme'
const darkQuery = window.matchMedia('(prefers-color-scheme: dark)')

function readPreference() {
  try {
    const value = localStorage.getItem(STORAGE_KEY)
    return value === 'light' || value === 'dark' ? value : 'system'
  } catch {
    return 'system'
  }
}

export const themePreference = ref(readPreference())
export const activeTheme = ref('light')

function applyTheme() {
  const theme = themePreference.value === 'system' ? (darkQuery.matches ? 'dark' : 'light') : themePreference.value
  activeTheme.value = theme
  document.documentElement.dataset.theme = theme
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#161a20' : '#ffffff')
}

export function initTheme() {
  applyTheme()
  darkQuery.addEventListener('change', () => {
    if (themePreference.value === 'system') applyTheme()
  })
}

export function toggleTheme() {
  themePreference.value = activeTheme.value === 'dark' ? 'light' : 'dark'
  try {
    localStorage.setItem(STORAGE_KEY, themePreference.value)
  } catch {
    // Private browsing can block storage; the theme still applies for this visit.
  }
  applyTheme()
}
