<script setup>
import BrandLogo from '../components/BrandLogo.vue'
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BaseButton from '../components/BaseButton.vue'
import BaseInput from '../components/BaseInput.vue'
import { authStore } from '../stores/auth'
import { authService } from '../services/authService'
import { toast } from '../stores/toast'

const router = useRouter()
const route = useRoute()
const form = reactive({ email: String(route.query.email || ''), password: '' })
const error = ref('')
const loading = ref(false)
const unverified = ref(false)
const resending = ref(false)

async function resendVerification() {
  resending.value = true
  try {
    const data = await authService.resendVerification(form.email)
    toast.show(data.message)
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    resending.value = false
  }
}

function fillDemo(email, pass = 'DemoPass123!') {
  form.email = email
  form.password = pass
  error.value = ''
}

async function submit() {
  error.value = ''
  unverified.value = false
  if (!form.email || !form.password) {
    error.value = 'Vui lòng nhập đầy đủ email và mật khẩu để tiếp tục.'
    return
  }
  loading.value = true
  try {
    const user = await authStore.login(form)
    toast.show(`Chào mừng trở lại, ${user.name}.`)
    const fallback = user.role === 'student'
      ? { name: 'student-dashboard' }
      : user.role === 'admin'
        ? { name: 'admin-dashboard' }
        : { name: 'lecturer-dashboard' }
    router.push(route.query.redirect || fallback)
  } catch (requestError) {
    unverified.value = requestError.code === 'email_unverified'
    error.value = requestError.message || 'Đăng nhập không thành công. Vui lòng kiểm tra lại thông tin.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="login-page">
    <!-- Left Hero Banner: Coursera EdTech Style -->
    <div class="login-page__intro">
      <BrandLogo variant="full" on-dark :size="52" />
      <p class="login-page__eyebrow">FLIPPED LEARNING TEACHING SYSTEM</p>
      <h1>Học trước, không khó<br />Hiểu sâu, không âu lo</h1>
      <p>
        <strong>Dành cho giảng viên:</strong> Nền tảng ứng dụng mô hình lớp học đảo ngược, hỗ trợ phân tích giáo trình, bài giảng và chuyển hóa thành các loại học liệu phục vụ học tập và kiểm tra cho sinh viên chỉ trong tích tắc.
      </p>
      <p>
        <strong>Dành cho sinh viên:</strong> Nơi bạn có thể xem trước nội dung, ôn tập thuật ngữ và kiến thức chuyên ngành với thẻ ghi nhớ thông minh, cùng các chế độ học và kiểm tra để bước vào buổi học với tâm thế tự tin.
      </p>
    </div>

    <!-- Right Login Card -->
    <main class="login-card">
      <div class="login-card__header">
        <h1>Đăng nhập</h1>
        <p class="muted">Chào mừng trở lại! Vui lòng nhập thông tin để truy cập hệ thống.</p>
      </div>

      <p v-if="route.query.reason === 'session-expired'" class="session-notice" role="status">
        Phiên đăng nhập đã hết hoặc tài khoản vừa đăng nhập ở nơi khác. Vui lòng đăng nhập lại để tiếp tục.
      </p>
      <p v-if="route.query.verified === '1'" class="session-notice session-notice--ok" role="status">
        Tài khoản đã được kích hoạt. Bạn có thể đăng nhập ngay.
      </p>
      <p v-else-if="route.query.verified === 'invalid'" class="session-notice" role="status">
        Liên kết kích hoạt không hợp lệ hoặc đã hết hạn. Hãy đăng nhập rồi chọn "Gửi lại thư kích hoạt".
      </p>
      <form @submit.prevent="submit">
        <BaseInput
          v-model="form.email"
          label="Địa chỉ Email"
          type="email"
          placeholder="ten@example.com"
          autocomplete="username"
          required
        />
        <BaseInput
          v-model="form.password"
          label="Mật khẩu"
          type="password"
          placeholder="••••••••"
          autocomplete="current-password"
          required
        />

        <p v-if="error" class="form-alert" role="alert">{{ error }}</p>
        <BaseButton v-if="unverified" type="button" variant="secondary" :loading="resending" class="button--full" @click="resendVerification">
          Gửi lại thư kích hoạt
        </BaseButton>

        <BaseButton type="submit" :loading="loading" class="button--full">
          Đăng nhập vào FLTS
        </BaseButton>
      </form>

      <!-- Quick Demo Access Pills for Capstone Evaluation -->
      <div class="demo-accounts">
        <span>Tài khoản Demo:</span>
        <button type="button" @click="fillDemo('lan.nguyen@flts.test')">Giảng viên</button>
        <button type="button" @click="fillDemo('khanhlinh.mth@flts.test')">Sinh viên</button>
        <button type="button" @click="fillDemo('admin@flts.test')">Admin</button>
      </div>

      <p class="login-card__actions">
        <RouterLink :to="{ name: 'register' }">Đăng ký tài khoản mới</RouterLink>
        <RouterLink :to="{ name: 'password-recovery' }">Quên mật khẩu?</RouterLink>
      </p>
    </main>
  </div>
</template>

<style scoped>
.session-notice {
  margin: 0 0 var(--space-4);
  padding: 10px 12px;
  border: 1px solid var(--color-warning-border);
  border-radius: var(--radius-md);
  background: var(--color-warning-bg);
  color: var(--color-warning);
  font-size: 0.875rem;
}

.session-notice--ok {
  border-color: var(--color-success-border);
  background: var(--color-success-bg);
  color: var(--color-success);
}

.login-card__header h1 {
  font-size: 1.75rem;
  font-weight: 750;
  color: var(--color-text);
  margin-bottom: 6px;
}
</style>
