# StudyPilot — System Audit Report (Phase 4)

## 1. Audit Scope
Project: `C:\laragon\www\StudyPilot` (Laravel 13 + Sanctum v4 + Vue 3 + Tailwind CSS v4 + Vite 8 + Chart.js + MySQL 8.4.3).
Reviewed: `config/`, `routes/`, `app/Models/`, `app/Services/`, `app/Http/Controllers/Api/`, `database/migrations/`, `database/seeders/`, `resources/js/`, `tests/`, `composer.json`, `package.json`, `.env.example`.

## 2. Environment & Baseline
- **Git status:** Not a Git repository (`fatal: not a git repository`). No automated Git checkpoint created.
- **Database:** MySQL 8.4.3 running on `127.0.0.1:3306` (`studypilot`). All 11 migrations `[1] Ran`. SQLite fallback file `database/database.sqlite` preserved untouched with matching row counts (`users: 1`, `subjects: 5`, `tasks: 12`, `task_subtasks: 20`, `reviewers: 7`, `study_sessions: 16`, `notifications: 9`, `achievements: 4`).
- **Baseline tests:** `6 passed, 37 assertions (1.16s)` (SQLite `:memory:` default).
- **Composer audit:** `No security vulnerability advisories found.`
- **Pint baseline:** 4 minor style warnings (`ReviewerController.php`, `Task.php`, `SubjectHealthService.php`, `DatabaseSeeder.php`).
- **Baseline build:** Single `551.56 kB` (`179.48 kB` gzip) JS chunk with Vite >500 kB warning.

## 3. Findings & Resolutions

| # | Severity | Area | Finding | Fix Applied | Status |
| --- | --- | --- | --- | --- | --- |
| 1 | **High** | Data Integrity (`StudySessionController`) | `task_id` and `reviewer_id` validated only by `user_id`, not `subject_id` — crafted API request could attach a task/reviewer from a different subject, and future `session_date` was allowed. | Scoped validation to `(user_id, subject_id)`, added `before_or_equal:today`, wrapped `store()` in `DB::transaction()`. | Fixed & retested |
| 2 | **High** | State Consistency (`TaskController`) | `validateTask()` accepted `'Overdue'` as a persisted status, risking stale permanent overdue rows. Reopening a completed task always hardcoded `75%` even when subtasks existed. | Restricted persisted status to `Pending`/`In Progress`/`Completed` (`Overdue` always derived); reopening derives progress from subtasks when present. | Fixed & retested |
| 3 | **High** | Timezone (`config/app.php`, `TimelinePage.vue`) | Backend defaulted to `'UTC'` and calendar `isToday` used `new Date().toISOString().slice(0,10)`, drifting by 8h in `Asia/Manila` (12 AM–8 AM). | Set `timezone` to `env('APP_TIMEZONE', 'Asia/Manila')` (and `.env.example`); replaced `toISOString()` with `todayIso()`. | Fixed & retested |
| 4 | **High** | Focus Mode (`FocusModePage.vue`) | Interval-only countdown (`remainingSeconds -= 1`) drifted in background tabs and lost state on refresh; stopwatch allowed saving `0`-minute sessions. | Switched to timestamp-based elapsed calculation (`Date.now() - startedAtMs`), persisted active timer state in `localStorage`, blocked `<60s` stopwatch saves, added double-click guard. | Fixed & built |
| 5 | **Medium** | Security (`config/sanctum.php`, `AuthController`) | Sanctum token `'expiration' => null` (never expires). Password change left other active tokens valid. | Set `'expiration' => env('SANCTUM_EXPIRATION', 10080)` (7 days); `updatePassword()` revokes all other tokens while keeping the current session. | Fixed & retested |
| 6 | **Medium** | Smart Logic (`SubjectHealthService`) | Empty subject (0 tasks, 0 reviewers, 0 sessions) returned `100% Healthy`. | Returns `score: null`, `label: 'Insufficient Data'`; sorted after scored subjects; UI renders `—` cleanly across Dashboard, Subjects, Subject Details, and Analytics. | Fixed & retested |
| 7 | **Medium** | Smart Logic (`StudyLoadService`) | No deterministic tie-breaker; `max(20, ...)` could recommend a 20m block for a 6m remaining task. | Added tie-breaker (`priority_score DESC`, `due_date ASC`, `remaining_hours DESC`, `priority DESC`, `id ASC`); capped `suggested_minutes` to remaining effort and exposed `remaining_hours`. | Fixed & retested |
| 8 | **Medium** | Notifications (`NotificationService`, `TaskController`) | Stale unread `due-*`, `critical-*`, and `overdue-*` alerts stayed unread after completing tasks. | Auto-resolves (marks read) `due-{id}-*` and `critical-{id}-*` on task completion and `overdue-*` when zero overdue tasks remain. | Fixed & retested |
| 9 | **Medium** | Seeder Safety (`DatabaseSeeder`) | Unconditionally deleted demo student subjects/notifications/achievements on re-seed. | Guarded with `if ($student->subjects()->exists()) return;` for idempotent non-destructive seeding. | Fixed & retested |
| 10 | **Medium** | Performance (`DashboardService`, `router/index.js`) | `/api/dashboard` queried the full `subjects` graph 4× per request; Vue router eagerly bundled all 15 pages into `551 kB`. | Eager-loaded `$subjects` once and reused across `NotificationService`, `AcademicRiskService`, and `StudyPlanService`; converted routes to lazy `import()`, cutting main JS chunk to `187.44 kB`. | Fixed & built |
| 11 | **Low** | Accessibility (`ModalDialog.vue`) | Missing `role="dialog"`, `aria-modal="true"`, and `Escape` key handler. | Added ARIA attributes and `Escape` listener with unmount cleanup. | Fixed & built |
| 12 | **Low** | Code Style (Pint) | 4 files failed Laravel Pint style rules. | Formatted all modified PHP files; `pint --test` clean. | Fixed |

## 4. Remaining Concerns & Deferred Items
- **Browser E2E testing:** Playwright / live browser automation was not executed in this environment; manual checklist provided in `docs/TEST_REPORT.md`.
- **Demo account hardening for public deployment:** `demo@studypilot.test` uses a shared seeded account; add read-only mode or scheduled reset before exposing publicly.
- **Sanctum auth transport:** Currently Bearer token (`localStorage`); acceptable for API + Vite SPA + Postman portfolio testing. Optional future hardening: Sanctum stateful HttpOnly cookies.
- **`lucide-vue-next` deprecation warning:** npm notes `@lucide/vue` as replacement; deferred to avoid unnecessary icon churn during stabilization.
- **Git repository:** Initialize Git and push to GitHub before deployment.
- **Subject deletion:** Currently hard-deletes cascading tasks/reviewers/sessions (protected by confirmation dialog); archiving is deferred to a future phase.
