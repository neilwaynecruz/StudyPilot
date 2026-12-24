# StudyPilot — Performance Report (Phase 7)

## 1. Frontend Production Bundle (Vite 8)
- Initial entry bundle: **`190.92 kB`** (`71.21 kB` gzip) — down from pre-code-splitting `551.56 kB`.
- Chart.js (`vue-chartjs`) isolated in lazy chunk: **`203.78 kB`** (`70.33 kB` gzip).
- Every page route (21 routes) is lazy-loaded via Vue Router dynamic imports with a loop-safe `router.onError` stale-chunk auto-reload guard.

## 2. Backend & Database Efficiency
- `DashboardService` eager-loads the active `subjects` graph **once** and passes it into `NotificationService`, `AcademicRiskService`, and `StudyPlanService`.
- Composite indexes cover hot paths: `tasks(user_id, status, due_date)`, `flashcards(user_id, state, due_at)`, `study_sessions(user_id, session_date)`, `notifications(user_id, is_read, created_at)`, `weekly_reflections(user_id, week_start_date)`.
- Scenarios & analytics bound input sizes (`days` 1–14 / 14–90, max 10 hypothetical tasks, paginated flashcard lists).
- All 32 `GET /api/*` endpoints returned `200 OK` against local MySQL 8.4.

## 3. Limitations
- Lighthouse / synthetic high-volume load tests (10,000+ rows) were **not** run in this local Laragon environment. Measurements reflect local dev hardware only.
