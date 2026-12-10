import { ref } from 'vue'

// UI preference only. Stored under its own key so it never touches the auth session (flts_token / flts_user).
const STORAGE_KEY = 'flts_theme'
const darkQuery = window.matchMedia('(prefers-color-scheme: dark)')

/** Đọc tùy chọn giao diện sáng/tối đã lưu từ `localStorage`, mặc định là `'system'`. */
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

/** Áp dụng giao diện sáng hoặc tối lên thẻ gốc `<html>` và thẻ meta `theme-color`. */
function applyTheme() {
  const theme = themePreference.value === 'system' ? (darkQuery.matches ? 'dark' : 'light') : themePreference.value
  activeTheme.value = theme
  document.documentElement.dataset.theme = theme
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#161a20' : '#ffffff')
}

/** Khởi tạo giao diện và lắng nghe thay đổi chế độ màu của hệ điều hành. */
export function initTheme() {
  applyTheme()
  darkQuery.addEventListener('change', () => {
    if (themePreference.value === 'system') applyTheme()
  })
}

/** Chuyển đổi qua lại giữa giao diện sáng và tối rồi lưu vào `localStorage`. */
export function toggleTheme() {
  themePreference.value = activeTheme.value === 'dark' ? 'light' : 'dark'
  try {
    localStorage.setItem(STORAGE_KEY, themePreference.value)
  } catch {
    // Private browsing can block storage; the theme still applies for this visit.
  }
  applyTheme()
}
