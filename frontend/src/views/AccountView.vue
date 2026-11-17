<script setup>
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { PhPlus, PhTrash } from '@phosphor-icons/vue'
import BaseButton from '../components/BaseButton.vue'
import BaseInput from '../components/BaseInput.vue'
import { authService } from '../services/authService'
import { authStore } from '../stores/auth'
import { toast } from '../stores/toast'

const router = useRouter()
const user = computed(() => authStore.user.value)
const ROLE_LABELS = { admin: 'Quản trị viên', lecturer: 'Giảng viên', student: 'Sinh viên' }
const MAX_LINKS = 5
const MAX_AVATAR_MB = 2

const profile = reactive({
  name: user.value?.name || '',
  bio: user.value?.profile?.bio || '',
  links: (user.value?.profile?.links || []).map((link) => ({ label: link.label || '', url: link.url })),
  ranking_anonymous: Boolean(user.value?.profile?.ranking_anonymous),
})
const profileErrors = ref({})
const savingProfile = ref(false)

const avatarInput = ref(null)
const savingAvatar = ref(false)
const avatarError = ref('')
const initials = computed(() => (user.value?.name || 'U').trim().split(/\s+/).slice(-2).map((part) => part[0]).join('').toUpperCase())

const passwords = reactive({ current_password: '', password: '', password_confirmation: '' })
const passwordErrors = ref({})
const savingPassword = ref(false)

async function pickAvatar(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  avatarError.value = ''
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
    avatarError.value = 'Ảnh đại diện phải là JPG, PNG hoặc WebP.'
    return
  }
  if (file.size > MAX_AVATAR_MB * 1024 * 1024) {
    avatarError.value = `Ảnh đại diện tối đa ${MAX_AVATAR_MB} MB.`
    return
  }
  savingAvatar.value = true
  try {
    const data = await authService.uploadAvatar(file)
    authStore.setUser(data.user)
    toast.show(data.message || 'Đã cập nhật ảnh đại diện.')
  } catch (error) {
    avatarError.value = error.errors?.avatar?.[0] || error.message || 'Không thể tải ảnh lên.'
  } finally {
    savingAvatar.value = false
  }
}

async function removeAvatar() {
  savingAvatar.value = true
  try {
    const data = await authService.removeAvatar()
    authStore.setUser(data.user)
    toast.show(data.message || 'Đã gỡ ảnh đại diện.')
  } catch (error) {
    toast.show(error.message || 'Không thể gỡ ảnh đại diện.', 'error')
  } finally {
    savingAvatar.value = false
  }
}

function addLink() {
  if (profile.links.length < MAX_LINKS) profile.links.push({ label: '', url: 'https://' })
}

async function saveProfile() {
  profileErrors.value = {}
  savingProfile.value = true
  try {
    const data = await authService.updateProfile({
      name: profile.name,
      bio: profile.bio.trim() || null,
      links: profile.links.filter((link) => link.url.trim() && link.url.trim() !== 'https://').map((link) => ({ label: link.label.trim() || null, url: link.url.trim() })),
      ranking_anonymous: profile.ranking_anonymous,
    })
    authStore.setUser(data.user)
    profile.name = data.user.name
    toast.show(data.message || 'Đã cập nhật thông tin tài khoản.')
  } catch (error) {
    profileErrors.value = error.errors || {}
    if (!Object.keys(profileErrors.value).length) toast.show(error.message || 'Không thể lưu thông tin tài khoản.', 'error')
  } finally {
    savingProfile.value = false
  }
}

