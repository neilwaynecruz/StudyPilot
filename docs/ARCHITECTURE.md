# StudyPilot — Architecture Overview

## 1. High-Level Architecture
Single-repository **Laravel 13 API + Vue 3 SPA**:
- **Backend:** REST API under `/api/*` (`routes/api.php`), Sanctum personal access token auth (7-day expiry, revoked on logout and other tokens revoked on password change), controllers in `app/Http/Controllers/Api/`, domain logic in `app/Services/`.
- **Frontend:** Vue 3 (`<script setup>`, Composition API), Pinia (`auth` & `app` stores), Vue Router 4 with **route-level lazy loading**, Axios interceptor (`Authorization: Bearer`), Tailwind CSS v4 (`@theme` tokens in `resources/css/app.css`), Chart.js via `vue-chartjs`.
- **SPA Hosting:** `routes/web.php` serves `resources/views/app.blade.php` for all non-`/api`, non-`/up` routes.

## 2. Database Schema & Relationships (MySQL 8.4)
- `users` 1:N `subjects`, `tasks`, `reviewers`, `study_sessions`, `notifications`, `achievements`, `personal_access_tokens`
- `subjects` 1:N `tasks`, `reviewers`, `study_sessions` (cascading deletes)
- `tasks` 1:N `task_subtasks` (cascade), 1:N `study_sessions` (`nullOnDelete`)
- `reviewers` 1:N `study_sessions` (`nullOnDelete`)
- Unique constraints: `notifications(user_id, dedupe_key)`, `achievements(user_id, slug)`, `users(email)`
- Composite indexes: `subjects(user_id, semester)`, `tasks(user_id, status, due_date)`, `reviewers(user_id, subject_id, confidence_level)`, `study_sessions(user_id, session_date)`, `notifications(user_id, is_read, created_at)`

## 3. Request & Data Flow
1. Vue page dispatches Axios call via `resources/js/lib/api.js` (attaches Bearer token; clears session & redirects to `/login` on `401`).
2. Laravel `auth:sanctum` authenticates user.
3. Controller validates input with `Rule::exists(...)->where('user_id', $userId)` (and `subject_id` scoping for sessions) and verifies model ownership (`abort_if($model->user_id !== $user->id, 404)`).
4. `DashboardService` eager-loads the user's `subjects` graph **once** and passes it into `NotificationService`, `AcademicRiskService`, and `StudyPlanService`.
5. JSON payload returned; Vue renders using `StatusBadge`, `LoadingSkeleton`, `EmptyState`, and Chart.js components.

## 4. Key Design Decisions
- **Service layer over repositories:** Keeps code approachable for a solo developer while isolating all rule-based scoring for unit testing.
- **Derived `Overdue` status:** Prevents permanently stale DB statuses when deadlines move or tasks finish.
- **Timestamp-based Focus Mode timer:** Eliminates background tab throttling drift and survives page refresh via `localStorage`.
- **Route-level lazy chunks:** Reduced initial JS payload from `551.56 kB` to `187.44 kB` (`69.97 kB` gzip) and isolated Chart.js into its own async chunk.
