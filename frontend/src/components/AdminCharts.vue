<script setup>
import { computed } from 'vue'
import { Bar, Doughnut, Line } from 'vue-chartjs'
import {
  ArcElement,
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Filler,
  Legend,
  LinearScale,
  LineElement,
  PointElement,
  Title,
  Tooltip,
} from 'chart.js'

ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  BarElement,
  ArcElement,
  Filler,
  Title,
  Tooltip,
  Legend,
)

const props = defineProps({
  dashboard: { type: Object, required: true },
})

function formatShortDate(isoDate) {
  if (!isoDate) return ''
  const [, month, day] = isoDate.split('-')
  return `${day}/${month}`
}

const activityData = computed(() => {
  const trend = props.dashboard.charts?.activity_trend || []
  return {
    labels: trend.map((item) => formatShortDate(item.date)),
    datasets: [
      {
        label: 'Lượt học',
        data: trend.map((item) => item.learning_events),
        borderColor: '#2563eb',
        backgroundColor: 'rgba(37, 99, 235, 0.12)',
        fill: true,
        tension: 0.3,
      },
      {
        label: 'Lượt sinh AI',
        data: trend.map((item) => item.generation_runs),
        borderColor: '#059669',
        backgroundColor: 'rgba(5, 150, 105, 0.10)',
        fill: true,
        tension: 0.3,
      },
      {
        label: 'Người dùng mới',
        data: trend.map((item) => item.new_users),
        borderColor: '#d97706',
        backgroundColor: 'rgba(217, 119, 6, 0.10)',
        fill: false,
        tension: 0.3,
      },
    ],
  }
})

const objectMatrixData = computed(() => {
  const matrix = props.dashboard.content?.learning_objects_by_type_and_status || {}
  const types = [
    ['quiz', 'Quiz'],
    ['flashcard', 'Flashcard'],
    ['mindmap', 'Mindmap'],
    ['slide', 'Slide'],
  ]
  return {
    labels: types.map(([, label]) => label),
    datasets: [
      {
        label: 'Đã xuất bản',
        data: types.map(([key]) => matrix[key]?.published || 0),
        backgroundColor: '#10b981',
      },
      {
        label: 'Bản nháp',
        data: types.map(([key]) => matrix[key]?.draft || 0),
        backgroundColor: '#f59e0b',
      },
      {
        label: 'Lưu trữ',
        data: types.map(([key]) => matrix[key]?.archived || 0),
        backgroundColor: '#94a3b8',
      },
    ],
  }
})

const roleData = computed(() => {
  const roles = props.dashboard.users_by_role || {}
  return {
    labels: ['Sinh viên', 'Giảng viên', 'Quản trị viên'],
    datasets: [
      {
        data: [roles.student || 0, roles.lecturer || 0, roles.admin || 0],
        backgroundColor: ['#3b82f6', '#8b5cf6', '#0f766e'],
        borderWidth: 0,
      },
    ],
  }
})

const pipelineData = computed(() => {
  const trend = props.dashboard.charts?.pipeline_trend || []
  return {
    labels: trend.map((item) => formatShortDate(item.date)),
    datasets: [
      {
        label: 'Thành công',
        data: trend.map((item) => (item.doc_succeeded || 0) + (item.gen_succeeded || 0)),
        backgroundColor: '#16a34a',
      },
      {
        label: 'Thất bại',
        data: trend.map((item) => (item.doc_failed || 0) + (item.gen_failed || 0)),
        backgroundColor: '#dc2626',
      },
    ],
  }
})

const baseOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
  },
}

const lineOptions = {
  ...baseOptions,
  scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
}

const stackedBarOptions = {
  ...baseOptions,
  scales: {
    x: { stacked: true },
    y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
  },
}

const doughnutOptions = {
  ...baseOptions,
  cutout: '62%',
}

const avgDocText = computed(() => {
  const val = props.dashboard.charts?.avg_doc_seconds
  return val !== null && val !== undefined ? `${val}s` : '—'
})

const avgGenText = computed(() => {
  const val = props.dashboard.charts?.avg_gen_seconds
  return val !== null && val !== undefined ? `${val}s` : '—'
})
</script>

<template>
  <section class="admin-charts-grid" aria-label="Biểu đồ phân tích hệ thống">
    <article class="admin-panel">
      <header class="admin-panel__header">
        <div>
          <h2>Nhịp hoạt động hệ thống</h2>
          <p>Lượt học, lượt sinh học liệu AI và người dùng mới theo ngày.</p>
        </div>
      </header>
      <div class="chart-box">
        <Line :data="activityData" :options="lineOptions" />
      </div>
    </article>

    <article class="admin-panel">
      <header class="admin-panel__header">
        <div>
          <h2>Phân bổ học liệu</h2>
          <p>Theo 4 loại học liệu và trạng thái xuất bản.</p>
        </div>
      </header>
      <div class="chart-box">
        <Bar :data="objectMatrixData" :options="stackedBarOptions" />
      </div>
    </article>

    <article class="admin-panel">
      <header class="admin-panel__header">
        <div>
          <h2>Cơ cấu người dùng</h2>
          <p>Tỷ lệ Sinh viên, Giảng viên và Quản trị viên.</p>
        </div>
      </header>
      <div class="chart-box chart-box--compact">
        <Doughnut :data="roleData" :options="doughnutOptions" />
      </div>
    </article>

    <article class="admin-panel">
      <header class="admin-panel__header">
        <div>
          <h2>Độ ổn định AI Pipeline</h2>
          <p>TB xử lý tài liệu: <strong>{{ avgDocText }}</strong> · TB sinh học liệu: <strong>{{ avgGenText }}</strong></p>
        </div>
      </header>
      <div class="chart-box chart-box--compact">
        <Bar :data="pipelineData" :options="stackedBarOptions" />
      </div>
    </article>
  </section>
</template>

<style scoped>
.admin-charts-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 20px;
  margin-bottom: 24px;
}

.admin-panel {
  border: 1px solid var(--color-border);
  background: var(--color-surface);
  padding: 18px 20px;
}

.admin-panel__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 14px;
}

.admin-panel__header h2 {
  margin: 0;
  font-size: 1rem;
}

.admin-panel__header p {
  margin: 4px 0 0;
  color: var(--color-text-2);
  font-size: .84rem;
}

.chart-box {
  position: relative;
  height: 250px;
}

.chart-box--compact {
  height: 230px;
}

@media (max-width: 960px) {
  .admin-charts-grid {
    grid-template-columns: 1fr;
  }
}
</style>