function linkError(index) {
  return profileErrors.value[`links.${index}.url`]?.[0] || profileErrors.value[`links.${index}.label`]?.[0] || ''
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
      <div class="avatar-editor">
        <img v-if="user?.avatar_url" class="avatar-editor__image" :src="user.avatar_url" alt="Ảnh đại diện" />
        <div v-else class="avatar-editor__image avatar-editor__image--empty" aria-hidden="true">{{ initials }}</div>
        <div class="avatar-editor__actions">
          <input ref="avatarInput" class="sr-only" type="file" accept="image/jpeg,image/png,image/webp" @change="pickAvatar" />
          <BaseButton type="button" variant="secondary" :loading="savingAvatar" @click="avatarInput.click()">
            {{ user?.avatar_url ? 'Đổi ảnh' : 'Tải ảnh lên' }}
          </BaseButton>
          <button v-if="user?.avatar_url" type="button" class="link-button" :disabled="savingAvatar" @click="removeAvatar">Gỡ ảnh</button>
          <small>JPG, PNG hoặc WebP, tối đa {{ MAX_AVATAR_MB }} MB. Ảnh được cắt vuông.</small>
          <small v-if="avatarError" class="field__error" role="alert">{{ avatarError }}</small>
        </div>
      </div>

      <BaseInput v-model="profile.name" label="Họ và tên" required :error="profileErrors.name?.[0]" />
      <BaseInput :model-value="user?.email || ''" label="Email" type="email" disabled />
      <label class="field">
        <span class="field__label">Giới thiệu ngắn</span>
        <textarea v-model="profile.bio" maxlength="300" rows="3" placeholder="Vài dòng về bạn, ngành học, sở thích…" />
        <small class="field__hint">{{ profile.bio.length }}/300</small>
        <small v-if="profileErrors.bio" class="field__error">{{ profileErrors.bio[0] }}</small>
      </label>

      <fieldset class="link-editor">
        <legend class="field__label">Liên kết (Facebook, GitHub, LinkedIn…)</legend>
        <div v-for="(link, index) in profile.links" :key="index" class="link-editor__row">
          <input v-model="link.label" maxlength="40" placeholder="Tên (vd: GitHub)" :aria-label="`Tên liên kết ${index + 1}`" />
          <input v-model="link.url" type="url" placeholder="https://…" :aria-label="`Địa chỉ liên kết ${index + 1}`" />
          <button type="button" class="icon-button" :aria-label="`Xóa liên kết ${index + 1}`" @click="profile.links.splice(index, 1)"><PhTrash :size="18" /></button>
          <small v-if="linkError(index)" class="field__error link-editor__error">{{ linkError(index) }}</small>
        </div>
        <button v-if="profile.links.length < MAX_LINKS" type="button" class="link-button link-editor__add" @click="addLink">
          <PhPlus :size="16" /> Thêm liên kết
        </button>
      </fieldset>

      <label v-if="user?.role === 'student'" class="checkbox-field">
        <input v-model="profile.ranking_anonymous" type="checkbox" />
        <span>Ẩn tên và ảnh của tôi trên bảng xếp hạng lớp (giảng viên vẫn thấy tên thật)</span>
      </label>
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
.avatar-editor { display: flex; gap: 16px; align-items: center; }
.avatar-editor__image { width: 88px; height: 88px; flex: 0 0 88px; border-radius: 50%; object-fit: cover; }
.avatar-editor__image--empty { display: grid; place-items: center; background: var(--color-accent-soft); color: var(--color-accent); font-size: 1.75rem; font-weight: 700; }
.avatar-editor__actions { display: grid; gap: 6px; justify-items: start; }
.avatar-editor__actions small { color: var(--color-text-2); font-size: 0.8125rem; }
.field textarea { width: 100%; resize: vertical; }
.link-editor { display: grid; gap: 8px; margin: 0; padding: 0; border: 0; }
.link-editor__row { display: grid; grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.6fr) auto; gap: 8px; align-items: center; }
.link-editor__row input { min-width: 0; }
.link-editor__error { grid-column: 1 / -1; }
.link-editor__add { display: inline-flex; gap: 4px; align-items: center; justify-self: start; }
.checkbox-field { display: flex; gap: 10px; align-items: flex-start; font-size: 0.9rem; }
.checkbox-field input { margin-top: 3px; }
@media (max-width: 520px) {
  .link-editor__row { grid-template-columns: 1fr auto; }
  .link-editor__row input:first-child { grid-column: 1 / -1; }
}
</style>
