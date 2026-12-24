<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PlannerController;
use App\Http\Controllers\Api\ReviewerController;
use App\Http\Controllers\Api\StudySessionController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TaskSubtaskController;
use Illuminate\Support\Facades\Route;

// Public authentication routes
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Authenticated student API routes
Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::put('/password', [AuthController::class, 'updatePassword']);

    // Command center & smart analysis
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/study-load', [DashboardController::class, 'studyLoad']);
    Route::get('/study-plan', [DashboardController::class, 'studyPlan']);
    Route::get('/academic-risk', [DashboardController::class, 'academicRisk']);
    Route::get('/analytics', [DashboardController::class, 'analytics']);
    Route::get('/timeline', [DashboardController::class, 'timeline']);
    Route::get('/achievements', [DashboardController::class, 'achievements']);

    // Availability & study preferences
    Route::get('/availability', [AvailabilityController::class, 'index']);
    Route::post('/availability', [AvailabilityController::class, 'store']);
    Route::delete('/availability/{availability}', [AvailabilityController::class, 'destroy']);
    Route::post('/availability/exceptions', [AvailabilityController::class, 'storeException']);
    Route::delete('/availability/exceptions/{exception}', [AvailabilityController::class, 'destroyException']);
    Route::put('/study-preferences', [AvailabilityController::class, 'updatePreferences']);

    // Intelligent planner, forecasting, rescheduling, and study blocks
    Route::get('/planner/forecast', [PlannerController::class, 'forecast']);
    Route::post('/planner/preview', [PlannerController::class, 'preview'])->middleware('throttle:20,1');
    Route::post('/planner/accept', [PlannerController::class, 'accept'])->middleware('throttle:10,1');
    Route::post('/planner/reschedule/preview', [PlannerController::class, 'reschedulePreview'])->middleware('throttle:20,1');
    Route::post('/planner/reschedule/accept', [PlannerController::class, 'rescheduleAccept'])->middleware('throttle:10,1');
    Route::get('/study-blocks', [PlannerController::class, 'blocks']);
    Route::post('/study-blocks', [PlannerController::class, 'storeBlock']);
    Route::patch('/study-blocks/{block}', [PlannerController::class, 'updateBlock']);
    Route::post('/study-blocks/{block}/lock', [PlannerController::class, 'toggleLock']);
    Route::post('/study-blocks/{block}/status', [PlannerController::class, 'updateStatus']);
    Route::delete('/study-blocks/{block}', [PlannerController::class, 'destroyBlock']);

    // Subjects (including safe archive/restore)
    Route::post('/subjects/{subject}/archive', [SubjectController::class, 'archive']);
    Route::post('/subjects/{subject}/restore', [SubjectController::class, 'restore']);
    Route::apiResource('subjects', SubjectController::class);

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

    // Study sessions
    Route::apiResource('study-sessions', StudySessionController::class)->except(['show']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);
});
