import { apiRequest } from './api'

export const learningObjectService = {
  list: (courseId) => apiRequest(`/courses/${courseId}/learning-objects`),
  get: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}`),
  generateQuiz: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/quizzes`, { method: 'POST', body: JSON.stringify(payload) }),
  generateFlashcards: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/flashcards`, { method: 'POST', body: JSON.stringify(payload) }),
  generateMindmap: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/mindmaps`, { method: 'POST', body: JSON.stringify(payload) }),
  generateSlides: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/slides`, { method: 'POST', body: JSON.stringify(payload) }),
  retryGeneration: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/generation-runs/retry`, { method: 'POST' }),
  update: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  publish: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/publish`, { method: 'POST' }),
  archive: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/archive`, { method: 'POST' }),
  delete: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}`, { method: 'DELETE' }),
  startAttempt: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-attempts`, { method: 'POST' }),
  saveAttemptDraft: (courseId, objectId, attemptId, answers) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-attempts/${attemptId}`, {
    method: 'PATCH', body: JSON.stringify({ answers }),
  }),
  submitAttempt: (courseId, objectId, attemptId, answers) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-attempts/${attemptId}/submit`, {
    method: 'POST',
    body: JSON.stringify({ answers }),
  }),
  attemptHistory: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-attempts`),
  quizResults: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-results`),
  quizAttemptResult: (courseId, objectId, attemptId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-results/attempts/${attemptId}`),
  flashcardDashboard: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-study`),
  startFlashcardSession: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-study/sessions`, { method: 'POST', body: JSON.stringify(payload) }),
  reviewFlashcard: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-study/reviews`, { method: 'POST', body: JSON.stringify(payload) }),
  toggleFlashcardStar: (courseId, objectId, cardUuid) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-study/cards/${encodeURIComponent(cardUuid)}/star`, { method: 'PATCH' }),
  startFlashcardTest: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-tests`, { method: 'POST', body: JSON.stringify(payload) }),
  saveFlashcardTestDraft: (courseId, objectId, attemptId, answers) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-tests/${attemptId}`, { method: 'PATCH', body: JSON.stringify({ answers }) }),
  submitFlashcardTest: (courseId, objectId, attemptId, answers) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-tests/${attemptId}/submit`, { method: 'POST', body: JSON.stringify({ answers }) }),
  flashcardTestHistory: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-tests`),
}
