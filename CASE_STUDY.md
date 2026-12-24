# StudyPilot — Portfolio Case Study

## 1. Project Overview
**StudyPilot: Smart Student Productivity System** is a full-stack web application designed to help university and college students manage their subjects, tasks, deadlines, reviewers, and study sessions in one calm, intelligent workspace. Built as a solo portfolio project with Laravel, Vue 3, Tailwind CSS, Chart.js, and MySQL.

## 2. Problem Statement
Most student planners and to-do apps are passive lists. When five subjects all assign work during midterm week, students waste mental energy trying to figure out what is truly urgent, which course is slipping, and which exam topics they are weakest on.

## 3. Project Goal
Build a complete, realistic, solo-achievable productivity platform that moves beyond basic CRUD by adding **transparent, rule-based academic analysis** — without over-engineering or relying on opaque machine learning models.

## 4. Target Users
- College and university students balancing 4–8 subjects per semester
- Self-directed learners who want clear priority rankings and measurable study balance
- Students preparing for quizzes, midterms, and capstone deadlines

## 5. Main Features
- Secure student authentication (register, login, logout, profile, password)
- Subject management with course metadata and color tags
- Task & deadline tracker with subtasks, progress sliders, search, filtering, and sorting
- Reviewer organizer with confidence levels, tags, and validated file attachments
- Study session tracker with live Focus Mode timer (Pomodoro & stopwatch)
- Academic Timeline & Monthly Calendar views
- Analytics dashboard with Chart.js visualizations and subtle achievement badges
- In-app smart notifications center with unread tracking

## 6. Smart Features
1. **Task Risk Level** (`Overdue`, `Critical`, `Needs Attention`, `Safe`) with plain-English explanations
2. **Study Load Analysis** — deterministic point-scoring algorithm ranking active tasks by urgency
3. **Subject Health Score** (`0–100%`) synthesizing overdue load, progress, deadlines, study time, and weak topics
4. **Weak Topic Detection** — surfaces low-confidence reviewer topics right ahead of assessments
5. **Study Time Balance** — highlights most-studied and neglected subjects each week
6. **Today's Study Plan Generator** — creates focused, time-boxed study blocks automatically
7. **Academic Risk Meter** — weekly risk score (`Low Risk` → `Critical Week`) with recommendations
8. **Workload Forecasting & Adaptive Study Scheduling (Phase 6A)** — evaluates gross vs usable study capacity, uncapped utilization, deadline shortfalls, and generates deterministic greedy schedules (`greedy-v1`) with locked-block preservation and minimal-disruption rescheduling
9. **Safe Subject Archiving** — archives finished courses while preserving tasks, reviewers, study sessions, and completed blocks

## 7. Tech Stack
- **Frontend:** Vue 3 (Composition API), Vite, Tailwind CSS v4, Pinia, Vue Router, Axios, Chart.js, Lucide Icons
- **Backend:** Laravel 13, Laravel Sanctum, Eloquent ORM, Service Layer architecture
- **Database:** MySQL (with SQLite support for automated feature testing)

## 8. Database Design Summary
- `users` — student accounts, program, active semester, weekly study goal
- `subjects` — courses with difficulty, color tag, semester, instructor, schedule, `archived_at`
- `tasks` — deadlines with type, priority, difficulty, estimated hours, progress, status
- `task_subtasks` — checklist steps belonging to a task
- `reviewers` — study notes, JSON tags, confidence level, optional attachment metadata, last reviewed timestamp
- `study_sessions` — duration in minutes, session date, focus rating, optional task/reviewer/`study_block_id` links
- `study_availabilities`, `availability_exceptions`, `study_preferences` — student recurring windows, date overrides, and planning constraints
- `study_plans`, `study_blocks` — fingerprinted schedule snapshots and persistent study blocks with locking & lifecycle status
- `notifications` — idempotent smart alerts with `dedupe_key` unique per user
- `achievements` — milestone badges unlocked automatically per user

Every academic table enforces strict `user_id` ownership so students can only view and modify their own records.

## 9. UI/UX Design Direction
- **Identity:** Botanical Academic + Editorial Productivity with full **Light, Dark, and System Default** dual-theme support (`useTheme.js` + pre-paint anti-flash script).
- **Light Mode:** Atmospheric mint-sage-to-warm-ivory canvas (`#EAF2EC` / `#D7ECE0` / `#F5F0E5`), translucent ivory navigation rail, elevated `#FCFBF8` surfaces, deep forest ink (`#162922`), deep forest accent (`#226853`), and restrained apricot/gold/violet/coral semantic highlights.
- **Dark Mode:** First-class deep forest-charcoal (`#0F1614` base, `#17221E` surfaces), warm off-white text (`#EEF3EF`), luminous sage accent (`#7CC49E`).
- **Original Motifs & Typography:** Lightweight inline SVG `BotanicalHorizon` artwork (`0.99 kB` gzip) on the Dashboard hero, Landing hero, and Focus Mode stage; `Bricolage Grotesque` display headings paired with `DM Sans` body copy and `JetBrains Mono` for subject codes, scores, and timers.
- **Usability:** Asymmetric Dashboard hero with floating `"Up next"` panel and circular Weekly Goal ring + 7-day study rhythm chart, responsive sidebar/drawer layout, theme-reactive Chart.js charts, clear empty states, loading skeletons, and confirmation dialogs before destructive or archiving actions.

### Brand identity

