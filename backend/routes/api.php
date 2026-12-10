<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminAuditLogController;
use App\Http\Controllers\AdminCourseController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminOperationsController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\BackgroundTaskController;
use App\Http\Controllers\ClassSectionController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentProcessingController;
use App\Http\Controllers\LearningObjectController;
use App\Http\Controllers\LearningObjectSourcePreviewController;
use App\Http\Controllers\QuizAttemptController;
use App\Http\Controllers\LecturerQuizResultController;
use App\Http\Controllers\FlashcardStudyController;
use App\Http\Controllers\LearningAnalyticsController;
use App\Http\Controllers\LearningEventController;
use App\Http\Controllers\StudentProgressController;
use App\Http\Controllers\StudentStudyQaController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\LearningRankingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ClassSessionController;
use Illuminate\Support\Facades\Route;

// Nhóm route công khai: kiểm tra sức khỏe hệ thống và xác thực tài khoản
Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'laravel-api']));
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
Route::post('/auth/password-reset/request', [AuthController::class, 'requestPasswordReset'])->middleware('throttle:auth-password-reset-request');
Route::post('/auth/password-reset', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-password-reset');
Route::get('/auth/verify-email/{user}', [AuthController::class, 'verifyEmail'])->name('verification.verify');
Route::post('/auth/verify-email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:auth-verify-resend');

// Calendar subscription feed: calendar apps poll it without a bearer token; the long random token is the key.
Route::get('/calendar/feed/{token}.ics', [ClassSessionController::class, 'feed'])->middleware('throttle:60,1');

// Profile pictures have random names and are shown in <img> tags, which cannot send the token.
Route::get('/avatars/{file}', [AvatarController::class, 'show']);

// Nhóm route yêu cầu xác thực Bearer token qua middleware auth.token
// Every product route below resolves the bearer token before a controller can trust $request->user().
Route::middleware('auth.token')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::patch('/auth/me', [AuthController::class, 'updateProfile']);
    Route::post('/auth/avatar', [AvatarController::class, 'store'])->middleware('throttle:avatar-upload');
    Route::delete('/auth/avatar', [AvatarController::class, 'destroy']);
    Route::post('/auth/cover', [AvatarController::class, 'storeCover'])->middleware('throttle:avatar-upload');
    Route::delete('/auth/cover', [AvatarController::class, 'destroyCover']);
    Route::get('/users/{user}/profile', [ProfileController::class, 'show']);
    // Teaching calendar (L1–L3): lecturers plan sessions, students see what to prepare.
    Route::get('/calendar', [ClassSessionController::class, 'index']);
    Route::get('/calendar/upcoming', [ClassSessionController::class, 'upcoming']);
    Route::get('/calendar/export.ics', [ClassSessionController::class, 'export']);
    Route::post('/calendar/feed', [ClassSessionController::class, 'createFeed']);
    Route::delete('/calendar/feed', [ClassSessionController::class, 'revokeFeed']);
    Route::get('/courses/{course}/members', [ProfileController::class, 'members']);
    Route::post('/courses/{course}/sessions', [ClassSessionController::class, 'store'])->middleware('role:lecturer');
    Route::patch('/courses/{course}/sessions/{session}', [ClassSessionController::class, 'update'])->middleware('role:lecturer');
    Route::delete('/courses/{course}/sessions/{session}', [ClassSessionController::class, 'destroy'])->middleware('role:lecturer');
    Route::post('/courses/{course}/sessions/{session}/learning-objects/{learningObject}', [ClassSessionController::class, 'attach'])->middleware('role:lecturer');
    // Activity page and class leaderboard (R2, R3).
    Route::get('/me/activity', [LearningRankingController::class, 'activity']);
    Route::get('/ranking/courses', [LearningRankingController::class, 'scopes']);
    Route::get('/courses/{course}/ranking', [LearningRankingController::class, 'show']);
    Route::put('/auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:auth-password-change');
    Route::get('/settings/documents', [DocumentController::class, 'settings']);
    Route::get('/system/announcement', [AdminSettingsController::class, 'announcement']);
    Route::get('/me/ai-quota', [AdminSettingsController::class, 'quotaStatus']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    // Nhóm route quản trị hệ thống (chỉ dành cho admin)
    Route::get('/admin/dashboard', AdminDashboardController::class)->middleware('role:admin');
    Route::get('/admin/users', [AdminUserController::class, 'index'])->middleware('role:admin');
    Route::get('/admin/users/{user}', [AdminUserController::class, 'show'])->middleware('role:admin');
    Route::patch('/admin/users/{user}', [AdminUserController::class, 'update'])->middleware('role:admin');
    Route::post('/admin/users/{user}/revoke-session', [AdminUserController::class, 'revokeSession'])->middleware('role:admin');
    Route::post('/admin/users/{user}/resend-verification', [AdminUserController::class, 'resendVerification'])->middleware('role:admin');
    Route::post('/admin/users/{user}/reject', [AdminUserController::class, 'reject'])->middleware('role:admin');
    Route::get('/admin/courses', [AdminCourseController::class, 'index'])->middleware('role:admin');
    Route::get('/admin/settings', [AdminSettingsController::class, 'show'])->middleware('role:admin');
    Route::patch('/admin/settings', [AdminSettingsController::class, 'update'])->middleware('role:admin');
    Route::post('/admin/settings/test-alert', [AdminSettingsController::class, 'testAlert'])->middleware('role:admin');
    Route::get('/admin/audit-logs', [AdminAuditLogController::class, 'index'])->middleware('role:admin');
    Route::get('/admin/audit-logs/export', [AdminAuditLogController::class, 'export'])->middleware('role:admin');
    Route::get('/admin/operations', [AdminOperationsController::class, 'index'])->middleware('role:admin');
    Route::post('/admin/operations/documents/{document}/retry', [AdminOperationsController::class, 'retryDocumentRun'])->middleware('role:admin');
    Route::post('/admin/operations/failed-jobs/{uuid}/retry', [AdminOperationsController::class, 'retryFailedJob'])->middleware('role:admin');
    Route::delete('/admin/operations/failed-jobs/{uuid}', [AdminOperationsController::class, 'deleteFailedJob'])->middleware('role:admin');
    Route::get('/courses', [CourseController::class, 'index']);
    Route::get('/courses/{course}', [CourseController::class, 'show']);
    Route::post('/courses', [CourseController::class, 'store'])->middleware('role:lecturer');
    Route::patch('/courses/{course}', [CourseController::class, 'update'])->middleware('role:lecturer');
    Route::delete('/courses/{course}', [CourseController::class, 'destroy'])->middleware('role:lecturer');
    Route::get('/courses/{course}/students', [CourseController::class, 'students'])->middleware('role:lecturer');
    Route::get('/courses/{course}/students/available', [CourseController::class, 'availableStudents'])->middleware('role:lecturer');
    Route::post('/courses/{course}/enrollments', [CourseController::class, 'enroll'])->middleware('role:lecturer');
    Route::delete('/courses/{course}/enrollments/{student}', [CourseController::class, 'unenroll'])->middleware('role:lecturer');
    Route::post('/courses/join', [CourseController::class, 'join'])->middleware('role:student');
    // Nhóm route quản lý lớp học phần thuộc khóa học (chỉ dành cho giảng viên sở hữu)
    // Epic "Lớp học phần" C1: class sections of a course, managed by the course owner only.
    Route::prefix('/courses/{course}/class-sections')->middleware('role:lecturer')->scopeBindings()->group(function () {
        Route::get('/', [ClassSectionController::class, 'index']);
        Route::post('/', [ClassSectionController::class, 'store']);
        Route::patch('/{classSection}', [ClassSectionController::class, 'update']);
        Route::delete('/{classSection}', [ClassSectionController::class, 'destroy']);
        Route::post('/{classSection}/enrollment-code/regenerate', [ClassSectionController::class, 'regenerateEnrollmentCode']);
        Route::patch('/{classSection}/enrollment-code/toggle', [ClassSectionController::class, 'toggleEnrollment']);
        Route::get('/{classSection}/students', [ClassSectionController::class, 'students']);
        Route::post('/{classSection}/students', [ClassSectionController::class, 'addStudent']);
        Route::delete('/{classSection}/students/{student}', [ClassSectionController::class, 'removeStudent'])->withoutScopedBindings();
    });
    Route::get('/student/progress', [StudentProgressController::class, 'dashboard'])->middleware('role:student');
    Route::get('/student/courses/{course}/progress', [StudentProgressController::class, 'course'])->middleware('role:student');
    Route::post('/courses/{course}/study-qa', [StudentStudyQaController::class, 'ask'])->middleware(['role:student,lecturer', 'throttle:study-qa']);
    Route::post('/courses/{course}/enrollment-code/regenerate', [CourseController::class, 'regenerateEnrollmentCode'])->middleware('role:lecturer');
    Route::patch('/courses/{course}/enrollment-code/toggle', [CourseController::class, 'toggleEnrollment'])->middleware('role:lecturer');
    Route::get('/background-tasks', [BackgroundTaskController::class, 'index'])->middleware('role:lecturer');
    // Documents remain lecturer-only in Sprint 1; student delivery is not implemented yet.
    Route::get('/courses/{course}/documents', [DocumentController::class, 'index'])->middleware('role:lecturer');
    Route::post('/courses/{course}/documents', [DocumentController::class, 'store'])->middleware('role:lecturer');
    Route::get('/courses/{course}/documents/{document}/download', [DocumentController::class, 'download'])->middleware('role:lecturer');
    Route::delete('/courses/{course}/documents/{document}', [DocumentController::class, 'destroy'])->middleware('role:lecturer');
    // Sprint 2 RAG calls are lecturer-owned course operations; FastAPI is never exposed directly to browsers.
    Route::post('/courses/{course}/documents/{document}/processing-runs', [DocumentProcessingController::class, 'start'])->middleware('role:lecturer');
    Route::post('/courses/{course}/documents/{document}/processing-runs/retry', [DocumentProcessingController::class, 'retry'])->middleware('role:lecturer');
    Route::get('/courses/{course}/documents/{document}/processing', [DocumentProcessingController::class, 'show'])->middleware('role:lecturer');
    Route::post('/courses/{course}/retrieval-tests', [DocumentProcessingController::class, 'search'])->middleware('role:lecturer');
    Route::post('/courses/{course}/evidence-prototypes', [DocumentProcessingController::class, 'generateEvidence'])->middleware('role:lecturer');
    // Sprint 3 learning objects remain course-scoped. Controllers enforce ownership/enrollment and hide draft answers from Students.
    Route::get('/courses/{course}/learning-objects', [LearningObjectController::class, 'index'])->middleware('role:lecturer,student');
    Route::get('/courses/{course}/learning-objects/{learningObject}', [LearningObjectController::class, 'show'])->middleware('role:lecturer,student');
    Route::post('/courses/{course}/learning-objects/source-preview', [LearningObjectSourcePreviewController::class, 'store'])->middleware(['role:lecturer', 'throttle:ai-source-preview']);
    Route::post('/courses/{course}/learning-objects/quizzes', [LearningObjectController::class, 'storeQuiz'])->middleware(['role:lecturer', 'throttle:ai-generation']);
    Route::post('/courses/{course}/learning-objects/flashcards', [LearningObjectController::class, 'storeFlashcards'])->middleware(['role:lecturer', 'throttle:ai-generation']);
    Route::post('/courses/{course}/learning-objects/mindmaps', [LearningObjectController::class, 'storeMindmap'])->middleware(['role:lecturer', 'throttle:ai-generation']);
    Route::post('/courses/{course}/learning-objects/slides', [LearningObjectController::class, 'storeSlides'])->middleware(['role:lecturer', 'throttle:ai-generation']);
    Route::post('/courses/{course}/learning-objects/{learningObject}/generation-runs/retry', [LearningObjectController::class, 'retryGeneration'])->middleware(['role:lecturer', 'throttle:ai-generation']);
    Route::post('/courses/{course}/learning-objects/{learningObject}/regenerate', [LearningObjectController::class, 'regenerate'])->middleware(['role:lecturer', 'throttle:ai-generation']);
    Route::get('/courses/{course}/learning-objects/{learningObject}/versions', [LearningObjectController::class, 'versions'])->middleware('role:lecturer');
    Route::post('/courses/{course}/learning-objects/{learningObject}/versions/{version}/restore', [LearningObjectController::class, 'restoreVersion'])->middleware('role:lecturer');
    Route::patch('/courses/{course}/learning-objects/{learningObject}', [LearningObjectController::class, 'update'])->middleware('role:lecturer');
    Route::post('/courses/{course}/learning-objects/{learningObject}/publish', [LearningObjectController::class, 'publish'])->middleware('role:lecturer');
    Route::post('/courses/{course}/learning-objects/{learningObject}/archive', [LearningObjectController::class, 'archive'])->middleware('role:lecturer');
    Route::post('/courses/{course}/learning-objects/{learningObject}/unarchive', [LearningObjectController::class, 'unarchive'])->middleware('role:lecturer');
    Route::post('/courses/{course}/learning-objects/{learningObject}/copy', [LearningObjectController::class, 'copy'])->middleware('role:lecturer');
    Route::post('/courses/{course}/learning-objects/bulk-archive', [LearningObjectController::class, 'bulkArchive'])->middleware('role:lecturer');
    Route::delete('/courses/{course}/learning-objects/{learningObject}', [LearningObjectController::class, 'destroy'])->middleware('role:lecturer');
    Route::post('/courses/{course}/learning-objects/{learningObject}/quiz-attempts', [QuizAttemptController::class, 'start'])->middleware('role:student');
    Route::patch('/courses/{course}/learning-objects/{learningObject}/quiz-attempts/{attempt}', [QuizAttemptController::class, 'saveDraft'])->middleware('role:student');
    Route::post('/courses/{course}/learning-objects/{learningObject}/quiz-attempts/{attempt}/submit', [QuizAttemptController::class, 'submit'])->middleware('role:student');
    Route::get('/courses/{course}/learning-objects/{learningObject}/quiz-attempts', [QuizAttemptController::class, 'history'])->middleware('role:student');
    Route::get('/courses/{course}/learning-objects/{learningObject}/quiz-results', [LecturerQuizResultController::class, 'index'])->middleware('role:lecturer');
    Route::get('/courses/{course}/learning-objects/{learningObject}/quiz-results/attempts/{attempt}', [LecturerQuizResultController::class, 'show'])->middleware('role:lecturer');
    Route::get('/courses/{course}/learning-objects/{learningObject}/flashcard-study', [FlashcardStudyController::class, 'dashboard'])->middleware('role:student');
    Route::post('/courses/{course}/learning-objects/{learningObject}/flashcard-study/sessions', [FlashcardStudyController::class, 'startSession'])->middleware('role:student');
    Route::post('/courses/{course}/learning-objects/{learningObject}/flashcard-study/reviews', [FlashcardStudyController::class, 'review'])->middleware('role:student');
    Route::patch('/courses/{course}/learning-objects/{learningObject}/flashcard-study/cards/{cardUuid}/star', [FlashcardStudyController::class, 'toggleStar'])->middleware('role:student');
    Route::post('/courses/{course}/learning-objects/{learningObject}/flashcard-tests', [FlashcardStudyController::class, 'startTest'])->middleware('role:student');
    Route::patch('/courses/{course}/learning-objects/{learningObject}/flashcard-tests/{attempt}', [FlashcardStudyController::class, 'saveTestDraft'])->middleware('role:student');
    Route::post('/courses/{course}/learning-objects/{learningObject}/flashcard-tests/{attempt}/submit', [FlashcardStudyController::class, 'submitTest'])->middleware('role:student');
    Route::get('/courses/{course}/learning-objects/{learningObject}/flashcard-tests', [FlashcardStudyController::class, 'testHistory'])->middleware('role:student');
    Route::post('/courses/{course}/learning-objects/{learningObject}/events', [LearningEventController::class, 'store'])->middleware('role:student');
    // Nhóm route thống kê và phân tích học tập của khóa học (chỉ dành cho giảng viên)
    Route::prefix('/courses/{course}/learning-analytics')->middleware('role:lecturer')->group(function () {
        Route::get('/', [LearningAnalyticsController::class, 'show']);
        Route::get('/students', [LearningAnalyticsController::class, 'students']);
        Route::get('/students/{student}', [LearningAnalyticsController::class, 'student']);
        Route::get('/learning-objects/{learningObject}', [LearningAnalyticsController::class, 'learningObject']);
        Route::get('/activity', [LearningAnalyticsController::class, 'activity']);
        Route::get('/class-sections', [LearningAnalyticsController::class, 'classSections']);
    });
});
