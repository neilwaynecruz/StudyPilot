<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="public/brand/studypilot-logo-dark.svg" />
  <source media="(prefers-color-scheme: light)" srcset="public/brand/studypilot-logo-light.svg" />
  <img alt="StudyPilot" src="public/brand/studypilot-logo-light.svg" width="280" />
</picture>

### Smart Student Productivity & Academic Decision-Support Platform

*Know what to study first, see whether your week is realistic, practice active recall, and adjust your plan when deadlines shift — powered by transparent, rule-based intelligence.*

<p>
  <a href="https://studypilot-76yh.onrender.com"><img alt="Live Demo" src="https://img.shields.io/badge/Live_Demo-studypilot--76yh.onrender.com-1F634F?style=flat-square&logo=render&logoColor=white" /></a>
  <img alt="Laravel 13" src="https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white" />
  <img alt="Vue 3" src="https://img.shields.io/badge/Vue-3-4FC08D?style=flat-square&logo=vuedotjs&logoColor=white" />
  <img alt="Tailwind CSS 4" src="https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white" />
  <img alt="MySQL 8.4" src="https://img.shields.io/badge/MySQL-8.4-4479A1?style=flat-square&logo=mysql&logoColor=white" />
  <img alt="PHPUnit 67 Passing" src="https://img.shields.io/badge/Tests-67%20passing%20(773%20assertions)-276A55?style=flat-square" />
</p>

<p>
  <a href="https://studypilot-76yh.onrender.com"><strong>Live Demo</strong></a> •
  <a href="#screenshots">Screenshots</a> •
  <a href="#what-is-studypilot">Overview</a> •
  <a href="#features">Features</a> •
  <a href="#performance-benchmarks">Benchmarks</a> •
  <a href="#quick-start">Quick Start</a> •
  <a href="#documentation">Docs</a>
</p>

