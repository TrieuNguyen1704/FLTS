<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { PhClock, PhEnvelopeSimple, PhFire, PhLink, PhPhone, PhTrophy } from '@phosphor-icons/vue'
import ActivityHeatmap from '../components/ActivityHeatmap.vue'
import AppState from '../components/AppState.vue'
import { profileService } from '../services/profileService'

const route = useRoute()
const profile = ref(null)
const loading = ref(true)
const error = ref('')
const ROLE_LABELS = { lecturer: 'Giảng viên', student: 'Sinh viên', admin: 'Quản trị viên' }

const initials = computed(() => (profile.value?.name || '?').trim().split(/\s+/).slice(-2).map((part) => part[0]).join('').toUpperCase())

/** Lấy nhãn hiển thị cho liên kết ngoài từ label hoặc tên miền URL. */
function linkLabel(link) {
  if (link.label) return link.label
  try {
    return new URL(link.url).hostname.replace(/^www\./, '')
  } catch {
    return link.url
  }
}

/** Tải thông tin hồ sơ người dùng theo mã định danh trên route. */
async function load() {
  loading.value = true
  error.value = ''
  try {
    profile.value = (await profileService.get(route.params.id)).profile
  } catch (requestError) {
    profile.value = null
    error.value = requestError.message || 'Không thể mở hồ sơ này.'
  } finally {
    loading.value = false
  }
}

watch(() => route.params.id, load, { immediate: true })
</script>

<template>
  <AppState v-if="loading" type="loading" title="Đang tải" message="Đang mở hồ sơ." />
  <AppState v-else-if="error" type="error" title="Không xem được hồ sơ" :message="error" />
  <article v-else-if="profile" class="profile">
    <div class="profile__cover" :style="profile.cover_url ? { backgroundImage: `url(${profile.cover_url})` } : null" />
    <header class="profile__header">
      <img v-if="profile.avatar_url" class="profile__avatar" :src="profile.avatar_url" alt="" />
      <span v-else class="profile__avatar profile__avatar--empty" aria-hidden="true">{{ initials }}</span>
      <div class="profile__identity">
        <h1>{{ profile.name }}</h1>
        <p>{{ ROLE_LABELS[profile.role] || 'Người dùng' }}<template v-if="profile.class"> · {{ profile.class.class_section }}, {{ profile.class.course }}</template></p>
      </div>
      <RouterLink v-if="profile.is_me" class="button button--secondary profile__edit" :to="{ name: 'account' }">Sửa hồ sơ</RouterLink>
    </header>

    <div class="profile__body">
      <section class="profile__card">
        <h2>Giới thiệu</h2>
        <p v-if="profile.bio" class="profile__bio">{{ profile.bio }}</p>
        <p v-else class="muted">{{ profile.is_me ? 'Bạn chưa viết giới thiệu.' : 'Chưa có giới thiệu.' }}</p>
        <ul v-if="profile.links.length" class="profile__links">
          <li v-for="link in profile.links" :key="link.url">
            <a :href="link.url" target="_blank" rel="noopener noreferrer nofollow"><PhLink :size="16" /> {{ linkLabel(link) }}</a>
          </li>
        </ul>
        <template v-if="profile.contact && (profile.contact.email || profile.contact.phone || profile.contact.office_hours)">
          <h2>Liên hệ</h2>
          <ul class="profile__links">
            <li v-if="profile.contact.email"><a :href="`mailto:${profile.contact.email}`"><PhEnvelopeSimple :size="16" /> {{ profile.contact.email }}</a></li>
            <li v-if="profile.contact.phone"><a :href="`tel:${profile.contact.phone.replace(/[^+0-9]/g, '')}`"><PhPhone :size="16" /> {{ profile.contact.phone }}</a></li>
            <li v-if="profile.contact.office_hours" class="profile__note"><PhClock :size="16" /> {{ profile.contact.office_hours }}</li>
          </ul>
        </template>
        <template v-if="profile.courses">
          <h2>Giảng dạy</h2>
          <ul class="profile__courses">
            <li v-for="course in profile.courses" :key="course.id">{{ course.name }} <small>{{ course.code }}</small></li>
          </ul>
        </template>
      </section>

      <section v-if="profile.activity" class="profile__card">
        <h2>Học tập</h2>
        <div class="profile__stats">
          <div><PhFire :size="22" weight="fill" class="flame" /><strong>{{ profile.activity.streak }}</strong><span>ngày học liên tiếp</span></div>
          <div v-if="profile.class?.rank"><PhTrophy :size="22" weight="fill" class="trophy" /><strong>{{ profile.class.rank }}/{{ profile.class.student_count }}</strong><span>hạng tháng này trong lớp</span></div>
          <div v-if="profile.class?.month_points !== null && profile.class?.month_points !== undefined"><strong>{{ profile.class.month_points }}</strong><span>điểm tháng này</span></div>
        </div>
        <ActivityHeatmap :days="profile.activity.heatmap" />
      </section>
    </div>
  </article>
</template>

<style scoped>
.profile { overflow: hidden; border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); background: var(--color-surface); }
.profile__cover { aspect-ratio: 4 / 1; max-height: 260px; width: 100%; background: linear-gradient(120deg, var(--color-accent), var(--color-accent-soft)) center / cover no-repeat; }
.profile__header { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-end; padding: 0 24px 16px; margin-top: -52px; }
.profile__avatar { width: 112px; height: 112px; border: 4px solid var(--color-surface); border-radius: 50%; object-fit: cover; background: var(--color-surface); }
.profile__avatar--empty { display: grid; place-items: center; background: var(--color-accent-soft); color: var(--color-accent); font-size: 2.25rem; font-weight: 800; }
.profile__identity { flex: 1; min-width: 200px; }
.profile__identity h1 { margin: 0; font-size: 1.5rem; }
.profile__identity p { margin: 4px 0 0; color: var(--color-text-2); }
.profile__edit { text-decoration: none; }
.profile__body { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: 20px; padding: 0 24px 24px; }
.profile__card { min-width: 0; padding: 18px; border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); }
.profile__card h2 { margin: 0 0 10px; font-size: 1rem; }
.profile__card h2:not(:first-child) { margin-top: 18px; }
.profile__bio { margin: 0; white-space: pre-line; line-height: 1.6; }
.profile__links, .profile__courses { display: grid; gap: 6px; margin: 12px 0 0; padding: 0; list-style: none; }
.profile__links a { display: inline-flex; gap: 6px; align-items: center; color: var(--color-accent); font-weight: 600; text-decoration: none; }
.profile__links a:hover, .profile__links a:focus-visible { text-decoration: underline; }
.profile__note { display: flex; gap: 6px; align-items: center; }
.profile__courses small { color: var(--color-text-2); }
.profile__stats { display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 14px; }
.profile__stats div { display: grid; grid-template-columns: auto auto; gap: 0 6px; align-items: center; }
.profile__stats strong { font-size: 1.25rem; }
.profile__stats span { grid-column: 1 / -1; color: var(--color-text-2); font-size: 0.8125rem; }
.flame { color: #f97316; }
.trophy { color: #eab308; }
@media (max-width: 560px) {
  .profile__header { padding: 0 16px 12px; margin-top: -40px; }
  .profile__avatar { width: 84px; height: 84px; }
  .profile__body { padding: 0 16px 16px; }
}
</style>
