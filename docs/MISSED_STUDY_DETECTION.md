# StudyPilot — Missed Study Detection & Remaining Workload (Phase 12B)

## Timezone & Grace Window
All study block timestamps are evaluated in the application timezone (`Asia/Manila` via `config/app.php`).
- **Active Wrap-Up Grace Window:** `15 minutes` (`MissedBlockDetectionService::GRACE_MINUTES = 15`). A scheduled block that ended fewer than 15 minutes ago (or is currently running) is classified as `in_progress`, never as missed, so students finishing a Focus Mode timer are not falsely flagged.

## Block Classification Rules
`MissedBlockDetectionService::detectForUser()` classifies every block in the lookback/horizon window into one of 8 mutually exclusive buckets:

| Classification | Condition | Recovery Actionable? |
| :--- | :--- | :--- |
| `completed` | `status = 'completed'`, OR linked study sessions cover `>= 80%` (`SESSION_COMPLETION_RATIO = 0.80`) of `planned_minutes`. | No |
| `cancelled` | `status = 'cancelled'`. | No |
| `rescheduled` | `status = 'rescheduled'` (previously replaced by an accepted recovery plan). | No |
| `upcoming` | `status = 'scheduled'` and `scheduled_start > now`. | No |
| `in_progress` | `status = 'scheduled'` and `scheduled_start <= now` and `scheduled_end > now - 15m`. | No |
| `completed_outside_block` | Elapsed/missed block whose linked task is already `Completed` (`progress >= 100` or `status = 'Completed'`). | No |
| `partially_completed` | Elapsed/missed block with `0 < logged_minutes < 80%` of `planned_minutes` and unfinished work. | Yes (shortfall only) |
| `actionable_missed` | Elapsed/missed block with `0` logged minutes and unfinished work. | Yes (capped to true remaining task effort) |

## Non-Double-Counted Remaining Workload
`RemainingWorkloadService::evaluateTask()` ensures a missed study block never inflates a task's true remaining effort:
1. If `status = 'Completed'` or `progress >= 100`, remaining effort is **`0` minutes**.
2. If `estimated_hours` is missing or `<= 0`, remaining effort is **`null`** (`missing_estimate = true`) and flagged transparently rather than guessed.
3. Subtask completion provides a progress floor: `effective_progress = max(task.progress, round(done_subtasks / total_subtasks * 100))`.
4. Logged study sessions linked directly to the task are credited conservatively (`max(15, estimated_minutes - logged_minutes)`) so un-updated sliders still reflect real effort without zeroing out an unfinished task.
5. For any missed block, its `shortfall_minutes` is capped at `min(planned_minutes - logged_minutes, task.remaining_minutes)`.
