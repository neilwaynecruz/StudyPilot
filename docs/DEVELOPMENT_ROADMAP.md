# StudyPilot — Development Roadmap

## Completed & Verified (Phases 1–8 — Launch-Ready Portfolio Release Candidate)
- **Phase 8 (Botanical Academic Redesign & Launch Readiness):** Transformed the visual identity into a cohesive Botanical Academic + Editorial Productivity design system (mint-sage-to-warm-ivory Light canvas `#EAF2EC`/`#FCFBF8`/`#226853`, deep forest-charcoal Dark canvas `#0F1614`/`#17221E`/`#7CC49E`, translucent sidebar shell, original inline SVG `BotanicalHorizon` motifs for Dashboard Hero, Landing Hero & Focus Mode, asymmetric Dashboard hero + floating `"Up next"` panel + Weekly Goal circular progress ring + 7-day velocity cockpit), updated hosting comparison & portfolio case study, and verified **`38/38` MySQL tests (`367` assertions)** + `2.15s` production build.
- **Phase 7 (Security Hardening, Privacy & Production Readiness):** Global `SecurityHeaders` middleware (CSP report-only + HTTPS-only HSTS), ephemeral isolated public demo workspaces (`POST /api/demo/start` + hourly `demo:prune`), self-service JSON export (`GET /api/account/export`), password-confirmed account deletion (`DELETE /api/account`), loop-safe `router.onError` stale-chunk reload guard, GitHub Actions CI (`.github/workflows/ci.yml`), MySQL backup/restore rehearsal (`1/5/12/9`), production cache rehearsal, `composer audit` & `npm audit --omit=dev` clean (`0` vulns).
- **Phase 6C (Academic Decision Support, What-If Simulator, Behavioral Intelligence & Weekly Review):** Stateless in-memory `ScenarioSimulationService`, hardened `AdaptiveSchedulerService` fingerprint (`[card_id, version]`), `BehaviorAnalyticsService` (consistency, 28d heatmap, on-time & ≤24h completion timing, strictly linked planned-vs-actual, `min 5` median effort ratio), `WeeklyReviewService` + private `weekly_reflections`, centralized `RecommendationService`.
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

### Phase 7.5 product and reliability pass

The dashboard, route loading, milestones, study goal history and optional setup checklist now use the existing Laravel and Vue architecture. Read the [implementation and release assessment](PHASE_75_REPORT.md) for the current verification and open items.