> **Try it live:** **[studypilot-76yh.onrender.com](https://studypilot-76yh.onrender.com)** — click **Try isolated interactive demo** on `/login` for a private 24-hour pre-populated workspace (auto-pruned after 24h).
> *Note: Hosted on Render Free Tier, so the first visit after 15 minutes of inactivity may take ~30–50 seconds to wake up.*

</div>

---

## Screenshots

| Desktop — Light Mode (Dashboard) | Desktop — Dark Mode (Analytics) |
| :---: | :---: |
| ![StudyPilot Dashboard in Light Mode](docs/screenshots/dashboard-light-desktop.png) | ![StudyPilot Analytics in Dark Mode](docs/screenshots/analytics-dark-desktop.png) |

| Mobile — Dark Mode (Dashboard) | Mobile — Light Mode (3D Flashcard Recall) |
| :---: | :---: |
| <img alt="StudyPilot Mobile Dashboard in Dark Mode" src="docs/screenshots/dashboard-dark-mobile.png" width="260" /> | <img alt="StudyPilot Mobile Flashcard Practice in Light Mode" src="docs/screenshots/flashcards-light-mobile.png" width="260" /> |

---

## What is StudyPilot?

Most student apps stop at a checklist. They store due dates, but they leave you guessing which subject is slipping, whether you have enough hours left this week, or what to review before an exam.

**StudyPilot** brings subjects, deadlines, adaptive scheduling, focus sessions, flashcards, and weekly reflection into one calm, single-student workspace. Every score, warning, and schedule suggestion is calculated by **deterministic, explainable Laravel services** — no black-box AI and no opaque grade predictions.

| Everyday Student Question | How StudyPilot Answers It |
| :--- | :--- |
| **What should I work on first today?** | Ranks active tasks with an explainable priority score (`max 130 pts`) and surfaces your top next actions on the Dashboard. |
| **Which subject is falling behind?** | Calculates a **Subject Health Score** (`Healthy`, `Needs Focus`, `At Risk`, or `Insufficient Data`) from overdue work, progress, study time, and reviewer confidence. |
| **Do I actually have enough time this week?** | Compares remaining task and review hours against your real weekly availability and shows exact overload shortfalls. |
| **What happens if a deadline moves or I lose a day?** | Runs a non-destructive **What-If Simulator** to compare baseline vs. simulated feasibility without touching your real data. |
| **Am I retaining what I study?** | Schedules active-recall flashcards with `interval-v1` spaced repetition and flags weak topics inside your **Exam Prep** workspace. |

---

## How It Works

```mermaid
flowchart LR
    A["1. Organize\nSubjects, Tasks, Reviewers"] --> B["2. Plan & Simulate\nAvailability, Forecast, Schedule"]
    B --> C["3. Focus & Learn\nFocus Timer, Flashcards, Exam Prep"]
    C --> D["4. Review & Adapt\nAnalytics, Weekly Review, Milestones"]
    D -.->|Adjust capacity & priorities| B
```

1. **Organize your semester** — Add your subjects, deadlines, subtasks, and study reviewers. Archive completed subjects anytime without losing history.
2. **Plan a realistic week** — Set when you are actually free to study, check your workload forecast, preview an adaptive schedule (`greedy-v1`), or test changes in the **What-If Simulator**.
3. **Study with focus and recall** — Launch scheduled blocks directly in **Focus Mode** (Pomodoro or Stopwatch) and review flashcards with spaced repetition.
4. **Reflect and improve** — Track study habits, planned-vs-actual accuracy, effort-estimation trends, private weekly reflections, and 48 evidence-based milestones.

---

## Features

### 1. Academic Organization
- **Dashboard Command Center** — Personalized greeting, today's top priorities, Academic Risk Meter, upcoming deadlines, subject health overview, weekly study chart, and recent notifications.
- **Subjects, Topics & Safe Archiving** — Color-coded courses with hierarchical **Topics & Subtopics**, linked flashcards/decks/reviewers, subject health score, and safe archive/restore that preserves historical evidence.
- **Tasks, Subtasks & Risk Labels** — Searchable task manager with priority, difficulty, estimated hours, progress slider, subtasks, and automatic risk tags (`Safe`, `Needs Attention`, `Critical`, `Overdue`).
- **Calendar & Timeline** — Timezone-safe (`Asia/Manila`) deadline calendar with dashed overlays for scheduled study blocks, plus an agenda timeline.

### 2. Adaptive Planning & Decision Support
- **Availability & Study Preferences** — Recurring weekly study windows, date-specific exceptions (extra time or blocked days), preferred block lengths, break durations, daily study caps, and daily flashcard review limits.
- **Workload Forecasting** — Computes gross vs. usable study capacity, remaining task + review demand, uncapped overload percentage (`>100%` when overloaded), and per-deadline shortfalls.
- **Adaptive Scheduler (`greedy-v1`) & Smart Recovery Assistant** — Generates conflict-free study blocks across your real availability, detects missed or partially completed blocks without double-counting effort, compares **4 recovery strategies** (`Balanced`, `Deadline-First`, `Light`, `Focused`) with inline pre-approval time adjustments, preserves locked/manual/completed blocks, guards against stale overwrites (`409 Conflict` SHA-256 fingerprint + idempotency key), and tracks live recovery outcomes.
- **What-If Scenario Simulator** — Explore hypothetical tasks, moved deadlines, or reduced study hours in isolation (pure in-memory simulation; never mutates your database).

### 3. Focus, Active Recall & Exam Preparation
- **Focus Mode** — Distraction-free Pomodoro and Stopwatch timer with timestamp-based reload recovery, automatic break-time exclusion, and direct completion of linked scheduled study blocks.
- **Reviewers & Weak-Topic Detection** — Organize study notes by subject and topic with 4 confidence levels, optional attachments, and one-click `+ Card` flashcard creation.
- **Flashcards & Spaced Repetition (`interval-v1`)** — Subject-scoped decks supporting **Scheduled**, **Free Practice**, and **Exam** modes, mid-session recovery, optimistic locking, and idempotent review submissions.
- **Exam Preparation Workspace** — Links directly to authoritative `Exam` tasks to surface due cards, weak topics, recall accuracy, and a clear readiness indicator.

### 4. Insights, Reflection & Experience
- **Study Sessions & Balance** — Log sessions manually or from Focus Mode, spot neglected subjects, and review weekly study balance.
- **Learning Intelligence & Topic Mastery (`mastery-v1`)** — Dedicated `/learning-intelligence` workspace with connected topic hierarchies, grouped concept chips, semi-circular retention coverage arc, explainable dimension breakdowns, confidence-vs-practice mismatch alerts, 30-day mastery trends, and grounded knowledge-gap recommendations.
- **Behavioral Analytics** — 28-day study consistency heatmap, strictly linked planned-vs-actual block completion, and historical effort-estimation accuracy (activates after 5+ comparable completed tasks).
- **Weekly Academic Review & Milestones** — Monday–Sunday progress digest, optional private reflections, centralized recommendations, smart deduplicated notifications, and **48 evidence-based milestones**.
- **Botanical Academic Design System & Live Sync** — Built in Light, Dark, and System modes with anti-flash theme boot, theme-reactive Chart.js visualizations, responsive fluid layouts across `320px`–`3840px`, **change-only cross-tab & cross-device real-time sync** (`GET /api/sync/state` + `BroadcastChannel`), **TOTP 2FA** (lazy-loaded QR setup + hashed recovery codes), **HTML5 Canvas profile photo editor** (pixel-level filters, brightness/contrast/saturation/warmth, rotate, flip, crop), and **Resend transactional emails** (proxy-safe email verification & password reset).

---

## How the Smart Engines Work

Every recommendation in StudyPilot comes from transparent, auditable rules in [`app/Services/`](app/Services):

| Engine | Service Class | Inputs Used | Plain-English Output |
| :--- | :--- | :--- | :--- |
| **Task Risk** | `TaskRiskService` | Due date, difficulty, progress %, status | `Overdue`, `Critical`, `Needs Attention`, or `Safe` + clear reason |
| **Study Load Priority** | `StudyLoadService` | Urgency, priority, difficulty, progress, subject difficulty | Ranked priority score (`0–130 pts`) + suggested next action |
| **Subject Health** | `SubjectHealthService` | Overdue tasks, average progress, 7-day study time, reviewer confidence | `Healthy`, `Needs Focus`, `At Risk`, or `Insufficient Data` |
| **Academic Risk Meter** | `AcademicRiskService` | Overdue work, 7-day deadlines, hard tasks, ignored subjects, weak topics | `Low`, `Moderate`, `High`, or `Critical Week` risk level |
| **Workload Forecast** | `WorkloadForecastService` | Active tasks, due flashcards, weekly availability & exceptions | Usable capacity vs. required hours + deadline shortfall warnings |
| **Adaptive Scheduler** | `AdaptiveSchedulerService` | Forecast demand, locked blocks, availability windows, preferences | Explainable study blocks (`greedy-v1`) + stale-plan guard |
| **Smart Recovery** | `MissedBlockDetectionService`, `RecoveryAssessmentService`, `RecoverySchedulingService` | Elapsed blocks, logged sessions, true remaining effort, availability, locked blocks | 6 calm recovery statuses, 4 distinct strategy previews, transactional approval & live outcomes |
| **Spaced Repetition** | `SpacedRepetitionService` | Recall rating (`Again`, `Hard`, `Good`, `Easy`), learning step, interval | Next review timestamp (`1m`/`10m` steps, `1–90d` interval ladder) |
| **Topic Mastery** | `TopicMasteryService` | Scheduled & practice recall events, consistency, SRS maturity, recency | `mastery-v1` score (`0–100` or `Insufficient Data`) + separate confidence divergence |
| **Knowledge Gaps** | `KnowledgeGapService` | Topic mastery, relearning/overdue cards, upcoming exams, available resources | 6-state gap labels + 5-part grounded recommendations merged into `RecommendationService` |
| **What-If Simulator** | `ScenarioSimulationService` | Snapshot copy + hypothetical task, deadline, or capacity edits | Side-by-side baseline vs. simulated feasibility delta |

<details>
<summary><strong>View the Priority Score Breakdown (max 130 pts)</strong></summary>

- **Deadline urgency:** Overdue `+60` · Due today `+50` · Due tomorrow `+40` · Within 3 days `+30` · Within 7 days `+15`
- **Task priority:** High `+20` · Medium `+10`
- **Task difficulty:** Hard `+20` · Moderate `+10`
- **Low progress penalty:** Below 30% `+20` · Between 30% and 60% `+10`
- **Subject difficulty:** Hard subject `+10`

</details>

---

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Backend** | Laravel 13 (`^13.17`), PHP `^8.3` (verified on PHP 8.4), Laravel Sanctum `^4.5`, Eloquent ORM |
| **Frontend** | Vue 3 (`<script setup>` Composition API), Pinia `^3.0`, Vue Router `^4.6`, Axios `^1.23` |
| **Styling & Visuals** | Tailwind CSS v4 (`@tailwindcss/vite`), Chart.js `^4.6` (`vue-chartjs`), Lucide Icons, Vite `^8.0` |
| **Database** | MySQL 8.4 / TiDB Cloud (24 migrations, strict ownership scoping & foreign-key integrity) |
| **Quality & CI** | PHPUnit 12 (67 tests / 773 assertions on MySQL 8.4 & SQLite), Laravel Pint, GitHub Actions CI |

---

## Performance Benchmarks

Measured on an isolated local **MySQL 8.4** database (`studypilot_test`) against the **Large History** fixture (active student workspace + 300 flashcards + 1,200 reviews + 120 study sessions):

| Endpoint | Before (Warm) | After (Warm) | SQL Queries | Optimization |
| :--- | :---: | :---: | :---: | :--- |
| `GET /api/dashboard` | `172.4 ms` | **`15.2 ms`** | `31 → 1` | Shared subject/topic queries + version-keyed server cache |
| `GET /api/analytics` | `180.8 ms` | **`14.0 ms`** | `13 → 1` | Flat `toBase()` join + `O(N)` weekly bucketing + version-keyed cache |
| `GET /api/weekly-review` | `84.1 ms` | **`15.1 ms`** | `19 → 1` | Conditional milestone check + version-keyed cache |
| `POST /api/reviews/sessions/{id}/submit` | `64.0–119.4 ms` | **`21.5–23.5 ms`** | `20 → 11` | Removed double session fetch + deferred daily mastery snapshots to `/complete` |
| `GET /api/sync/state` | — | **`~12 ms`** | `1` | Single-query per-domain stamp check powering change-only live sync |

- **Frontend bundle:** Lazy-loaded routes + dynamic `qrcode` import cut `SettingsPage` from `23.87 kB` → **`15.05 kB` gzip (`-37%`)**; Apache `mod_deflate` + 1-year `immutable` caching enabled for Vite hashed assets in Docker.
- **Scalable list views:** Backward-compatible `Load more` pagination on Tasks, Study Sessions, and Flashcards keeps multi-semester history fast without dropping aggregate weekly totals.

---

## Project Structure

```text
StudyPilot/
├── app/
│   ├── Console/Commands/       # Scheduled maintenance (e.g., demo:prune)
│   ├── Http/
│   │   ├── Controllers/Api/    # REST API controllers (130 routes)
│   │   ├── Middleware/         # Global enforced CSP & SecurityHeaders
│   │   └── Requests/           # Laravel Form Requests for strict validation
│   ├── Models/                 # Eloquent models & user-scoped relationships
│   └── Services/               # 27 deterministic domain, sync & intelligence services
├── database/
│   ├── factories/              # Model factories for testing
│   ├── migrations/             # 24 MySQL-compatible schema migrations
│   └── seeders/                # Idempotent demo dataset seeder
├── resources/js/
│   ├── components/             # Reusable UI, layout, charts, topic & mastery components
│   ├── composables/            # Theme, focus timer, and shared reactive logic
│   ├── layouts/                # App shell & auth layouts
│   ├── pages/                  # 22 lazy-loaded Vue 3 pages
│   ├── router/                 # Route guards + stale-chunk recovery
│   └── stores/                 # Pinia stores (auth, dashboard, tasks, etc.)
├── routes/
│   ├── api.php                 # Versionless first-party API endpoints
│   └── web.php                 # SPA catch-all entry route
├── tests/                      # Unit & Feature PHPUnit suites (MySQL)
├── docs/                       # Architecture, algorithm, security & QA docs
└── .github/workflows/ci.yml    # Automated lint, audit, test & build pipeline
```

---

## Quick Start

### Prerequisites
- **PHP 8.3+** (tested on PHP 8.4) and **Composer**
- **Node.js 20+** and **NPM**
- **MySQL 8.0+** (or **Laragon** on Windows)

### 1. Clone and install dependencies

```bash
git clone https://github.com/neilwaynecruz/StudyPilot.git
cd StudyPilot
composer install
npm install
```

### 2. Configure your environment

```bash
cp .env.example .env
php artisan key:generate
```

Update your MySQL credentials in `.env`:

```env
APP_NAME=StudyPilot
APP_URL=http://127.0.0.1:8000
APP_TIMEZONE=Asia/Manila

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=studypilot
DB_USERNAME=root
DB_PASSWORD=
```

### 3. Create the MySQL database, migrate, and seed

Create an empty `studypilot` database in MySQL (for example via phpMyAdmin, HeidiSQL, or `mysql -u root -e "CREATE DATABASE IF NOT EXISTS studypilot;"`), then run:

```bash
php artisan migrate --seed
```

### 4. Run the app

For **development** (hot reload):

```bash
# Terminal 1 — Laravel API & SPA host
php artisan serve

# Terminal 2 — Vite frontend dev server
npm run dev
```

Or build once for a **production-style local run**:

```bash
npm run build
php artisan serve
```

Open **http://127.0.0.1:8000** in your browser.

---

## Trying the Demo

StudyPilot supports two safe ways to explore a pre-populated academic workspace:

| Mode | How to Access | Best For |
| :--- | :--- | :--- |
| **Isolated Interactive Demo** *(Recommended)* | Click **Try isolated interactive demo** on `/login` (`POST /api/demo/start`) | Portfolio reviewers & public demos — spins up a private 24-hour workspace (`@studypilot.local`) that never leaks between visitors and auto-cleans via `php artisan demo:prune`. |
| **Local Dev Seeded Account** | Email: `demo@studypilot.test`<br>Password: `password123` | Local development only — seeded by `php artisan db:seed` (`DemoDataSeeder`). Do not enable in public production. |

---

## Testing & Verification

Run the automated test suite against a disposable MySQL test database (for example `studypilot_test`):

```bash
# Run all PHPUnit unit & feature tests
php artisan test

# Check PHP code style with Laravel Pint
php vendor/bin/pint --test

# Build production frontend assets
npm run build
```

> **Verified baseline:** **67 passing tests (773 assertions)** on both MySQL 8.4 and SQLite, **130 API routes**, **24 migrations**, clean Laravel Pint check, zero Composer/NPM production advisories, enforced `Content-Security-Policy`, and production Vite bundle (`app` entry ~74.2 kB gzip, lazy `SettingsPage` ~15.1 kB gzip, `useLiveSync` ~1.1 kB gzip, Chart.js chunk ~70.3 kB gzip).

---

## Security & Privacy Highlights

- **Strict User Isolation:** Every subject, task, subtask, reviewer, flashcard, study block, reflection, sync stamp, and analytics query is scoped to the authenticated student on the backend.
- **Enforced Security Headers:** Applies enforced `Content-Security-Policy` (`object-src 'none'`, `frame-ancestors 'self'`), `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, and HTTPS-only `HSTS`.
- **Account Security & Email Verification:** TOTP Authenticator App 2FA with encrypted secrets and 8 hashed recovery codes, 7-day Sanctum token expiration, proxy-safe relative signed verification URLs, and Resend transactional password reset & verification emails.
- **Self-Service Data Control:** Students can export their entire academic dataset as JSON (`GET /api/account/export`) or permanently delete their account with password confirmation (`DELETE /api/account`). Expired 24h demo workspaces prune automatically via `demo:prune` and opportunistically on `/api/demo/start`.
- **Automated CI:** [`.github/workflows/ci.yml`](.github/workflows/ci.yml) runs Composer/NPM audits, Laravel Pint, PHPUnit tests, and Vite production builds on push and pull requests.

---

## Documentation

Want to explore the engineering decisions, math, or deployment checklist in detail?

| Category | Documents |
| :--- | :--- |
| **Overview & Guide** | [Case Study](CASE_STUDY.md) · [User Guide](docs/USER_GUIDE.md) · [System Architecture](docs/ARCHITECTURE.md) · [Product Experience](docs/PRODUCT_EXPERIENCE.md) |
| **Design & Brand** | [Design System](docs/DESIGN_SYSTEM.md) · [Brand Identity](docs/BRAND_IDENTITY.md) · [Brand Showcase](docs/brand/index.html) · [UX Writing Guide](docs/UX_WRITING_GUIDE.md) |
| **Smart Engines & Algorithms** | [Smart Algorithms](docs/SMART_ALGORITHMS.md) · [Planning Architecture](docs/PLANNING_ARCHITECTURE.md) · [Scheduling (`greedy-v1`)](docs/SCHEDULING_ALGORITHM.md) · [Workload Forecasting](docs/WORKLOAD_FORECASTING.md) · [Scenario Simulation](docs/SCENARIO_SIMULATION.md) · [Recovery Architecture](docs/RECOVERY_ARCHITECTURE.md) · [Missed Study Detection](docs/MISSED_STUDY_DETECTION.md) · [Recovery Assessment](docs/RECOVERY_ASSESSMENT.md) · [Recovery Scheduling](docs/RECOVERY_SCHEDULING_ALGORITHM.md) · [Recovery Strategies](docs/RECOVERY_STRATEGIES.md) · [Recovery Approval](docs/RECOVERY_APPROVAL_WORKFLOW.md) · [Recovery Security](docs/RECOVERY_SECURITY.md) · [Recovery User Guide](docs/RECOVERY_USER_GUIDE.md) |
| **Learning & Analytics** | [Learning Intelligence](docs/LEARNING_INTELLIGENCE_ARCHITECTURE.md) · [Topic Mastery (`mastery-v1`)](docs/TOPIC_MASTERY_ALGORITHM.md) · [Learning Evidence](docs/LEARNING_EVIDENCE.md) · [Knowledge Gaps](docs/KNOWLEDGE_GAP_DETECTION.md) · [Learning Recommendations](docs/LEARNING_RECOMMENDATIONS.md) · [Learning Architecture](docs/LEARNING_ARCHITECTURE.md) · [Spaced Repetition (`interval-v1`)](docs/SPACED_REPETITION_ALGORITHM.md) · [Exam Preparation](docs/EXAM_PREPARATION.md) · [Behavioral Analytics](docs/BEHAVIORAL_ANALYTICS.md) · [Weekly Review](docs/WEEKLY_REVIEW.md) · [Milestone Catalog](docs/MILESTONE_CATALOG.md) |
| **Security, QA & Deployment** | [Security Audit](docs/SECURITY_AUDIT.md) · [Production Readiness](docs/PRODUCTION_READINESS.md) · [Deployment Guide](docs/DEPLOYMENT_GUIDE.md) · [Backup & Recovery](docs/BACKUP_AND_RECOVERY.md) · [Privacy & Data](docs/PRIVACY_AND_DATA.md) · [Accessibility Report](docs/ACCESSIBILITY_REPORT.md) · [Performance Report](docs/PERFORMANCE_REPORT.md) · [Test Report](docs/TEST_REPORT.md) |

---

## Current Scope & Planned Enhancements

StudyPilot is feature-complete for solo student academic productivity and decision support. Future v2 enhancements tracked in the [Development Roadmap](docs/DEVELOPMENT_ROADMAP.md):

- Migrating first-party SPA auth from Sanctum bearer tokens to `HttpOnly` cookie sessions
- Moving profile photo storage to S3 / Cloudflare R2 object storage for multi-instance scale
- Exportable weekly PDF study summaries and `.ics` calendar feed export

---

<div align="center">
  <sub>Built by <a href="https://github.com/neilwaynecruz">Neil Wayne Cruz</a> · Personal Full-Stack Portfolio Project</sub>
</div>
