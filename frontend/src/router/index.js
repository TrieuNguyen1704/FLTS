import { createRouter, createWebHistory } from 'vue-router'
import { authStore } from '../stores/auth'
import LoginView from '../views/LoginView.vue'
import RegisterView from '../views/RegisterView.vue'
import PasswordRecoveryView from '../views/PasswordRecoveryView.vue'
import AdminDashboardView from '../views/AdminDashboardView.vue'
import AdminOperationsView from '../views/AdminOperationsView.vue'
import AdminUsersView from '../views/AdminUsersView.vue'
import AdminAuditLogView from '../views/AdminAuditLogView.vue'
import AdminCoursesView from '../views/AdminCoursesView.vue'
import AdminSettingsView from '../views/AdminSettingsView.vue'
import LecturerDashboardView from '../views/LecturerDashboardView.vue'
import CourseManagementView from '../views/CourseManagementView.vue'
import CourseDetailView from '../views/CourseDetailView.vue'
import StudentDashboardView from '../views/StudentDashboardView.vue'
import AccessUnavailableView from '../views/AccessUnavailableView.vue'
import NotFoundView from '../views/NotFoundView.vue'
import LearningObjectsView from '../views/LearningObjectsView.vue'
import QuizEditorView from '../views/QuizEditorView.vue'
import StudentCourseView from '../views/StudentCourseView.vue'
import QuizAttemptView from '../views/QuizAttemptView.vue'
import FlashcardEditorView from '../views/FlashcardEditorView.vue'
import StudentFlashcardView from '../views/StudentFlashcardView.vue'
import MindmapEditorView from '../views/MindmapEditorView.vue'
import SlideEditorView from '../views/SlideEditorView.vue'
import StudentMindmapView from '../views/StudentMindmapView.vue'
import StudentSlideView from '../views/StudentSlideView.vue'
import QuizResultsView from '../views/QuizResultsView.vue'
import CourseAnalyticsView from '../views/CourseAnalyticsView.vue'
import StudentProgressView from '../views/StudentProgressView.vue'
import AccountView from '../views/AccountView.vue'
import RankingView from '../views/RankingView.vue'
import ProfileView from '../views/ProfileView.vue'
import CalendarView from '../views/CalendarView.vue'

const routes = [
  { path: '/', redirect: () => authStore.role.value === 'student' ? '/student/dashboard' : authStore.role.value === 'admin' ? '/admin/dashboard' : '/lecturer/dashboard' },
  { path: '/login', name: 'login', component: LoginView, meta: { guestOnly: true } },
  { path: '/register', name: 'register', component: RegisterView, meta: { guestOnly: true } },
  { path: '/password-recovery', name: 'password-recovery', component: PasswordRecoveryView, meta: { guestOnly: true } },
  { path: '/reset-password', name: 'reset-password', component: PasswordRecoveryView, meta: { guestOnly: true } },
  { path: '/lecturer/dashboard', name: 'lecturer-dashboard', component: LecturerDashboardView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses', name: 'course-management', component: CourseManagementView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses/:id', name: 'course-detail', component: CourseDetailView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses/:courseId/analytics', name: 'course-analytics', component: CourseAnalyticsView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses/:courseId/learning-objects', name: 'learning-objects', component: LearningObjectsView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses/:courseId/learning-objects/:objectId', name: 'quiz-editor', component: QuizEditorView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses/:courseId/quizzes/:objectId/results', name: 'quiz-results', component: QuizResultsView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses/:courseId/flashcards/:objectId', name: 'flashcard-editor', component: FlashcardEditorView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses/:courseId/mindmaps/:objectId', name: 'mindmap-editor', component: MindmapEditorView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/lecturer/courses/:courseId/slides/:objectId', name: 'slide-editor', component: SlideEditorView, meta: { requiresAuth: true, roles: ['lecturer'] } },
  { path: '/student/dashboard', name: 'student-dashboard', component: StudentDashboardView, meta: { requiresAuth: true, roles: ['student'] } },
  { path: '/student/progress', name: 'student-progress', component: StudentProgressView, meta: { requiresAuth: true, roles: ['student'] } },
  { path: '/student/courses/:courseId', name: 'student-course', component: StudentCourseView, meta: { requiresAuth: true, roles: ['student'] } },
  { path: '/student/courses/:courseId/quizzes/:objectId', name: 'quiz-attempt', component: QuizAttemptView, meta: { requiresAuth: true, roles: ['student'] } },
  { path: '/student/courses/:courseId/flashcards/:objectId', name: 'student-flashcards', component: StudentFlashcardView, meta: { requiresAuth: true, roles: ['student'] } },
  { path: '/student/courses/:courseId/mindmaps/:objectId', name: 'student-mindmap', component: StudentMindmapView, meta: { requiresAuth: true, roles: ['student'] } },
  { path: '/student/courses/:courseId/slides/:objectId', name: 'student-slides', component: StudentSlideView, meta: { requiresAuth: true, roles: ['student'] } },
  { path: '/admin/dashboard', name: 'admin-dashboard', component: AdminDashboardView, meta: { requiresAuth: true, roles: ['admin'] } },
  { path: '/admin/users', name: 'admin-users', component: AdminUsersView, meta: { requiresAuth: true, roles: ['admin'] } },
  { path: '/admin/operations', name: 'admin-operations', component: AdminOperationsView, meta: { requiresAuth: true, roles: ['admin'] } },
  { path: '/admin/courses', name: 'admin-courses', component: AdminCoursesView, meta: { requiresAuth: true, roles: ['admin'] } },
  { path: '/admin/settings', name: 'admin-settings', component: AdminSettingsView, meta: { requiresAuth: true, roles: ['admin'] } },
  { path: '/admin/audit-logs', name: 'admin-audit-logs', component: AdminAuditLogView, meta: { requiresAuth: true, roles: ['admin'] } },
  { path: '/account', name: 'account', component: AccountView, meta: { requiresAuth: true } },
  { path: '/ranking', name: 'ranking', component: RankingView, meta: { requiresAuth: true, roles: ['student', 'lecturer'] } },
  { path: '/profile/:id', name: 'profile', component: ProfileView, meta: { requiresAuth: true } },
  { path: '/calendar', name: 'calendar', component: CalendarView, meta: { requiresAuth: true, roles: ['student', 'lecturer'] } },
  { path: '/access-unavailable', name: 'access-unavailable', component: AccessUnavailableView, meta: { requiresAuth: true } },
  { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFoundView },
]

const router = createRouter({ history: createWebHistory(), routes, scrollBehavior: () => ({ top: 0 }) })

/** Trả về route trang chủ mặc định tương ứng với vai trò người dùng. */
function homeForRole(role) {
  if (role === 'student') return { name: 'student-dashboard' }
  if (role === 'lecturer') return { name: 'lecturer-dashboard' }
  if (role === 'admin') return { name: 'admin-dashboard' }
  return { name: 'access-unavailable' }
}

router.beforeEach(async (to) => {
  // Restore a saved session before deciding a protected route; backend middleware remains the security authority.
  const authenticated = await authStore.initialize()

  if (to.meta.guestOnly && authenticated) return homeForRole(authStore.role.value)
  if (!to.meta.requiresAuth) return true
  if (!authenticated) return { name: 'login', query: { redirect: to.fullPath } }
  if (to.meta.roles && !to.meta.roles.includes(authStore.role.value)) return homeForRole(authStore.role.value)
  return true
})

export default router
