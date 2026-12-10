import { computed, reactive } from 'vue'
import { authService } from '../services/authService'

const TOKEN_KEY = 'flts_token'
const USER_KEY = 'flts_user'

/** Đọc thông tin người dùng đã lưu từ `localStorage`, trả về `null` nếu dữ liệu không hợp lệ. */
function storedUser() {
  try {
    return JSON.parse(localStorage.getItem(USER_KEY) || 'null')
  } catch {
    return null
  }
}

const state = reactive({
  token: localStorage.getItem(TOKEN_KEY) || '',
  user: storedUser(),
  initialized: false,
})

/** Lưu token và thông tin người dùng hiện tại vào `localStorage`. */
function persist() {
  localStorage.setItem(TOKEN_KEY, state.token)
  localStorage.setItem(USER_KEY, JSON.stringify(state.user))
}

/** Xóa toàn bộ thông tin phiên đăng nhập khỏi bộ nhớ tạm và `localStorage`. */
function clear() {
  state.token = ''
  state.user = null
  localStorage.removeItem(TOKEN_KEY)
  localStorage.removeItem(USER_KEY)
}

/** Khởi tạo và xác thực lại phiên đăng nhập từ token đã lưu trên trình duyệt. */
async function initialize() {
  if (state.initialized) return Boolean(state.token && state.user)
  state.initialized = true
  if (!state.token) return false

  try {
    // A persisted token is untrusted until the API resolves it to the current user and role.
    state.user = (await authService.me()).user
    persist()
    return true
  } catch {
    clear()
    return false
  }
}

/** Đăng nhập bằng thông tin xác thực và lưu phiên làm việc mới. */
async function login(credentials) {
  const data = await authService.login(credentials)
  state.token = data.token
  state.user = data.user
  state.initialized = true
  persist()
  return data.user
}

/** Đăng xuất khỏi hệ thống và dọn dẹp phiên đăng nhập cục bộ. */
async function logout() {
  try {
    if (state.token) await authService.logout()
  } catch {
    // The backend may already have invalidated a saved token after another login.
    // Local sign-out must still complete and return the user to the Login view.
  } finally {
    clear()
    state.initialized = true
  }
}

// The account page saved new profile fields; keep the top bar and the saved copy in step.
/** Cập nhật thông tin người dùng hiện tại trong store và `localStorage`. */
function setUser(user) {
  state.user = user
  persist()
}

// The server no longer accepts the token: forget it locally without calling the API again.
/** Xóa phiên đăng nhập cục bộ khi token bị máy chủ từ chối mà không gọi API đăng xuất. */
function expire() {
  clear()
  state.initialized = true
}

export const authStore = {
  user: computed(() => state.user),
  token: computed(() => state.token),
  isAuthenticated: computed(() => Boolean(state.token && state.user)),
  role: computed(() => state.user?.role || null),
  initialize,
  login,
  logout,
  expire,
  setUser,
}
