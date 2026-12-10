import { apiRequest } from './api'
import { createRequestId } from '../utils/uuid'

export const learningObjectService = {
  /** Lấy danh sách học liệu của khóa học. */
  list: (courseId) => apiRequest(`/courses/${courseId}/learning-objects`),
  /** Lấy thông tin chi tiết một học liệu. */
  get: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}`),
  /** Tạo bộ câu hỏi trắc nghiệm mới từ tài liệu bằng AI. */
  generateQuiz: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/quizzes`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Tạo bộ thẻ ghi nhớ (flashcards) mới bằng AI. */
  generateFlashcards: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/flashcards`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Tạo sơ đồ tư duy mới bằng AI. */
  generateMindmap: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/mindmaps`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Tạo bài giảng trình chiếu (slides) mới bằng AI. */
  generateSlides: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/slides`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Xem trước các đoạn nguồn tài liệu sẽ dùng để tạo học liệu. */
  previewSources: (courseId, payload) => apiRequest(`/courses/${courseId}/learning-objects/source-preview`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Thử lại tiến trình tạo học liệu bị lỗi. */
  retryGeneration: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/generation-runs/retry`, { method: 'POST' }),
  /** Tạo lại nội dung học liệu theo cấu hình mới. */
  regenerate: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/regenerate`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Lấy danh sách các phiên bản lịch sử của học liệu. */
  versions: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/versions`),
  /** Khôi phục học liệu về một phiên bản trước đó. */
  restoreVersion: (courseId, objectId, versionId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/versions/${versionId}/restore`, { method: 'POST' }),
  /** Cập nhật nội dung hoặc siêu dữ liệu của học liệu. */
  update: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}`, { method: 'PATCH', body: JSON.stringify(payload) }),
  /** Xuất bản học liệu để sinh viên có thể truy cập. */
  publish: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/publish`, { method: 'POST' }),
  /** Lưu trữ học liệu để ẩn khỏi danh sách đang dùng. */
  archive: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/archive`, { method: 'POST' }),
  /** Bỏ lưu trữ học liệu. */
  unarchive: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/unarchive`, { method: 'POST' }),
  /** Lưu trữ nhiều học liệu cùng lúc. */
  bulkArchive: (courseId, ids) => apiRequest(`/courses/${courseId}/learning-objects/bulk-archive`, { method: 'POST', body: JSON.stringify({ ids }) }),
  /** Sao chép học liệu sang lớp học phần khác của cùng khóa học (bản nháp). */
  copy: (courseId, objectId, classSectionId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/copy`, { method: 'POST', body: JSON.stringify({ class_section_id: classSectionId }) }),
  /** Xóa vĩnh viễn một học liệu. */
  delete: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}`, { method: 'DELETE' }),
  /** Bắt đầu một lượt làm bài trắc nghiệm mới. */
  startAttempt: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-attempts`, { method: 'POST' }),
  /** Lưu nháp câu trả lời của lượt làm bài trắc nghiệm. */
  saveAttemptDraft: (courseId, objectId, attemptId, answers) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-attempts/${attemptId}`, {
    method: 'PATCH', body: JSON.stringify({ answers }),
  }),
  /** Nộp bài làm trắc nghiệm để chấm điểm. */
  submitAttempt: (courseId, objectId, attemptId, answers) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-attempts/${attemptId}/submit`, {
    method: 'POST',
    body: JSON.stringify({ answers }),
  }),
  /** Lấy lịch sử các lượt làm bài trắc nghiệm của sinh viên. */
  attemptHistory: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-attempts`),
  /** Lấy tổng hợp kết quả làm bài trắc nghiệm của cả lớp. */
  quizResults: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-results`),
  /** Lấy chi tiết kết quả của một lượt làm bài trắc nghiệm. */
  quizAttemptResult: (courseId, objectId, attemptId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/quiz-results/attempts/${attemptId}`),
  /** Lấy bảng tổng quan ôn tập thẻ ghi nhớ. */
  flashcardDashboard: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-study`),
  /** Bắt đầu một phiên học thẻ ghi nhớ. */
  startFlashcardSession: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-study/sessions`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Ghi nhận đánh giá mức độ ghi nhớ cho một thẻ. */
  reviewFlashcard: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-study/reviews`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Đánh dấu hoặc bỏ đánh dấu sao cho một thẻ ghi nhớ. */
  toggleFlashcardStar: (courseId, objectId, cardUuid) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-study/cards/${encodeURIComponent(cardUuid)}/star`, { method: 'PATCH' }),
  /** Bắt đầu bài kiểm tra kiến thức từ bộ thẻ ghi nhớ. */
  startFlashcardTest: (courseId, objectId, payload) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-tests`, { method: 'POST', body: JSON.stringify(payload) }),
  /** Lưu nháp câu trả lời bài kiểm tra thẻ ghi nhớ. */
  saveFlashcardTestDraft: (courseId, objectId, attemptId, answers) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-tests/${attemptId}`, { method: 'PATCH', body: JSON.stringify({ answers }) }),
  /** Nộp bài kiểm tra thẻ ghi nhớ để chấm điểm. */
  submitFlashcardTest: (courseId, objectId, attemptId, answers) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-tests/${attemptId}/submit`, { method: 'POST', body: JSON.stringify({ answers }) }),
  /** Lấy lịch sử các lượt làm bài kiểm tra thẻ ghi nhớ. */
  flashcardTestHistory: (courseId, objectId) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/flashcard-tests`),
  /** Gửi sự kiện theo dõi tương tác học liệu kèm `request_id` chống trùng lặp. */
  trackEvent: (courseId, objectId, eventType, metadata = {}) => apiRequest(`/courses/${courseId}/learning-objects/${objectId}/events`, {
    method: 'POST', body: JSON.stringify({ event_type: eventType, metadata, request_id: createRequestId() }),
  }),
}
