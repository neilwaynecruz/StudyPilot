# StudyPilot — Development Roadmap

## Completed & Verified (Phases 1–6C — Feature Freeze Ready)
- **Phase 6C (Academic Decision Support, What-If Simulator, Behavioral Intelligence & Weekly Review):** Stateless in-memory `ScenarioSimulationService`, hardened `AdaptiveSchedulerService` fingerprint (`[card_id, version]`), `BehaviorAnalyticsService` (consistency, 28d heatmap, on-time & ≤24h completion timing, strictly linked planned-vs-actual, `min 5` median effort ratio), `WeeklyReviewService` + private `weekly_reflections`, centralized `RecommendationService`, `94` API routes, `17` MySQL migrations, and `30/30` passing MySQL tests (`233` assertions).
- **Phase 6B (Intelligent Learning, Active Recall & Exam Prep):** Subject-scoped flashcard decks & cards (archive/restore, duplicate, reviewer-linked with subject validation), deterministic `interval-v1` spaced repetition, idempotent & version-locked review sessions (`scheduled | free | exam`), smart daily review queue, self-rated 30d recall analytics & combined weak-topic detection, `ExamPreparation` workspaces bound 1:1 to `Exam` tasks, independent planner `review` blocks, grouped notifications.
- **Phase 6A (Intelligent Planning, Forecasting & Rescheduling):** Safe subject archiving/restore, recurring weekly availability & date-specific exceptions, study preferences, `WorkloadForecastService`, `AdaptiveSchedulerService` (`greedy-v1`, SHA-256 fingerprint, locked blocks, minimal-disruption rescheduling), Focus Mode `study_block_id` integration, Calendar dashed block overlay.
- **Phase 5 (Design System, Dual Theme & Browser QA):** Light / Dark / System themes with anti-flash boot script & atomic toggle, theme-reactive Chart.js, refined `AppLayout`, accessibility pass, and live Chromium QA.
- Core MVP & Phase 4 Stabilization: Sanctum auth, Subjects (`SubjectHealthService` w/ `Insufficient Data`), Tasks (derived `Overdue`, `TaskRiskService`, `StudyLoadService`), Reviewers, Study Sessions, Timeline/Calendar (`Asia/Manila`), Analytics & Achievements, Notifications deduplication, MySQL 8.4 migration, route-level lazy loading.

## Phase 7 Priorities (Post-Feature Freeze Production Readiness)
- Isolate/reset shared `demo@studypilot.test` account (or add read-only demo guard) before public deployment
- Evaluate cookie-based Sanctum SPA auth (`withCredentials`) & CSP/security headers
- Set up CI workflow (Pint + PHPUnit on MySQL + `npm run build`) and automated Playwright E2E scripts
- Optional migration from `lucide-vue-next` to `@lucide/vue` when convenient
- Complete full manual screen-reader / extreme viewport (`320px`, `1920px`) audit

## Deferred Outside Scope
- Generative AI chatbot / AI flashcards / PDF / OCR extraction
- Machine-learning grade prediction & psychological assessments
- Shared/collaborative decks, social rankings & external calendar sync
