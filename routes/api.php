<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExamPrepController;
use App\Http\Controllers\Api\FlashcardController;
use App\Http\Controllers\Api\InsightsController;
use App\Http\Controllers\Api\LearningIntelligenceController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PlannerController;
use App\Http\Controllers\Api\RecoveryController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\ReviewerController;
use App\Http\Controllers\Api\ScenarioController;
use App\Http\Controllers\Api\StudySessionController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\SubjectTopicController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TaskSubtaskController;
use App\Http\Controllers\Api\TwoFactorController;
use Illuminate\Support\Facades\Route;

// Public authentication routes (each backed by an isolated named RateLimiter)
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
Route::post('/two-factor/challenge', [TwoFactorController::class, 'challenge'])->middleware('throttle:auth-2fa-challenge');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-forgot-password');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-reset-password');
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware('throttle:auth-email-verify')
    ->name('api.verification.verify');
Route::post('/demo/start', [AuthController::class, 'startDemo'])->middleware('throttle:demo-start');

// Authenticated student API routes
Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/sync/state', [SyncController::class, 'state'])->middleware('throttle:sync-state');
    Route::get('/account/sessions', [AuthController::class, 'sessions'])->middleware('throttle:account-sessions');
    Route::delete('/account/sessions/{session}', [AuthController::class, 'revokeSession'])->whereNumber('session')->middleware('throttle:account-sessions');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->middleware('throttle:profile-security');
    Route::put('/profile/avatar', [AuthController::class, 'updateAvatar'])->middleware('throttle:profile-avatar');
    Route::delete('/profile/avatar', [AuthController::class, 'removeAvatar'])->middleware('throttle:profile-avatar');
    Route::patch('/profile/engagement', [AuthController::class, 'updateEngagement']);
    Route::put('/password', [AuthController::class, 'updatePassword'])->middleware('throttle:profile-security');
    Route::post('/two-factor/setup', [TwoFactorController::class, 'setup'])->middleware('throttle:two-factor-setup');
    Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:two-factor-confirm');
    Route::post('/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->middleware('throttle:two-factor-recovery');
    Route::delete('/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:two-factor-disable');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:email-verify-resend');
    Route::get('/account/export', [AuthController::class, 'exportData'])->middleware('throttle:account-export');
    Route::delete('/account', [AuthController::class, 'destroyAccount'])->middleware('throttle:account-delete');

    // Command center & smart analysis
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/study-load', [DashboardController::class, 'studyLoad']);
    Route::get('/study-plan', [DashboardController::class, 'studyPlan']);
    Route::get('/academic-risk', [DashboardController::class, 'academicRisk']);
    Route::get('/analytics', [DashboardController::class, 'analytics']);
    Route::get('/timeline', [DashboardController::class, 'timeline']);
    Route::get('/achievements', [DashboardController::class, 'achievements']);
    Route::post('/achievements/check', [DashboardController::class, 'achievements'])->middleware('throttle:achievements-check');

    // Availability & study preferences
    Route::get('/availability', [AvailabilityController::class, 'index']);
    Route::post('/availability', [AvailabilityController::class, 'store']);
    Route::delete('/availability/{availability}', [AvailabilityController::class, 'destroy']);
    Route::post('/availability/exceptions', [AvailabilityController::class, 'storeException']);
    Route::delete('/availability/exceptions/{exception}', [AvailabilityController::class, 'destroyException']);
    Route::put('/study-preferences', [AvailabilityController::class, 'updatePreferences']);

    // Intelligent planner, forecasting, rescheduling, and study blocks
    Route::get('/planner/forecast', [PlannerController::class, 'forecast']);
    Route::post('/planner/preview', [PlannerController::class, 'preview'])->middleware('throttle:planner-preview');
    Route::post('/planner/accept', [PlannerController::class, 'accept'])->middleware('throttle:planner-write');
    Route::post('/planner/reschedule/preview', [PlannerController::class, 'reschedulePreview'])->middleware('throttle:planner-preview');
    Route::post('/planner/reschedule/accept', [PlannerController::class, 'rescheduleAccept'])->middleware('throttle:planner-write');
    Route::get('/study-blocks', [PlannerController::class, 'blocks']);
    Route::post('/study-blocks', [PlannerController::class, 'storeBlock']);
    Route::patch('/study-blocks/{block}', [PlannerController::class, 'updateBlock']);
    Route::post('/study-blocks/{block}/lock', [PlannerController::class, 'toggleLock']);
    Route::post('/study-blocks/{block}/status', [PlannerController::class, 'updateStatus']);
    Route::delete('/study-blocks/{block}', [PlannerController::class, 'destroyBlock']);

    // Smart Recovery & Adaptive Rescheduling (Phase 12)
    Route::get('/recovery/assessment', [RecoveryController::class, 'assessment']);
    Route::post('/recovery/blocks/{block}/resolve', [RecoveryController::class, 'resolveBlock']);
    Route::post('/recovery/preview', [RecoveryController::class, 'preview'])->middleware('throttle:planner-preview');
    Route::post('/recovery/accept', [RecoveryController::class, 'accept'])->middleware('throttle:planner-write');
    Route::post('/recovery/reject', [RecoveryController::class, 'reject'])->middleware('throttle:planner-write');
    Route::get('/recovery/history', [RecoveryController::class, 'history']);

    // Subjects (including safe archive/restore)
    Route::post('/subjects/{subject}/archive', [SubjectController::class, 'archive']);
    Route::post('/subjects/{subject}/restore', [SubjectController::class, 'restore']);
    Route::apiResource('subjects', SubjectController::class);

    // Subject topics & subtopics hierarchy (Phase 11B)
    Route::get('/topics', [SubjectTopicController::class, 'indexAll']);
    Route::get('/subjects/{subject}/topics', [SubjectTopicController::class, 'indexForSubject']);
    Route::post('/subjects/{subject}/topics', [SubjectTopicController::class, 'store']);
    Route::get('/topics/{topic}', [SubjectTopicController::class, 'show']);
    Route::put('/topics/{topic}', [SubjectTopicController::class, 'update']);
    Route::post('/topics/{topic}/archive', [SubjectTopicController::class, 'archive']);
    Route::post('/topics/{topic}/restore', [SubjectTopicController::class, 'restore']);
    Route::delete('/topics/{topic}', [SubjectTopicController::class, 'destroy']);
    Route::put('/topics/{topic}/links', [SubjectTopicController::class, 'syncLinks']);
    Route::get('/topics/{topic}/mastery', [SubjectTopicController::class, 'mastery']);

    // Tasks & subtasks
    Route::post('/tasks/{task}/toggle-complete', [TaskController::class, 'toggleComplete']);
    Route::patch('/tasks/{task}/progress', [TaskController::class, 'updateProgress']);
    Route::apiResource('tasks', TaskController::class);
    Route::post('/tasks/{task}/subtasks', [TaskSubtaskController::class, 'store']);
    Route::patch('/tasks/{task}/subtasks/{subtask}', [TaskSubtaskController::class, 'update']);
    Route::delete('/tasks/{task}/subtasks/{subtask}', [TaskSubtaskController::class, 'destroy']);

    // Reviewers
    Route::post('/reviewers/{reviewer}/mark-reviewed', [ReviewerController::class, 'markReviewed']);
    Route::get('/reviewers/{reviewer}/attachment', [ReviewerController::class, 'downloadAttachment']);
    Route::apiResource('reviewers', ReviewerController::class);

    // Flashcards, active recall & spaced repetition (Phase 6B)
    Route::post('/flashcard-decks/{deck}/archive', [FlashcardController::class, 'archiveDeck']);
    Route::post('/flashcard-decks/{deck}/restore', [FlashcardController::class, 'restoreDeck']);
    Route::get('/flashcard-decks', [FlashcardController::class, 'indexDecks']);
    Route::post('/flashcard-decks', [FlashcardController::class, 'storeDeck']);
    Route::get('/flashcard-decks/{deck}', [FlashcardController::class, 'showDeck']);
    Route::put('/flashcard-decks/{deck}', [FlashcardController::class, 'updateDeck']);
    Route::delete('/flashcard-decks/{deck}', [FlashcardController::class, 'destroyDeck']);

    Route::post('/flashcards/{card}/duplicate', [FlashcardController::class, 'duplicateCard']);
    Route::post('/flashcards/{card}/archive', [FlashcardController::class, 'archiveCard']);
    Route::post('/flashcards/{card}/restore', [FlashcardController::class, 'restoreCard']);
    Route::get('/flashcards', [FlashcardController::class, 'indexCards']);
    Route::post('/flashcards', [FlashcardController::class, 'storeCard']);
    Route::put('/flashcards/{card}', [FlashcardController::class, 'updateCard']);
    Route::delete('/flashcards/{card}', [FlashcardController::class, 'destroyCard']);

    Route::get('/reviews/queue', [ReviewController::class, 'queue']);
    Route::get('/reviews/analytics', [ReviewController::class, 'analytics']);
    Route::get('/reviews/sessions/active', [ReviewController::class, 'activeSession']);
    Route::post('/reviews/sessions', [ReviewController::class, 'startSession'])->middleware('throttle:review-session');
    Route::get('/reviews/sessions/{session}', [ReviewController::class, 'showSession']);
    Route::post('/reviews/sessions/{session}/submit', [ReviewController::class, 'submit'])->middleware('throttle:review-submit');
    Route::post('/reviews/sessions/{session}/complete', [ReviewController::class, 'complete']);

    // Exam preparation workspace (Phase 6B)
    Route::get('/exam-preparations', [ExamPrepController::class, 'index']);
    Route::post('/exam-preparations/for-task/{task}', [ExamPrepController::class, 'ensureForTask']);
    Route::put('/exam-preparations/{prep}', [ExamPrepController::class, 'update']);
    Route::post('/exam-preparations/{prep}/topics', [ExamPrepController::class, 'storeTopic']);
    Route::put('/exam-preparations/{prep}/topics/{topic}', [ExamPrepController::class, 'updateTopic']);
    Route::delete('/exam-preparations/{prep}/topics/{topic}', [ExamPrepController::class, 'destroyTopic']);

    // Academic decision support, what-if simulator, behavioral analytics & weekly review (Phase 6C)
    Route::post('/scenarios/simulate', [ScenarioController::class, 'simulate'])->middleware('throttle:planner-preview');
    Route::get('/analytics/behavior', [InsightsController::class, 'behavior']);
    Route::get('/weekly-review', [InsightsController::class, 'weeklyReview']);
    Route::put('/weekly-review/reflection', [InsightsController::class, 'saveReflection']);
    Route::get('/recommendations', [InsightsController::class, 'recommendations']);
    Route::post('/recommendations/state', [LearningIntelligenceController::class, 'recordRecommendationState']);

    // Learning Intelligence, Topic Mastery & Knowledge Gaps (Phase 11C-11E)
    Route::get('/learning-intelligence', [LearningIntelligenceController::class, 'index']);
    Route::get('/learning-intelligence/gaps', [LearningIntelligenceController::class, 'gaps']);

    // Study sessions
    Route::apiResource('study-sessions', StudySessionController::class)->except(['show']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);
});
