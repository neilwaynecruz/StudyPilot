# StudyPilot — Development Roadmap

## Completed & Verified (Phases 1–6A)
- **Phase 6A (Intelligent Planning, Forecasting & Rescheduling):** Safe subject archiving/restore, recurring weekly availability & date-specific exceptions, study preferences, `WorkloadForecastService` (deadline-specific shortfalls, uncapped utilization, missing estimates), `AdaptiveSchedulerService` (`greedy-v1`, preview/accept with SHA-256 stale & duplicate protection, locked blocks, minimal-disruption rescheduling), Focus Mode `study_block_id` integration, Calendar dashed block overlay, Dashboard forecast row, Analytics planning metrics, local Git baseline, and `20/20` passing MySQL tests (`140` assertions).
- **Phase 5 (Design System, Dual Theme & Browser QA):** Complete Light / Dark / System theme architecture with anti-flash boot script & atomic toggle, theme-reactive Chart.js, refined `AppLayout` (`Overview` / `Academic` / `Study` / `Planning` / `Account`), editorial `LifePath`/`tududi`-inspired Dashboard & Tasks views, `PomodoroFocus`-inspired Focus Mode (Focus / Break / Long break / Stopwatch, break time excluded, user-scoped `localStorage` persistence), accessibility pass, and live Chromium QA (`0` console errors, `0` failed requests).
- Authentication (register, login, logout, profile, password change with other-token revocation, 7-day Sanctum expiry)
- Subject Management with `SubjectHealthService` (including `Insufficient Data`)
- Task & Deadline Tracker with subtasks, derived `Overdue`, `TaskRiskService`, `StudyLoadService` (deterministic tie-breaking)
- Reviewer Organizer with Weak Topic Detection & validated attachment uploads
- Study Sessions & Study Time Balance (cross-subject & future-date validation)
- Distraction-free Focus Mode (timestamp-based timer + `localStorage` recovery)
- Today's Study Plan Generator (suggested workload)
- Timeline & Monthly Calendar (`Asia/Manila` timezone-safe)
- Academic Analytics & Achievements
- Smart Notifications with deduplication & auto-resolution
- MySQL 8.4 configuration, migration, idempotent seeding, and `studypilot_test` verification (`15/15 tests, 88 assertions`)
- Route-level code splitting (`551.56 kB` → `187.44 kB` main bundle)

## Remaining Technical Debt
- Initialize Git repository & configure CI (Pint + PHPUnit on MySQL + `npm run build`)
- Add Playwright E2E browser tests for the 9 critical workflows
- Add safe demo-account strategy (read-only guard or scheduled reset) before public hosting
- Optional migration from `lucide-vue-next` to `@lucide/vue` when convenient
- Consider Subject archiving instead of cascading hard delete

## Deferred Next-Phase Features (Not Yet Implemented)
- Adaptive Study Scheduler (with student daily availability input)
- Academic Workload Forecasting
- Active Recall Flashcards & Spaced Repetition
- What-If Academic Planner
- Study Behavior Analysis & Weekly Academic Review
- Exam Preparation & Readiness Tracker
