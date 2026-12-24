# StudyPilot — Smart Algorithms Reference

All smart features are **deterministic, rule-based, and explainable** (no machine learning or external AI APIs). Every calculation runs server-side in `app/Services/` as the single source of truth.

## 1. Task Risk Level (`TaskRiskService`)
Inputs: `status`, `due_date`, `progress` (0–100), `difficulty`, `priority`.

| Rule | Label | Score |
| --- | --- | --- |
| `status === 'Completed'` | `Safe` | `0` |
| `days < 0` | `Overdue` | `min(100, 90 + min(10, abs(days) * 2))` |
| `days <= 1` and (`Hard` or `High`) and `progress < 60` | `Critical` | `max(score, 78)` |
| `days === 0` and `progress < 100` | `Critical` | `max(score, 80)` |
| `days <= 3` and `progress < 50` | `Needs Attention` | `max(score, 52)` |
| Base score `>= 75` | `Critical` | `score` (0–95) |
| Base score `>= 45` | `Needs Attention` | `score` |
| Otherwise | `Safe` | `score` |

Base score starts at `10` with additive factors: deadline (`+45` today, `+36` tomorrow, `+24` ≤3d, `+12` ≤7d), difficulty (`+20` Hard, `+8` Moderate), priority (`+15` High, `+6` Medium), progress (`+20` `<30%`, `+12` `30–49%`, `+4` `50–79%`, `-10` `>=80%`). Output always includes a plain-English `risk_reason` built from the exact active factors.

## 2. Study Load Priority Score (`StudyLoadService`)
Excludes `Completed` tasks. Mutually exclusive buckets; **maximum raw score = 130 pts** (not a percentage).

| Category | Condition | Points |
| --- | --- | --- |
| Deadline | Overdue (`days < 0`) / Today (`0`) / Tomorrow (`1`) / ≤3d / ≤7d | `+60 / +50 / +40 / +30 / +15` |
| Priority | High / Medium | `+20 / +10` |
| Difficulty | Hard / Moderate | `+20 / +10` |
| Progress | `< 30%` / `30%–60%` (inclusive) / `> 60%` | `+20 / +10 / 0` |
| Subject Difficulty | Hard | `+10` |

**Example (max 130):** Overdue (`+60`) + High (`+20`) + Hard (`+20`) + `29%` (`+20`) + Hard subject (`+10`) = **130 pts**.

**Deterministic tie-breaking:** `priority_score DESC` → `due_date ASC` (null last) → `remaining_hours DESC` → `priority DESC` → `task_id ASC`.

**Suggested session length:** Uses `remaining_hours = estimated_hours * (1 - progress/100)`, capped so a suggested block never exceeds remaining estimated effort (max `60m`).

## 3. Subject Health Score (`SubjectHealthService`)
Returns an organizational indicator (`0–100`), **not** a grade prediction.

- If `total_tasks === 0 && reviewer_count === 0 && study_sessions.isEmpty()` → `score: null`, `label: 'Insufficient Data'`.
- Otherwise starts at `100`:
  - Overdue tasks: `-min(36, overdue * 18)`
  - Avg progress: `-round(((100 - avg_progress) / 100) * 22)`
  - Deadlines due ≤7d (`>=2` and `avg_progress < 70`): `-min(12, (count - 1) * 5)`
  - Zero study minutes this week with pending tasks: `-16` (Hard) / `-10` (other)
  - Weekly study bonus: `+6` (`>=120m`), `+3` (`>=60m`)
  - Weak reviewer topics: `-min(16, weak * 6)`
  - `100%` completion & `0` weak topics: floor at `92`
- Labels: `>=78` `Healthy` · `58–77` `Needs Focus` · `<58` `At Risk`.

## 4. Academic Risk Meter (`AcademicRiskService`)
Weekly workload risk (`0–100`):
- Overdue tasks: `+min(40, count * 20)`
- Deadlines within 7 days: `+min(24, count * 6)`
- Hard active tasks: `+min(18, count * 6)`
- Low-progress (`<30%`) tasks due ≤7d: `+min(15, count * 5)`
- Neglected active subjects (0m this week): `+min(18, neglected * 6 + neglected_hard * 4)`
- Weak topics in subjects with upcoming Quiz/Exam (≤7d): `+min(15, count * 5)`

Thresholds: `>=76` `Critical Week` · `52–75` `High Risk` · `28–51` `Moderate Risk` · `<28` `Low Risk`.

## 5. Today's Study Plan (`StudyPlanService`)
Generates a **suggested daily workload** excluding archived subjects:
1. Top 2 ranked active tasks from `StudyLoadService`.
2. Highest-priority weak reviewer topic (preferring subjects with an upcoming Quiz/Exam, `30m`).
3. 1 additional task (preferring a subject not yet included, capped at `30m`).
4. Optional `10m` deadline check-in wrap-up when active tasks exist.

For availability-aware scheduling across multi-day horizons (7/14 days), workload forecasting, minimal-disruption rescheduling, and Phase 6B spaced repetition / exam prep:
- [PLANNING_ARCHITECTURE.md](PLANNING_ARCHITECTURE.md)
- [SCHEDULING_ALGORITHM.md](SCHEDULING_ALGORITHM.md)
- [WORKLOAD_FORECASTING.md](WORKLOAD_FORECASTING.md)
- [SPACED_REPETITION_ALGORITHM.md](SPACED_REPETITION_ALGORITHM.md)
- [LEARNING_ANALYTICS.md](LEARNING_ANALYTICS.md)
- [EXAM_PREPARATION.md](EXAM_PREPARATION.md)
- [SCENARIO_SIMULATION.md](SCENARIO_SIMULATION.md)
- [BEHAVIORAL_ANALYTICS.md](BEHAVIORAL_ANALYTICS.md)
- [PLANNING_PERFORMANCE.md](PLANNING_PERFORMANCE.md)
- [WEEKLY_REVIEW.md](WEEKLY_REVIEW.md)
- [RECOMMENDATION_ENGINE.md](RECOMMENDATION_ENGINE.md)

## 6. Notifications, Achievements & Archived Subjects
- **Idempotency:** `notifications` uses unique `(user_id, dedupe_key)`; `achievements` uses unique `(user_id, slug)`.
- **Auto-resolution:** Completing a task marks unread `due-{id}-*` and `critical-{id}-*` alerts read; having zero overdue tasks marks unread `overdue-*` alerts read.
- **Archived subjects:** Excluded from `DashboardService`, `AcademicRiskService`, `NotificationService`, `StudyPlanService`, `WorkloadForecastService`, and `AdaptiveSchedulerService` via `Subject::active()` while historical records remain intact.
- **Limitations:** Confidence levels on reviewers are self-reported, not objectively tested mastery. Weeks run Monday–Sunday in `APP_TIMEZONE` (`Asia/Manila`).

### Phase 7.5 interpretation

The dashboard shows study time, due work, and next actions in everyday language. The existing ranking, forecasting and review algorithms remain authoritative. See [the UX writing guide](UX_WRITING_GUIDE.md) and [the milestone catalog](MILESTONE_CATALOG.md) for the user-facing conditions.
