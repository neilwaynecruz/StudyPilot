# StudyPilot: Smart Student Productivity System

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="public/brand/studypilot-logo-dark.svg">
  <img alt="" src="public/brand/studypilot-logo-light.svg" width="240">
</picture>

[Brand guidelines](docs/BRAND_IDENTITY.md) · [Visual presentation](docs/brand/index.html)

A portfolio-grade full-stack student productivity web application built with **Laravel**, **Vue 3**, **Tailwind CSS**, **Chart.js**, and **MySQL**.

Instead of being just another to-do list, StudyPilot acts as an **academic command center** that uses transparent, rule-based analysis to answer:
- *What should I study first today?*
- *Which subject needs more attention?*
- *Which deadlines are becoming risky?*
- *Am I overloaded this week?*
- *Am I improving or falling behind?*

---

## Problem It Solves
Students juggle assignments, quizzes, exams, projects, reviewers, and study hours across multiple subjects. Standard task managers treat every task equally — leaving students unsure what matters most when deadlines collide. StudyPilot prioritizes coursework automatically using deadline urgency, difficulty, subject weight, progress, and study behavior.

---

## Key Features
- **Authentication & Security** — Sanctum token authentication (register, login, logout, profile update, password change) with strict per-user data scoping.
- **Academic Command Center Dashboard** — KPI cards, Academic Risk Meter, Today's Priority Queue, Subject Health overview, weekly study time & task status charts, upcoming deadlines, and smart alerts.
- **Subject Management** — Full CRUD with instructor, schedule, difficulty, semester, color tag, related tasks/reviewers/sessions, and **Subject Health Score**.
- **Task & Deadline Tracker** — Full CRUD, subtasks checklist, progress slider, search, filters (subject, status, priority, due date), sorting (study load, risk, deadline, priority), and **Task Risk Level**.
- **Reviewer Organizer** — Subject-linked study notes, tags, 4-level confidence rating, mark-as-reviewed tracking, validated file attachments, and **Weak Topic Detection**.
- **Study Session Tracker** — Manual logging & live Focus Mode timer integration with **Study Time Balance** insights.
- **Today's Study Plan Generator** — Automatically builds ordered study blocks combining top priority tasks, weak topics, and upcoming deadlines.
- **Calendar & Deadline Timeline** — Toggle between risk-grouped Timeline and Monthly Calendar views (with scheduled study block overlay).
- **Analytics & Achievements** — 6-week study trends, overdue trends, tasks by subject, hours per subject, health scores, planning execution, recall & retention metrics, and subtle milestone badges.
- **Distraction-Free Focus Mode** — Pomodoro countdown & stopwatch tied to any task, reviewer, or scheduled study block with live subtask checklist and refresh recovery.
- **Flashcards, Active Recall & Spaced Repetition (Phase 6B)** — Subject-scoped decks, reviewer-linked cards, calm active recall practice (`scheduled`, `free`, and `exam` modes), deterministic `interval-v1` scheduling with idempotency & optimistic concurrency, and self-rated retention analytics.
- **Exam Preparation Workspace (Phase 6B)** — Topic coverage checklists linked 1:1 to authoritative `Exam` tasks, linked reviewers/decks, due backlog tracking, and remaining available prep time before the deadline.
- **Security, Privacy & Isolated Demo (Phase 7)** — Per-visitor ephemeral 24-hour demo workspaces (`POST /api/demo/start` + `demo:prune`), global security headers (`SecurityHeaders`), self-service JSON export (`GET /api/account/export`), password-confirmed account deletion (`DELETE /api/account`), and GitHub Actions CI (`.github/workflows/ci.yml`).
- **What-If Scenario Simulator, Behavioral Analytics & Weekly Review (Phase 6C)** — Stateless non-mutating workload simulations comparing baseline vs hypothetical tasks/deadlines/capacity, observable study consistency & 28-day heatmap, strictly linked planned-vs-actual time, median effort-estimation insights (`min 5` comparable tasks), Monday–Sunday weekly reviews with optional private reflections, and centralized evidence-based recommendations.

---

## Smart Rule-Based Features
All smart insights use **transparent, explainable rules** (no black-box ML):

