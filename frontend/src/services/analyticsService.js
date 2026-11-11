import { apiRequest } from './api'

function withQuery(path, query = {}) {
  const params = new URLSearchParams(Object.entries(query).filter(([, value]) => value !== '' && value != null))
  return apiRequest(`${path}${params.size ? `?${params}` : ''}`)
}

export const analyticsService = {
  course: (courseId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics`, query),
  students: (courseId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/students`, query),
  student: (courseId, studentId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/students/${studentId}`, query),
  learningObject: (courseId, objectId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/learning-objects/${objectId}`, query),
  activity: (courseId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/activity`, query),
  classSections: (courseId, query = {}) => withQuery(`/courses/${courseId}/learning-analytics/class-sections`, query),
}
