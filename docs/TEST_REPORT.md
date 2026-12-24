# StudyPilot — Test & Verification Report (Phase 4–6A)

## 1. Test Environment
- **OS:** Windows (Laragon)
- **PHP / Framework:** PHP 8.4.14, Laravel 13, PHPUnit 12.5
- **Databases tested:**
  - **MySQL 8.4.3** (`studypilot_test`, dedicated disposable database — `studypilot` dev DB untouched)
  - **SQLite `:memory:`** (default `phpunit.xml` configuration)
- **Timezone:** `Asia/Manila` (`config/app.php`)

## 2. Automated Test Suite Results (Phase 6B)
Command executed against real **MySQL 8.4** (`studypilot_test`):
```powershell
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='studypilot_test'; php artisan test --no-ansi
```
Result: **`passed — 27 tests, 203 assertions, 7.91s`**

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

## 3. Additional Verification Commands
- `php artisan db:seed --no-ansi` (MySQL `studypilot`): demo student data preserved (idempotent), 3 decks / 9 cards / 1 exam prep workspace seeded (**PASS**)
- `php vendor/bin/pint --test --no-ansi`: **`passed`**
- `composer audit --no-interaction`: `No security vulnerability advisories found.` (Phase 4 check — not re-run in 6B; no Composer dependencies changed)
- `npm run build`: succeeded in `2.20s`, zero Vite chunk warnings (`app-C0G9k_CE.js` `190.12 kB` / `70.91 kB` gzip; `FlashcardsPage` `27.25 kB` / `7.19 kB` gzip; `FlashcardPracticePage` `10.33 kB` / `3.62 kB` gzip; `ExamPrepPage` `10.84 kB` / `3.65 kB` gzip; Chart.js lazy chunk `203.78 kB` / `70.33 kB` gzip).
- Route count: `89` API routes (`php artisan route:list --path=api`).

## 4. Browser Verification Summary
See [BROWSER_TEST_REPORT.md](BROWSER_TEST_REPORT.md) for live Chromium QA results across Phase 5 and Phase 6A (including light/dark modes and `390×844` mobile layout).
