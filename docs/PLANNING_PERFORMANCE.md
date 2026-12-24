# StudyPilot — Planning Performance & Effort Estimation

Implemented within `app/Services/BehaviorAnalyticsService.php` and surfaced in `AnalyticsPage.vue` and `WeeklyReviewPage.vue`.

## 1. Double-Counting Prevention
- **Eligible planned minutes:** Sum of `planned_minutes` across elapsed `scheduled`, `completed`, and `missed` study blocks (excluding `cancelled` and future blocks).
- **Actual linked minutes:** Sum of `duration_minutes` strictly for `study_sessions` whose `study_block_id` points into that exact eligible block cohort.
- **Unlinked minutes:** Logged study sessions with `study_block_id IS NULL` are displayed separately and never folded into the planned-vs-actual ratio.

## 2. Historical Effort-Estimation Insights
- Compares original `tasks.estimated_hours` against task-linked `study_sessions.duration_minutes` across `Completed` tasks with `estimated_hours > 0` and `linked_minutes > 0`.
- Requires at least **`5` comparable completed tasks** per `task_type` before computing the median ratio (bounded `0.25×`–`4.0×`).
- Suggestions are strictly advisory — StudyPilot **never** overwrites a student's task estimates automatically.
- Below threshold, the UI reports `"Insufficient data"` with the current comparable count.
