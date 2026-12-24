# StudyPilot — What-If Scenario Simulation

Implemented in `app/Services/ScenarioSimulationService.php` and `app/Http/Controllers/Api/ScenarioController.php` (`POST /api/scenarios/simulate`).

## 1. Architecture & Non-Mutation Guarantee
Simulations are **stateless, side-effect-free, and strictly in-memory**:
1. Load an isolated baseline snapshot once using a shared `CarbonImmutable $now` (`AvailabilityService::windowsForPeriod`, `WorkloadForecastService::remainingMinutes`, active tasks, `ReviewQueueService` estimated review demand).
2. Apply validated overrides (`added_tasks`, `task_overrides`, `unavailable_dates`, `extra_daily_minutes`, `daily_study_limit_override`, `extra_review_minutes`) to an in-memory copy.
3. Evaluate both baseline and simulated snapshots using the exact same capacity, break-ratio, flexibility-reserve, and cumulative-deadline rules.
4. Return `baseline`, `simulated`, `delta`, and derived plain-language `recommendations` with **zero** DB writes.

## 2. Safeguards & Bounds
- Never creates tasks, alters deadlines, modifies availability, moves locked blocks, changes flashcard intervals, logs study sessions, or sends notifications.
- Cross-user `task_overrides.*.task_id` rejected via `Rule::exists('tasks', 'id')->where('user_id', $userId)`.
- Bounded inputs: `days` 1–14, max 10 hypothetical tasks, max 20 task overrides, max 14 unavailable dates, `extra_daily_minutes` `-360..360`, `extra_review_minutes` `0..600`.
- Zero usable capacity returns `classification: 'No Available Capacity'` and `utilization_percent: null`. Utilization is intentionally **uncapped** so overload (`>100%`) remains visible.
- `greedy-v1` remains documented as a heuristic planner, not a mathematically optimal solver.
