# StudyPilot — Workload Forecasting Reference

## 1. Remaining Effort
`remaining_minutes = ceil(estimated_hours × 60 × (100 - progress) / 100)`
- Completed tasks (`status = 'Completed'` or `progress >= 100`): `0`.
- Missing/zero `estimated_hours`: `null` — flagged explicitly in `missing_estimate_tasks` rather than treated as zero.
- Study-session minutes are **not** subtracted alongside progress to prevent double-counting.

## 2. Capacity Model
For each day in `[start, start + days - 1]` (`days` bounded `1..28`):
- **Gross availability:** Sum of normalized free intervals after recurring windows, exceptions, and past-time clipping.
- **After breaks:** `floor(gross × preferred_block / (preferred_block + break))`
- **Capped daily limit:** `min(after_breaks, max_daily_study_minutes)`
- **Usable capacity:** `floor(capped × (100 - flexibility_reserve_percent) / 100)`

## 3. Utilization & Classifications
- `utilization_percent = round(estimated_workload / usable_capacity × 100, 1)` (uncapped — values `>100%` remain visible; `null` when capacity is `0`).
- `No Available Capacity` — no availability configured or `usable_capacity === 0`.
- `Insufficient Estimates` — missing estimates exist and known workload is `0`.
- `Overloaded` — `utilization > 100%`.
- `Limited Flexibility` — `80% < utilization <= 100%`.
- `Manageable` — `utilization <= 80%`.

## 4. Deadline-Specific Feasibility
Evaluates **cumulative** required effort of active tasks ordered by `due_date` against **cumulative** usable capacity up to each task's due date. Flags short-term shortfalls even when total weekly capacity looks sufficient.
