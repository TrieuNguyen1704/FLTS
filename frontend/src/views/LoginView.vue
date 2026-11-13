<script setup>
import BrandLogo from '../components/BrandLogo.vue'
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BaseButton from '../components/BaseButton.vue'
import BaseInput from '../components/BaseInput.vue'
import { authStore } from '../stores/auth'
import { toast } from '../stores/toast'

const router = useRouter()
const route = useRoute()
const form = reactive({ email: String(route.query.email || ''), password: '' })
const error = ref('')
const loading = ref(false)

function fillDemo(email, pass = 'DemoPass123!') {
  form.email = email
  form.password = pass
  error.value = ''
}

async function submit() {
  error.value = ''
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
        <strong>Bạn là giảng viên?</strong> Chỉ cần tải giáo trình lên, hệ thống sẽ gợi ý sẵn câu hỏi trắc nghiệm, thẻ ghi nhớ, sơ đồ tư duy và slide bám sát nội dung từng bài. Thầy cô chỉnh sửa theo ý mình rồi giao cho lớp chỉ trong vài phút.
      </p>
      <p>
        <strong>Bạn là sinh viên?</strong> Xem trước bài ở nhà theo nhịp của riêng mình, ôn lại bằng thẻ ghi nhớ đúng lúc sắp quên, làm bài kiểm tra nhanh để biết mình đã hiểu đến đâu, và bước vào lớp với tâm thế tự tin.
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
      <form @submit.prevent="submit">
        <BaseInput
          v-model="form.email"
          label="Địa chỉ Email"
          type="email"
          placeholder="ten@example.com"
          required
        />
        <BaseInput
          v-model="form.password"
          label="Mật khẩu"
          type="password"
          placeholder="••••••••"
          required
        />

        <p v-if="error" class="form-alert" role="alert">{{ error }}</p>

        <BaseButton type="submit" :loading="loading" class="button--full">
          Đăng nhập vào FLTS
        </BaseButton>
      </form>

      <!-- Quick Demo Access Pills for Capstone Evaluation -->
      <div class="demo-accounts">
        <span>Tài khoản Demo:</span>
        <button type="button" @click="fillDemo('lecturer@flts.test')">Giảng viên</button>
        <button type="button" @click="fillDemo('student@flts.test')">Sinh viên</button>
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

.login-card__header h1 {
  font-size: 1.75rem;
  font-weight: 750;
  color: var(--color-text);
  margin-bottom: 6px;
}
</style>
