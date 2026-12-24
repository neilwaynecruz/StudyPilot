# StudyPilot — Behavioral Analytics

Implemented in `app/Services/BehaviorAnalyticsService.php` (`GET /api/analytics/behavior?days=14|30|90`).

## 1. Formulas & Denominators
| Metric | Formula | Notes |
| --- | --- | --- |
| Study consistency | `active_study_days / elapsed_days_in_period × 100` | Ongoing period ends today (`Asia/Manila`). |
| Weekly goal attainment | `week_minutes / (weekly_study_goal_hours × 60) × 100` | Uncapped (`>100%` allowed); `null` if goal is `0`. |
| On-time completion | `on_time_completed / completed_with_valid_deadline × 100` | `null` if denominator is `0`. |
| Within-24h completion | Count finished `<= 24h` before due date end | Measures **completion timing**, not study start time. |
| Planned vs actual (linked) | `actual_linked_minutes / eligible_planned_minutes × 100` | Strictly cohort of `study_sessions.study_block_id` matched to elapsed non-cancelled blocks; unlinked time shown separately. |
| Effort ratio median | Median of `linked_task_minutes / (estimated_hours × 60)` | Grouped by `task_type`; min `5` comparable completed tasks (`0.25–4.0` clamp). |

## 2. Neutral Interpretation & Limitations
- Evidence thresholds: `>= 3` completed tasks for completion patterns, `>= 5` comparable tasks for effort estimation, `>= 3` evaluated blocks for missed-block patterns.
- All copy avoids pejorative labels (no "lazy", "procrastinator", or grade/personality predictions).
- Correlations do not establish causation, and missing data always displays `"Insufficient data"`.
