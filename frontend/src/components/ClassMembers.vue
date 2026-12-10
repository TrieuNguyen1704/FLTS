<script setup>
import { computed, onMounted, ref } from 'vue'
import { PhChalkboardTeacher, PhEnvelopeSimple, PhPhone, PhClock } from '@phosphor-icons/vue'
import { profileService } from '../services/profileService'

// Student course page: who teaches the class and who studies in it, with the contact each one shares.
const props = defineProps({ courseId: { type: [String, Number], required: true } })
const data = ref(null)
const search = ref('')
const failed = ref(false)

/**
 * Tạo chữ viết tắt tối đa 2 ký tự từ họ tên thành viên để hiển thị avatar.
 */
const initials = (name) => (name || '?').trim().split(/\s+/).slice(-2).map((part) => part[0]).join('').toUpperCase()
const members = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('vi')
  return (data.value?.members || []).filter((member) => !query || member.name.toLocaleLowerCase('vi').includes(query))
})

onMounted(async () => {
  try {
    data.value = await profileService.members(props.courseId)
  } catch {
    failed.value = true
  }
})
</script>

<template>
  <section v-if="data" class="class-members">
    <article v-if="data.lecturer" class="lecturer-card">
      <img v-if="data.lecturer.avatar_url" class="member-avatar member-avatar--large" :src="data.lecturer.avatar_url" alt="" />
      <span v-else class="member-avatar member-avatar--large member-avatar--empty" aria-hidden="true">{{ initials(data.lecturer.name) }}</span>
      <div class="lecturer-card__body">
        <span class="eyebrow"><PhChalkboardTeacher :size="14" /> GIẢNG VIÊN</span>
        <RouterLink class="lecturer-card__name" :to="{ name: 'profile', params: { id: data.lecturer.id } }">{{ data.lecturer.name }}</RouterLink>
        <ul class="contact-list">
          <li v-if="data.lecturer.contact.email"><PhEnvelopeSimple :size="16" /><a :href="`mailto:${data.lecturer.contact.email}`">{{ data.lecturer.contact.email }}</a></li>
          <li v-if="data.lecturer.contact.phone"><PhPhone :size="16" /><a :href="`tel:${data.lecturer.contact.phone.replace(/[^+0-9]/g, '')}`">{{ data.lecturer.contact.phone }}</a></li>
          <li v-if="data.lecturer.contact.office_hours"><PhClock :size="16" />{{ data.lecturer.contact.office_hours }}</li>
          <li v-if="!data.lecturer.contact.email && !data.lecturer.contact.phone && !data.lecturer.contact.office_hours" class="muted">Giảng viên chưa chia sẻ thông tin liên hệ.</li>
        </ul>
      </div>
    </article>

    <article class="members-card">
      <header>
        <h2>Thành viên lớp {{ data.class_section?.name }} <small>({{ data.members.length }})</small></h2>
        <input v-model="search" type="search" aria-label="Tìm bạn cùng lớp" placeholder="Tìm theo tên" />
      </header>
      <ul class="members-list">
        <li v-for="member in members" :key="member.id">
          <img v-if="member.avatar_url && member.profile_visible" class="member-avatar" :src="member.avatar_url" alt="" />
          <span v-else class="member-avatar member-avatar--empty" aria-hidden="true">{{ initials(member.name) }}</span>
          <span class="members-list__name">
            <RouterLink v-if="member.profile_visible" :to="{ name: 'profile', params: { id: member.id } }">{{ member.name }}</RouterLink>
            <template v-else>{{ member.name }}</template>
            <small v-if="member.is_me"> (bạn)</small>
          </span>
          <span v-if="member.contact?.email" class="members-list__contact"><a :href="`mailto:${member.contact.email}`">{{ member.contact.email }}</a></span>
        </li>
      </ul>
      <p v-if="!members.length" class="muted">Không tìm thấy bạn nào.</p>
    </article>
  </section>
  <p v-else-if="failed" class="muted">Không tải được danh sách thành viên lớp.</p>
</template>

<style scoped>
.class-members { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); gap: 16px; margin-bottom: 20px; }
.lecturer-card, .members-card { min-width: 0; padding: 16px 18px; border: 1px solid var(--color-border); border-radius: var(--radius-md, 10px); background: var(--color-surface); }
.lecturer-card { display: flex; gap: 14px; align-items: flex-start; }
.lecturer-card__body { display: grid; gap: 4px; min-width: 0; }
.lecturer-card__body .eyebrow { display: inline-flex; gap: 4px; align-items: center; }
.lecturer-card__name { font-size: 1.05rem; font-weight: 700; color: inherit; text-decoration: none; }
.lecturer-card__name:hover, .lecturer-card__name:focus-visible { color: var(--color-accent); text-decoration: underline; }
.contact-list { display: grid; gap: 4px; margin: 6px 0 0; padding: 0; list-style: none; font-size: 0.875rem; }
.contact-list li { display: flex; gap: 6px; align-items: center; overflow-wrap: anywhere; }
.member-avatar { width: 32px; height: 32px; flex: 0 0 32px; border-radius: 50%; object-fit: cover; }
.member-avatar--large { width: 56px; height: 56px; flex-basis: 56px; }
.member-avatar--empty { display: grid; place-items: center; background: var(--color-accent-soft); color: var(--color-accent); font-weight: 700; font-size: 0.8rem; }
.members-card header { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; margin-bottom: 10px; }
.members-card h2 { margin: 0; font-size: 1rem; }
.members-card h2 small { color: var(--color-text-2); font-weight: 500; }
.members-card input { max-width: 220px; }
.members-list { display: grid; gap: 8px; max-height: 280px; margin: 0; padding: 0; overflow: auto; list-style: none; }
.members-list li { display: grid; grid-template-columns: 32px minmax(0, 1fr) auto; gap: 10px; align-items: center; font-size: 0.9rem; }
.members-list__name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.members-list__name a { color: inherit; font-weight: 600; text-decoration: none; }
.members-list__name a:hover, .members-list__name a:focus-visible { color: var(--color-accent); text-decoration: underline; }
.members-list__contact { font-size: 0.8125rem; }
@media (max-width: 860px) { .class-members { grid-template-columns: 1fr; } }
</style>