The Guided Monogram uses a continuous S with two angled terminals, echoing the product’s role in helping students choose their next academic task. The concept comparison included a waypoint-based navigation mark and a folded-page study mark. The monogram’s continuous silhouette held up at browser-tab size and worked in both application themes. The outlined Bricolage Grotesque wordmark shares the visual language of the existing interface.

The identity appears in the landing and authentication headers, the shared workspace navigation, the browser favicon, and the app icon. The [brand presentation](docs/brand/index.html) shows the comparison, final system, and production-build screenshots.

## 10. Development Process
1. **MVP Phase:** Authentication, Subjects, Tasks, basic Dashboard, filtering, and notifications.
2. **Smart Engine Phase:** Dedicated service classes (`TaskRiskService`, `SubjectHealthService`, `StudyLoadService`, `AcademicRiskService`).
3. **Student Tools Phase:** Reviewers with Weak Topic Detection, Study Sessions with Balance Insights, Study Plan Generator, Timeline/Calendar, and Focus Mode.
4. **Stabilization & Audit (Phase 4):** MySQL 8.4 migration, security/ownership hardening, deterministic tie-breakers, route-level lazy loading, automated tests.
5. **Design System & Dual Theme (Phase 5):** Editorial Academic Workspace tokens, Light/Dark/System themes, live Chromium QA across pages & mobile.
6. **Adaptive Planning (Phase 6A):** Safe subject archiving, availability & preferences, deadline-aware workload forecasting, greedy adaptive scheduling with SHA-256 plan fingerprinting, minimal-disruption rescheduling, and Focus Mode block linking.
7. **Intelligent Learning & Exam Prep (Phase 6B):** Flashcard decks, active recall practice with `interval-v1` spaced repetition, idempotent & version-locked review logs, self-rated recall analytics, combined weak-topic detection, and exam preparation workspaces bound to authoritative `Exam` tasks.
8. **Academic Decision Support (Phase 6C):** Stateless in-memory What-If Scenario Simulator, observable behavioral analytics & 28-day heatmap, strictly linked planned-vs-actual time, median effort-estimation insights, Monday–Sunday weekly reviews with optional private reflections, and centralized recommendations.
9. **Security Hardening & Botanical Academic Launch Polish (Phases 7–8):** Global security headers, isolated ephemeral public demo workspaces (`POST /api/demo/start` + `demo:prune`), self-service JSON export & password-confirmed deletion, GitHub Actions CI, MySQL backup/restore rehearsal, and the Botanical Academic visual transformation.

## 11. Challenges and Solutions
- **Avoiding notification spam:** Solved by adding a per-user unique `dedupe_key` column so repeated dashboard loads update awareness without duplicating alerts.
- **Keeping smart logic testable & clean:** Isolated all scoring formulas inside single-purpose `app/Services/` classes instead of bloating controllers or Vue components.
- **Handling dynamic overdue status:** Tasks past their due date are computed consistently in `TaskRiskService` even before a manual status update occurs, ensuring risk scores and filters stay accurate.

## 12. Screenshots
*(Attach screenshots from your running deployment: Landing Page, Dashboard, Subject Health Details, Study Plan, Focus Mode, Analytics.)*

## 13. Future Enhancements
- Spaced-repetition reminders for weak reviewer topics
- Exportable weekly PDF progress reports
- Email / web-push deadline reminders
- Interactive drag-and-drop calendar rescheduling

## 14. Links
- **GitHub Repository:** `https://github.com/neilwaynecruz/StudyPilot`
- **Live Demo:** *(Ready for public deployment — see `docs/DEPLOYMENT_GUIDE.md`)*

## Phase 7.5 product experience

The dashboard now puts the student's next step and weekly study goal first. The milestone catalog connects progress to actual tasks, study sessions, reviews and plans. The [Phase 7.5 report](docs/PHASE_75_REPORT.md) documents the reliability fixes and verification.

### Phase 11: Learning Intelligence & Topic Mastery
StudyPilot evolved from a planner and flashcard tracker into a topic-level learning intelligence system (`mastery-v1`). Students organize each subject into hierarchical topics and subtopics linked to existing flashcards, decks, reviewers, and exam checklists. Demonstrated recall events accumulate idempotently into `learning_evidence_events`, feeding an honest rule-based mastery score (`0.55R + 0.25C + 0.20S`, extensible to `0.45A + ...` when assessments are added) with strict minimum-evidence gating, separated self-reported confidence divergence alerts, daily historical snapshots, and grounded knowledge-gap recommendations surfaced across `/learning-intelligence` and existing workspaces. Verified at **49/49 passing MySQL tests (503 assertions)** and live Chromium QA across Light/Dark modes and `320px–1280px` viewports.

### Phase 12: Smart Recovery & Adaptive Study Planning
StudyPilot completed its adaptive planning loop with a calm, explicit **Recovery Assistant** (`/recovery`) built directly on top of the existing `AdaptiveSchedulerService` (`greedy-v1`). Timezone-safe detection (`Asia/Manila`, 15-minute wrap-up grace window, `>= 80%` session completion check) identifies missed and partially completed blocks while reconciling true remaining effort so finished work is never rescheduled. Students compare four deterministic strategies (`Balanced`, `Deadline-First`, `Light`, `Focused`), inspect before-vs-after daily workload charts, fine-tune individual block times before approval (re-validated server-side against every hard constraint), and apply changes transactionally with SHA-256 `409 Conflict` concurrency protection and `idempotency_key` deduplication while preserving all locked, manual, and completed blocks. Verified at **54/54 passing MySQL tests (588 assertions)**, **118 API routes**, **23 migrations**, and live Chromium QA across `1440×900`, `1280×800`, and `390×844` in Light and Dark modes.
