<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\NotificationController;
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

    // Subjects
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
