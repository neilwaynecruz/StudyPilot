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

## Phase 7.5 measurements

| Vite asset | Phase 7 baseline gzip | Phase 7.5 gzip |
| --- | --- | --- |
| Initial JavaScript | 71.26 kB | 72.22 kB |
| App CSS | 16.67 kB | 17.41 kB |
| Dashboard route | 5.09 kB | 5.86 kB |
| Milestones route | New | 2.29 kB |

A local Chromium smoke run measured dashboard response and parsing at 325–512 ms and milestone checks at 322–499 ms from three warm requests each. These are loopback QA samples. The baseline comparison is for shipped asset sizes. The milestone evaluator batches by evidence family and does not poll.

In a separate isolated fixture with 250 tasks and 250 flashcards, one local dashboard response took 1,146 ms, one card page took 378 ms, and one milestone check took 433 ms. These are single observations on the development machine, not load benchmarks.

## Flashcard and report performance

Local MySQL 8.4 comparison against commit `673657d` using the same seeded account, 779 eligible flashcards, and 2,400 added review records. Each time is the median of eight service calls. Browser rendering and network transit are outside these measurements.

| Operation | Before | After | SQL statements |
| --- | ---: | ---: | ---: |
| Dashboard | 369 ms | 358 ms | 35 → 32 |
| Analytics | 1,401 ms | 315 ms | 18 → 13 |
| Study habits, including learning stats | 1,488 ms | 292 ms | 14 → 11 |
| Weekly review | 294 ms | 152 ms | 23 → 19 |
| Scheduled flashcard queue | 168 ms | 115 ms | 5 → 3 |
| Learning analytics | 1,291 ms | 276 ms | 6 → 5 |
| Already-completed review summary | 88 ms | 11 ms | 3 → 3 |
| Notification sync | 182 ms | 139 ms | 16 → 13 |

Reports group review rows in MySQL and reuse the existing subject data for workload outlook. The study habits request on the Analytics page skips learning stats because the main report already includes them. Scheduled queues load question and answer content for selected cards only. Report and reminder requests use the same queue counts without loading card content.

Review completion reads grouped ratings from saved activity. Submissions and completion lock the same review session, so a retry cannot record the same study time twice. The practice page plays the existing rating animation while saving and offers a retry when the connection fails.

TiDB Cloud migration status was checked read-only. Deployed request timing still needs a release smoke test. See the [deployment guide](DEPLOYMENT_GUIDE.md) for the single migration runner setup and TiDB recovery checks.
