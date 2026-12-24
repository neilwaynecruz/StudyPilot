# StudyPilot — Test & Verification Report (Phase 4)

## 1. Test Environment
- **OS:** Windows (Laragon)
- **PHP / Framework:** PHP 8.4.14, Laravel 13, PHPUnit 12.5
- **Databases tested:**
  - **MySQL 8.4.3** (`studypilot_test`, dedicated disposable database — `studypilot` dev DB untouched)
  - **SQLite `:memory:`** (default `phpunit.xml` configuration)
- **Timezone:** `Asia/Manila` (`config/app.php`)

## 2. Automated Test Suite Results
Command executed against real **MySQL 8.4** (`studypilot_test`):
```powershell
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='studypilot_test'; php artisan test --no-ansi
```
Result: **`passed — 15 tests, 88 assertions, 3.71s`**

### Unit Tests (`tests/Unit/SmartServicesTest.php`)
- Study Load exact boundary points (`overdue +60`, `today +50`, `tomorrow +40`, `<=3d +30`, `<=7d +15`, progress `<30 / 30 / 60 / 61`, max `130`, completed excluded, remaining-effort cap) — **PASS**
- Deterministic tie-breaking (`due_date ASC`, `remaining_hours DESC`, `priority DESC`, `id ASC`) — **PASS**
- `SubjectHealthService` `Insufficient Data` when empty vs `At Risk` with overdue + weak topic — **PASS**
- `TaskRiskService` all 4 levels + completed overdue task returns `Safe` (score `0`) — **PASS**
- `NotificationService` idempotency + auto-resolution of cleared overdue alerts — **PASS**
- `AchievementService` idempotency + `AcademicRiskService` `Low Risk` + `StudyPlanService` empty when caught up — **PASS**

### Feature Tests (`tests/Feature/StudyPilotApiTest.php`)
- Register, duplicate email rejection, dashboard, empty-user analytics zero-denominator check, logout — **PASS**
- Invalid login rejection + password change revoking other active Sanctum tokens — **PASS**
- Full user data isolation (subjects, tasks, reviewers, subtasks, cross-user FK association on tasks & study sessions) — **PASS**
- `StudySession` cross-subject mismatch (`task_id` from another subject) & future date rejection — **PASS**
- `Task` rejects manual `'Overdue'` status, completes to `100%`, reopens deriving `50%` from subtasks and clearing `completed_at` — **PASS**
- Study Load API scoring (`110 pts`), Weak Topic detection, Study Plan, Academic Risk endpoints — **PASS**
- Unauthenticated access returns `401` on protected endpoints — **PASS**

## 3. Additional Verification Commands
- `php artisan db:seed --no-ansi` (MySQL `studypilot`): `Demo student data already exists — skipping reset.` (**PASS** — idempotent)
- `php vendor/bin/pint --test --no-ansi`: formatted modified PHP files cleanly (**PASS** — see command log)
- `composer audit --no-interaction`: `No security vulnerability advisories found.` (**PASS**)
- `npm run build`: succeeded in `1.56s`, zero Vite chunk warnings (main bundle reduced from `551.56 kB` to `187.44 kB`).

## 4. Untested Areas & Manual Browser Checklist
Playwright / headless browser E2E automation was **not run** in this environment. Manually verify in a browser at `360px`, `768px`, `1280px`:
1. Register → add subject → add task → complete task → confirm Dashboard KPIs update.
2. Login as demo (`demo@studypilot.test` / `password123`) → add weak reviewer → confirm Weak Topics banner & Study Plan update.
3. Focus Mode → start timer → switch tab / refresh page → confirm timer resumes accurately → save session → verify Study Sessions & Analytics.
4. Timeline & Monthly Calendar → verify today highlight between 12 AM–8 AM (`Asia/Manila`).
5. Notifications dropdown → mark read / mark all read → confirm unread badge clears.
6. Settings → update weekly study goal → refresh → confirm Dashboard goal bar updates.
7. Access `/dashboard` while signed out → verify redirect to `/login`.
