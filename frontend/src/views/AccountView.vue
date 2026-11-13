<script setup>
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import BaseButton from '../components/BaseButton.vue'
import BaseInput from '../components/BaseInput.vue'
import { authService } from '../services/authService'
import { authStore } from '../stores/auth'
import { toast } from '../stores/toast'

const router = useRouter()
const user = computed(() => authStore.user.value)
const ROLE_LABELS = { admin: 'Quản trị viên', lecturer: 'Giảng viên', student: 'Sinh viên' }

const profile = reactive({ name: user.value?.name || '' })
const profileErrors = ref({})
const savingProfile = ref(false)

const passwords = reactive({ current_password: '', password: '', password_confirmation: '' })
const passwordErrors = ref({})
const savingPassword = ref(false)

async function saveProfile() {
  profileErrors.value = {}
  savingProfile.value = true
  try {
    const data = await authService.updateProfile({ name: profile.name })
    authStore.setUser(data.user)
    profile.name = data.user.name
    toast.show(data.message || 'Đã cập nhật thông tin tài khoản.')
  } catch (error) {
    profileErrors.value = error.errors || {}
    if (!error.errors?.name) toast.show(error.message || 'Không thể lưu thông tin tài khoản.', 'error')
  } finally {
    savingProfile.value = false
  }
}

async function changePassword() {
  passwordErrors.value = {}
  if (passwords.password !== passwords.password_confirmation) {
    passwordErrors.value = { password_confirmation: ['Mật khẩu xác nhận không khớp.'] }
    return
  }
  savingPassword.value = true
  try {
    const data = await authService.changePassword({ ...passwords })
    // The server revoked every session, this one included.
    authStore.expire()
    toast.show(data.message || 'Đã đổi mật khẩu. Vui lòng đăng nhập lại.')
    router.push({ name: 'login' })
  } catch (error) {
    passwordErrors.value = error.errors || {}
    if (!Object.keys(passwordErrors.value).length) toast.show(error.message || 'Không thể đổi mật khẩu.', 'error')
  } finally {
    savingPassword.value = false
  }
}
</script>

<template>
  <section class="page-heading">
    <div>
      <span class="eyebrow">TÀI KHOẢN</span>
      <h1>Tài khoản của tôi</h1>
      <p>{{ user?.email }} · {{ ROLE_LABELS[user?.role] || 'Người dùng' }}</p>
    </div>
  </section>

  <div class="account-grid">
    <form class="account-panel" @submit.prevent="saveProfile">
      <h2>Thông tin cá nhân</h2>
      <BaseInput v-model="profile.name" label="Họ và tên" required :error="profileErrors.name?.[0]" />
      <BaseInput :model-value="user?.email || ''" label="Email" type="email" disabled />
      <p class="account-note">Email dùng để đăng nhập nên không đổi ở đây. Cần đổi email, hãy liên hệ quản trị viên.</p>
      <BaseButton type="submit" :loading="savingProfile">Lưu thông tin</BaseButton>
    </form>

    <form class="account-panel" @submit.prevent="changePassword">
      <h2>Đổi mật khẩu</h2>
      <BaseInput v-model="passwords.current_password" label="Mật khẩu hiện tại" type="password" required :error="passwordErrors.current_password?.[0]" />
      <BaseInput v-model="passwords.password" label="Mật khẩu mới" type="password" required :error="passwordErrors.password?.[0]" />
      <BaseInput v-model="passwords.password_confirmation" label="Nhập lại mật khẩu mới" type="password" required :error="passwordErrors.password_confirmation?.[0]" />
      <p class="account-note">Ít nhất 8 ký tự, có cả chữ và số. Sau khi đổi, bạn sẽ được đăng xuất khỏi mọi thiết bị và cần đăng nhập lại.</p>
      <BaseButton type="submit" :loading="savingPassword">Đổi mật khẩu</BaseButton>
    </form>
  </div>
</template>

<style scoped>
.account-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: var(--space-5, 20px); align-items: start; }
.account-panel { display: grid; gap: 14px; border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); padding: 22px; background: var(--color-surface); }
.account-panel h2 { margin: 0 0 4px; font-size: 1.0625rem; }
.account-panel :deep(.button) { justify-self: start; }
.account-note { margin: 0; color: var(--color-text-2); font-size: 0.8125rem; line-height: 1.5; }
</style>
