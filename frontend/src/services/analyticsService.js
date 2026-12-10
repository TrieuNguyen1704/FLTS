import { apiRequest } from './api'

/** Gọi API kèm các tham số truy vấn không rỗng. */
function withQuery(path, query = {}) {
  const params = new URLSearchParams(Object.entries(query).filter(([, value]) => value !== '' && value != null))
  return apiRequest(`${path}${params.size ? `?${params}` : ''}`)
}

export const analyticsService = {
  /** Lấy thống kê học tập tổng quan của khóa học. */
  course: (courseId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics`, query),
  /** Lấy danh sách thống kê học tập theo từng sinh viên trong khóa học. */
  students: (courseId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/students`, query),
  /** Lấy thống kê học tập chi tiết của một sinh viên. */
  student: (courseId, studentId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/students/${studentId}`, query),
  /** Lấy thống kê tương tác của một học liệu cụ thể. */
  learningObject: (courseId, objectId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/learning-objects/${objectId}`, query),
  /** Lấy dữ liệu chuỗi thời gian hoạt động học tập của khóa học. */
  activity: (courseId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/activity`, query),
  /** Lấy thống kê học tập phân theo từng lớp học phần. */
  classSections: (courseId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/class-sections`, query),
}
