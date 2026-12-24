# StudyPilot — Development Roadmap

## Completed & Verified (Phases 1–6B)
- **Phase 6B (Intelligent Learning, Active Recall & Exam Prep):** Subject-scoped flashcard decks & cards (archive/restore, duplicate, reviewer-linked with subject validation), deterministic `interval-v1` spaced repetition (`SpacedRepetitionService`), idempotent & version-locked review sessions (`scheduled | free | exam`), smart daily review queue (`ReviewQueueService`), self-rated 30d recall analytics & combined weak-topic detection (`LearningAnalyticsService`), `ExamPreparation` workspaces bound 1:1 to `Exam` tasks, independent planner `review` blocks, grouped notifications, `89` API routes, `16` MySQL migrations, and `27/27` passing MySQL tests (`203` assertions).
- **Phase 6A (Intelligent Planning, Forecasting & Rescheduling):** Safe subject archiving/restore, recurring weekly availability & date-specific exceptions, study preferences, `WorkloadForecastService`, `AdaptiveSchedulerService` (`greedy-v1`, SHA-256 fingerprint, locked blocks, minimal-disruption rescheduling), Focus Mode `study_block_id` integration, Calendar dashed block overlay, Dashboard forecast row, Analytics planning metrics.
- **Phase 5 (Design System, Dual Theme & Browser QA):** Complete Light / Dark / System theme architecture with anti-flash boot script & atomic toggle, theme-reactive Chart.js, refined `AppLayout`, editorial Dashboard & Tasks views, Focus Mode (Focus / Break / Long break / Stopwatch, break time excluded, user-scoped `localStorage` persistence), accessibility pass, and live Chromium QA.
- Core MVP & Phase 4 Stabilization: Sanctum auth, Subjects (`SubjectHealthService` w/ `Insufficient Data`), Tasks (derived `Overdue`, `TaskRiskService`, `StudyLoadService`), Reviewers, Study Sessions, Timeline/Calendar (`Asia/Manila`), Analytics & Achievements, Notifications deduplication, MySQL 8.4 migration, route-level lazy loading.

## Remaining Technical Debt
- Configure remote CI (Pint + PHPUnit on MySQL + `npm run build`) when publishing repository
- Add Playwright E2E scripts for regression coverage
- Add safe demo-account strategy (read-only guard or scheduled reset) before public hosting
- Optional migration from `lucide-vue-next` to `@lucide/vue` when convenient

## Deferred Next-Phase Features (Not Yet Implemented)
- What-If Academic Planner & Simulations
- Study Behavior Analysis & Weekly Academic Review
- Generative AI flashcards / PDF / OCR extraction
- Shared/collaborative decks & public deployment
