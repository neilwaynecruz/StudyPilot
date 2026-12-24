# StudyPilot — Test & Verification Report (Phase 4–6A)

## 1. Test Environment
- **OS:** Windows (Laragon)
- **PHP / Framework:** PHP 8.4.14, Laravel 13, PHPUnit 12.5
- **Databases tested:**
  - **MySQL 8.4.3** (`studypilot_test`, dedicated disposable database — `studypilot` dev DB untouched)
  - **SQLite `:memory:`** (default `phpunit.xml` configuration)
- **Timezone:** `Asia/Manila` (`config/app.php`)

## 2. Automated Test Suite Results (Phase 8 — Botanical Academic Release Candidate)
Command executed against real **MySQL 8.4** (`studypilot_test`):
```powershell
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='studypilot_test'; php artisan test --no-ansi
```
Result: **`passed — 38 tests, 367 assertions, 11.93s`**

### Unit Tests (`tests/Unit/SmartServicesTest.php` & `tests/Unit/SpacedRepetitionServiceTest.php`)
- `SpacedRepetitionService` (`interval-v1`): `new/learning/review/relearning` × `again/hard/good/easy`, graduation at midnight, lapse increment, `1–90d` caps, late-review anchoring to `today` — **PASS**
- Study Load exact boundary points (`overdue +60`, `today +50`, `tomorrow +40`, `<=3d +30`, `<=7d +15`, progress `<30 / 30 / 60 / 61`, max `130`, completed excluded, remaining-effort cap) — **PASS**
- Deterministic tie-breaking (`due_date ASC`, `remaining_hours DESC`, `priority DESC`, `id ASC`) — **PASS**
- `SubjectHealthService` `Insufficient Data` when empty vs `At Risk` with overdue + weak topic — **PASS**
- `TaskRiskService` all 4 levels + completed overdue task returns `Safe` (score `0`) — **PASS**
- `NotificationService` idempotency + auto-resolution of cleared overdue alerts — **PASS**
- `AchievementService` idempotency + `AcademicRiskService` `Low Risk` + `StudyPlanService` empty when caught up — **PASS**

### Feature Tests (`tests/Feature/StudyPilotApiTest.php` & `tests/Feature/PlanningPhase6ATest.php`)
- Register, duplicate email rejection, dashboard, empty-user analytics zero-denominator check, logout — **PASS**
- Invalid login rejection + password change revoking other active Sanctum tokens — **PASS**
- Full user data isolation (subjects, tasks, reviewers, subtasks, cross-user FK association on tasks & study sessions) — **PASS**
- `StudySession` cross-subject mismatch (`task_id` from another subject) & future date rejection — **PASS**
- `Task` rejects manual `'Overdue'` status, completes to `100%`, reopens deriving `50%` from subtasks and clearing `completed_at` — **PASS**
- Study Load API scoring (`110 pts`), Weak Topic detection, Study Plan, Academic Risk endpoints — **PASS**
- Unauthenticated access returns `401` on protected endpoints — **PASS**
- **Phase 6A (`PlanningPhase6ATest`):**
  - Availability overlap rejection (`422`) and date-specific exception overrides — **PASS**
  - Workload forecast: zero capacity (`null` utilization), missing estimates, uncapped overload (`>100%`), deadline shortfalls — **PASS**
  - Adaptive scheduler (`greedy-v1`): hard constraints, locked-block preservation, overdue recovery tagging, idempotent accept, `409 Conflict` on stale SHA-256 fingerprint — **PASS**
  - Subject archiving/restoration: cancels future scheduled blocks while preserving historical tasks, reviewers, and sessions — **PASS**
  - Focus Mode `study_block_id` link completes block without marking academic task completed; cross-user block isolation — **PASS**
- **Phase 6B (`LearningPhase6BTest`):**
  - Deck/card CRUD, cross-subject reviewer rejection (`422`), deck archive/restore preserving cards & history — **PASS**
  - Idempotent review submission, `409 Conflict` stale `expected_version`, free-practice schedule isolation, analytics `Insufficient data` threshold — **PASS**
  - Exam preparation coverage/flashcard/backlog indicators & adaptive planner scheduling independent `review` blocks — **PASS**
  - Cross-user flashcard, deck, and exam preparation isolation (`404`) — **PASS**
- **Phase 6C (`DecisionSupportPhase6CTest`):**
  - What-if scenario simulation: non-mutation check, zero-capacity `null` utilization, overload delta, cross-user `task_overrides` rejection (`422`) — **PASS**
  - Scheduler SHA-256 fingerprint detects due-card `[id, version]` changes even with unchanged total due count — **PASS**
  - Behavioral analytics: `min 5` comparable tasks median effort ratio (`1.25×` without overwriting `estimated_hours`), on-time completion, planned-vs-actual strictly linked cohort — **PASS**
  - Weekly review reflection upsert uniqueness, cross-user privacy isolation, empty-user recommendations — **PASS**
- **Phase 7 (`SecurityHardeningPhase7Test`):**
  - Security headers (`X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, `Permissions-Policy`, `Content-Security-Policy-Report-Only`) — **PASS**
  - Ephemeral `@studypilot.local` demo isolation (Demo A cannot access Demo B) & `demo:prune` preserving real/active accounts — **PASS**
  - Account export excludes password hashes/secrets & other users' reflections; delete requires `current_password` and cascades safely — **PASS**

## 3. Additional Verification Commands
- `composer audit --no-interaction`: `No security vulnerability advisories found.` (**PASS**)
- `npm audit --omit=dev`: `0` vulnerabilities (**PASS**)
- `php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan optimize:clear`: **PASS**
- MySQL backup-and-restore rehearsal (`mysqldump` → `studypilot_restore_test`): `1/5/12/9 === 1/5/12/9` (**PASS**)
- `php vendor/bin/pint --test --no-ansi`: **`passed`**
- `npm run build`: succeeded in `2.15s`, zero Vite chunk warnings (`app-Bx1RT8QW.js` `193.79 kB` / `72.33 kB` gzip; `BotanicalHorizon` `0.99 kB` gzip; `DashboardPage` `21.00 kB`; `FocusModePage` `14.27 kB`; Chart.js lazy chunk `203.78 kB` / `70.33 kB` gzip).
- Route count: `97` API routes (`php artisan route:list --path=api`).

## 4. Browser Verification Summary
See [BROWSER_TEST_REPORT.md](BROWSER_TEST_REPORT.md) for live Chromium QA results across Phase 5 and Phase 6A (including light/dark modes and `390×844` mobile layout).

## Phase 7.5 verification

The isolated full suite passed **38 tests and 354 assertions** on MySQL 8.4.3. The Phase 7 baseline was **33 tests and 264 assertions**. The five new cases cover silent historical awards, durable unlocks after recompletion and deletion, unique Focus saves, distinct qualifying days, previous goal targets, private Unicode reflections, account preferences, dashboard consistency, nested-subtask validation, and which reviews count.

Two loopback PHP workers evaluated the same eligible milestone concurrently. The responses contained one award between them. A separate QA workspace with 250 tasks and 250 flashcards returned all 250 active tasks in its dashboard totals and 25 cards on the requested page. Pint, the Vite production build, Composer audit, npm audit, migration status and route registration were checked locally. Existing GitHub CI was reviewed and was not triggered.