| Engine | Logic |
| --- | --- |
| **Task Risk Level** | Classifies tasks into `Overdue`, `Critical`, `Needs Attention`, or `Safe` using due date, difficulty, priority, and progress — with a plain-English reason. |
| **Study Load Analysis** | `+60` overdue · `+50` due today · `+40` due tomorrow · `+30` ≤3d · `+15` ≤7d · `+20/+10` high/med priority · `+20/+10` hard/mod difficulty · `+20/+10` progress `<30%` / `30–60%` · `+10` hard subject. |
| **Subject Health Score** | 0–100% score (`Healthy`, `Needs Focus`, `At Risk`) factoring overdue tasks, avg progress, upcoming deadlines, weekly study time, and weak reviewer topics. |
| **Weak Topic Detection** | Automatically surfaces reviewers rated *"I do not understand yet"* or *"I understand a little"*. |
| **Study Time Balance** | Tracks weekly hours, daily average, most-studied subject, and flags active subjects with zero study time this week. |
| **Academic Risk Meter** | Weekly risk score (`Low Risk`, `Moderate Risk`, `High Risk`, `Critical Week`) combining overdue items, deadlines within 7 days, hard tasks, low progress, neglected subjects, and weak topics before quizzes/exams. |

---

## Tech Stack
- **Frontend:** Vue 3 (Composition API), Vite, Tailwind CSS v4, Pinia, Vue Router, Axios, Chart.js (`vue-chartjs`), Lucide Icons
- **Backend:** Laravel 13, Laravel Sanctum, Eloquent ORM, Service Layer (`app/Services/`), Form validation
- **Database:** MySQL (primary) / SQLite supported out of the box for rapid local testing

---

## Installation & Setup

### 1. Clone & install dependencies
```bash
git clone <your-repo-url> StudyPilot
cd StudyPilot
composer install
npm install
```

### 2. Configure environment
Copy `.env.example` to `.env` and generate the app key:
```bash
cp .env.example .env
php artisan key:generate
```

For **MySQL** (e.g., Laragon / XAMPP / local MySQL 8+):
```env
APP_TIMEZONE=Asia/Manila
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=studypilot
DB_USERNAME=root
DB_PASSWORD=
```
Create the `studypilot` database first, then run migrations and seed demo data:
```bash
php artisan migrate --seed
```

### 3. Run the application
```bash
# Terminal 1 (Laravel API + SPA server)
php artisan serve

# Terminal 2 (Vite dev server)
npm run dev
```
Or build for production once and serve directly from Laravel:
```bash
npm run build
php artisan serve
```

### 4. Run automated tests
```bash
php artisan test
```

---

## Demo Account
| Field | Value |
| --- | --- |
| **Email** | `demo@studypilot.test` |
| **Password** | `password123` |

---

## Technical Documentation (Phases 4–6A)
- [Planning Architecture](./docs/PLANNING_ARCHITECTURE.md)
- [Scheduling Algorithm](./docs/SCHEDULING_ALGORITHM.md)
- [Workload Forecasting](./docs/WORKLOAD_FORECASTING.md)
- [Design System](./docs/DESIGN_SYSTEM.md)
- [UI/UX Audit](./docs/UI_UX_AUDIT.md)
- [Browser Test Report](./docs/BROWSER_TEST_REPORT.md)
- [System Audit Report](./docs/SYSTEM_AUDIT.md)
- [Smart Algorithms Reference](./docs/SMART_ALGORITHMS.md)
- [Test & Verification Report](./docs/TEST_REPORT.md)
- [Architecture Overview](./docs/ARCHITECTURE.md)
- [Development Roadmap](./docs/DEVELOPMENT_ROADMAP.md)

## Screenshots
> Add screenshots here after deploying or running locally:
- `docs/screenshots/landing.png` — Landing Page & Live Preview
- `docs/screenshots/dashboard.png` — Academic Command Center
- `docs/screenshots/study-plan.png` — Study Plan & Load Analysis
- `docs/screenshots/focus-mode.png` — Distraction-Free Focus Mode
- `docs/screenshots/analytics.png` — Academic Analytics

---

## Portfolio Case Study
See [CASE_STUDY.md](./CASE_STUDY.md) for the complete 14-section case study write-up ready for your portfolio website.

---

## Future Improvements
- Email / push notification digests for upcoming exams
- Drag-and-drop rescheduling on the Monthly Calendar view
- Exportable weekly PDF progress reports
- Spaced-repetition review schedule for weak topics
- Optional dark mode theme toggle

## Student progress and milestones

StudyPilot includes a personal dashboard, optional setup checklist, weekly study goals, and [48 evidence-based milestones](docs/MILESTONE_CATALOG.md). See the [Phase 7.5 report](docs/PHASE_75_REPORT.md) for what changed and what was verified.
