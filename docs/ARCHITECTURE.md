# StudyPilot — Architecture Overview

## 1. High-Level Architecture
Single-repository **Laravel 13 API + Vue 3 SPA**:
- **Backend:** 94 REST API routes under `/api/*` (`routes/api.php`), Sanctum personal access token auth (7-day expiry, revoked on logout and other tokens revoked on password change), controllers in `app/Http/Controllers/Api/`, domain, planning, learning & decision-support logic in `app/Services/`.
- **Frontend:** Vue 3 (`<script setup>`, Composition API), Pinia (`auth` & `app` stores), Vue Router 4 with **route-level lazy loading**, Axios interceptor (`Authorization: Bearer`), Tailwind CSS v4 (`@theme inline` + Light/Dark semantic tokens in `resources/css/app.css`), Chart.js via `vue-chartjs`.
- **SPA Hosting:** `routes/web.php` serves `resources/views/app.blade.php` (with pre-paint theme script) for all non-`/api`, non-`/up` routes.

## 2. Database Schema & Relationships (MySQL 8.4 — 17 Migrations)
Core tables:
- `users` 1:N `subjects`, `tasks`, `reviewers`, `study_sessions`, `notifications`, `achievements`, `personal_access_tokens`
- `subjects` (`archived_at` nullable, indexed `(user_id, archived_at)`) 1:N `tasks`, `reviewers`, `study_sessions`, `study_blocks`
- `tasks` 1:N `task_subtasks` (cascade), 1:N `study_sessions` (`nullOnDelete`)
- `reviewers` 1:N `study_sessions` (`nullOnDelete`)
- Unique constraints: `notifications(user_id, dedupe_key)`, `achievements(user_id, slug)`, `users(email)`
- Composite indexes: `subjects(user_id, semester)`, `tasks(user_id, status, due_date)`, `reviewers(user_id, subject_id, confidence_level)`, `study_sessions(user_id, session_date)`, `notifications(user_id, is_read, created_at)`

Phase 6A planning tables:
- `study_availabilities` — recurring weekly windows per user (`day_of_week` 1–7, `start_time`, `end_time`)
- `availability_exceptions` — date-specific `available` / `unavailable` overrides
- `study_preferences` — per-user block duration, break, max daily minutes, flexibility reserve
- `study_plans` — accepted plan snapshots with `algorithm_version` (`greedy-v1`) and SHA-256 `fingerprint`
- `study_blocks` — scheduled/completed/missed/cancelled study blocks with `is_locked`, `reason`, `completed_at`
- `study_sessions.study_block_id` — optional nullable FK (`nullOnDelete`) linking Focus sessions to planned blocks

Phase 6B learning tables:
- `flashcard_decks`, `flashcards` — subject-scoped decks & cards with optimistic `version`, `state`, `due_at`, `archived_at`
- `flashcard_review_sessions`, `flashcard_reviews` — append-only review log with unique `(user_id, idempotency_key)` & `is_scheduled`
- `exam_preparations`, `exam_topics`, `exam_preparation_flashcards` — 1:1 with `Exam` tasks (reusing authoritative `due_date`)
- `study_preferences` extended with `daily_new_cards_limit`, `daily_review_limit`, `estimated_minutes_per_card`

See [PLANNING_ARCHITECTURE.md](PLANNING_ARCHITECTURE.md) and [LEARNING_ARCHITECTURE.md](LEARNING_ARCHITECTURE.md) for details.

Phase 6C decision-support table:
- `weekly_reflections` — optional private per-user weekly reflections (`unique(user_id, week_start_date)`). Simulations are stateless and in-memory (`ScenarioSimulationService`).

## 3. Request & Data Flow
1. Vue page dispatches Axios call via `resources/js/lib/api.js` (attaches Bearer token; clears session & redirects to `/login` on `401`).
2. Laravel `auth:sanctum` authenticates user.
3. Controller validates input with `Rule::exists(...)->where('user_id', $userId)` (and `subject_id` scoping for sessions/blocks) and verifies model ownership (`abort_if($model->user_id !== $user->id, 404)`).
4. `DashboardService` eager-loads the user's **active** `subjects` graph **once** and passes it into `NotificationService`, `AcademicRiskService`, `StudyPlanService`, and `WorkloadForecastService`.
5. JSON payload returned; Vue renders using shared components and theme-reactive Chart.js components.

## 4. Key Design Decisions
- **Service layer over repositories:** Keeps code approachable for a solo developer while isolating rule-based scoring and scheduling (`AvailabilityService`, `WorkloadForecastService`, `AdaptiveSchedulerService`) for unit/feature testing.
- **Derived `Overdue` status:** Prevents permanently stale DB statuses when deadlines move or tasks finish.
- **Server-side plan validation & SHA-256 fingerprinting:** Preview/accept and rescheduling always regenerate server-side; stale plans return `409 Conflict` and duplicate accepts stay idempotent.
- **Safe subject archiving:** Preserves historical tasks, reviewers, sessions, and completed blocks while cancelling only future scheduled blocks.
- **Timestamp-based Focus Mode timer:** Eliminates background tab throttling drift, survives page refresh via `localStorage`, and marks linked `study_block_id` completed without completing the underlying task.
- **Route-level lazy chunks:** Initial JS payload ~`189 kB` (~`70 kB` gzip) with Chart.js isolated into its own async chunk.

### Phase 7.5 student progress

The existing achievement service now owns milestone definitions, aggregate progress, and atomic unlocks. Dedicated weekly goal snapshots and a per-user Focus retry key protect historical reporting and session saves. See [milestone architecture](MILESTONE_ARCHITECTURE.md).
