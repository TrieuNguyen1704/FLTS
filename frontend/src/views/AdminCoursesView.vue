<script setup>
import { onMounted, reactive, ref } from 'vue'
import AppState from '../components/AppState.vue'
import BaseButton from '../components/BaseButton.vue'
import { adminService } from '../services/adminService'

const courses = ref([])
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const loading = ref(true)
const error = ref('')
const filters = reactive({
  q: '',
  sort: 'created_at',
  direction: 'desc',
  page: 1,
  per_page: 20,
})

const sortOptions = [
  { value: 'created_at', label: 'Ngày tạo' },
  { value: 'storage_bytes', label: 'Dung lượng lưu trữ' },
  { value: 'students_count', label: 'Số sinh viên' },
  { value: 'learning_objects_count', label: 'Số học liệu' },
]

/** Tải danh sách khóa học quản trị theo bộ lọc, sắp xếp và phân trang. */
async function loadCourses(page = 1) {
  filters.page = page
  loading.value = true
  error.value = ''
  try {
    const response = await adminService.listCourses(filters)
    courses.value = response.courses || []
    pagination.value = response.pagination || { current_page: 1, last_page: 1, total: 0 }
  } catch (requestError) {
    error.value = requestError.message || 'Không thể tải danh sách khóa học.'
  } finally {
    loading.value = false
  }
}

/** Chuyển đổi dung lượng từ byte sang chuỗi định dạng MB. */
function formatStorageMb(bytes) {
  const value = Number(bytes || 0) / (1024 * 1024)
  return `${value.toFixed(2)} MB`
}

/** Định dạng ngày tạo khóa học theo chuẩn tiếng Việt. */
function formatDate(value) {
  return value ? new Date(value).toLocaleDateString('vi-VN') : '—'
}

onMounted(() => loadCourses(1))
</script>

<template>
  <section class="page-heading">
    <div>
      <span class="eyebrow">QUẢN TRỊ HỆ THỐNG</span>
      <h1>Danh mục khóa học</h1>
      <p>Theo dõi toàn bộ khóa học trên hệ thống, giảng viên phụ trách, dung lượng tài liệu và mức độ sử dụng AI.</p>
    </div>
  </section>

  <form class="course-filters" @submit.prevent="loadCourses(1)">
    <input
      v-model.trim="filters.q"
      placeholder="Tìm theo mã khóa học, tên khóa học hoặc giảng viên"
      aria-label="Tìm khóa học"
    />
    <select v-model="filters.sort" aria-label="Sắp xếp theo" @change="loadCourses(1)">
      <option v-for="option in sortOptions" :key="option.value" :value="option.value">
        Sắp xếp: {{ option.label }}
      </option>
    </select>
    <select v-model="filters.direction" aria-label="Thứ tự sắp xếp" @change="loadCourses(1)">
      <option value="desc">Giảm dần</option>
      <option value="asc">Tăng dần</option>
    </select>
    <BaseButton type="submit">Áp dụng</BaseButton>
  </form>

  <AppState v-if="loading" type="loading" title="Đang tải khóa học" message="Đang tổng hợp dữ liệu khóa học trên toàn hệ thống." />
  <AppState v-else-if="error" type="error" title="Không thể tải khóa học" :message="error" action-label="Thử lại" @action="loadCourses(filters.page)" />
  <div v-else-if="courses.length" class="document-table-wrap">
    <table class="document-table course-table">
      <thead>
        <tr>
          <th>Mã</th>
          <th>Tên khóa học</th>
          <th>Giảng viên</th>
          <th>Sinh viên</th>
          <th>Lớp HP</th>
          <th>Tài liệu</th>
          <th>Dung lượng</th>
          <th>Học liệu</th>
          <th>Lượt sinh AI</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="course in courses" :key="course.id">
          <td><span class="course-code">{{ course.code }}</span></td>
          <td>
            <strong>{{ course.name }}</strong>
            <small>Tạo ngày {{ formatDate(course.created_at) }}</small>
          </td>
          <td>
            <strong>{{ course.lecturer?.name || '—' }}</strong>
            <small>{{ course.lecturer?.email || '' }}</small>
          </td>
          <td>{{ course.students_count }}</td>
          <td>{{ course.class_sections_count }}</td>
          <td>{{ course.documents_count }}</td>
          <td>{{ formatStorageMb(course.storage_bytes) }}</td>
          <td>
            <strong>{{ course.learning_objects_count }}</strong>
            <small>{{ course.published_objects_count }} xuất bản · {{ course.draft_objects_count }} nháp</small>
          </td>
          <td>{{ course.generation_runs_count }}</td>
        </tr>
      </tbody>
    </table>
    <footer class="pagination-bar">
      <span>{{ pagination.total }} khóa học · Trang {{ pagination.current_page }}/{{ pagination.last_page }}</span>
      <div>
        <BaseButton variant="secondary" :disabled="pagination.current_page <= 1" @click="loadCourses(pagination.current_page - 1)">Trang trước</BaseButton>
        <BaseButton variant="secondary" :disabled="pagination.current_page >= pagination.last_page" @click="loadCourses(pagination.current_page + 1)">Trang sau</BaseButton>
      </div>
    </footer>
  </div>
  <AppState v-else title="Không tìm thấy khóa học" message="Không có khóa học nào khớp với bộ lọc hiện tại." />
</template>

<style scoped>
.course-filters {
  display: grid;
  grid-template-columns: minmax(260px, 1fr) 220px 150px auto;
  gap: 10px;
  margin-bottom: 20px;
}
.course-filters input,
.course-filters select {
  min-height: 42px;
  border: 1px solid var(--color-border);
  border-radius: 4px;
  padding: 8px 12px;
  background: var(--color-surface);
}
.course-table small {
  display: block;
  color: var(--color-text-2);
}
.course-code {
  display: inline-block;
  padding: 2px 8px;
  border-radius: 4px;
  background: var(--color-surface-2);
  border: 1px solid var(--color-border);
  font-family: var(--font-mono);
  font-size: 0.8rem;
  font-weight: 600;
}
.pagination-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  padding: 14px 16px;
  border-top: 1px solid var(--color-border);
  background: var(--color-surface);
  color: var(--color-text-2);
}
.pagination-bar div {
  display: flex;
  gap: 8px;
}

@media (max-width: 960px) {
  .course-filters {
    grid-template-columns: 1fr 1fr;
  }
  .document-table-wrap {
    overflow-x: auto;
  }
  .course-table {
    min-width: 960px;
  }
}
@media (max-width: 620px) {
  .course-filters {
    grid-template-columns: 1fr;
  }
  .pagination-bar {
    flex-direction: column;
    align-items: flex-start;
  }
}
</style>
