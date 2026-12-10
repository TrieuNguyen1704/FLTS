import { ref } from 'vue'
import { adminService } from '../services/adminService'

// Sidebar badge: lecturers waiting for approval. Refreshed on navigation and after admin actions.
export const pendingUsers = ref(0)

/** Làm mới số lượng tài khoản giảng viên đang chờ duyệt cho huy hiệu thanh bên. */
export async function refreshAdminAlerts() {
  try {
    const data = await adminService.listUsers({ status: 'pending', per_page: 5 })
    pendingUsers.value = Number(data?.pagination?.total || 0)
  } catch {
    // Non-critical badge; keep the last value.
  }
}
