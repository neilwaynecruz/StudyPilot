# StudyPilot — Recovery Scheduling Algorithm (Phase 12C)

## Shared Engine Architecture
Recovery scheduling reuses `App\Services\AdaptiveSchedulerService::preview()` (`greedy-v1`) with an optional `$options` array. Standard Study Plan generation continues with `$options = []` and remains 100% backward-compatible.

## Hard Constraints (Never Violated)
1. **Configured Availability Only:** Blocks are placed exclusively inside the student's recurring weekly availability minus `unavailable` date exceptions (plus any `available` override windows).
2. **No Overlap & Break Buffers:** Every block respects `preferred_break_minutes` (or strategy-increased break cushion) against existing locked/manual/completed blocks and previously placed recovery blocks.
3. **Daily Study Cap:** Daily scheduled minutes never exceed `max_daily_study_minutes` (and `light` recovery enforces a stricter `65%` cap).
4. **Block Duration Bounds:** Blocks stay within `[min_block_minutes, max_block_minutes]`.
5. **Preservation Guarantee:** Locked blocks, manual blocks, completed blocks, and currently active/in-progress blocks are never moved, shortened, or deleted.
6. **Past Time Guard:** Recovery never schedules blocks in the past (`now` floor enforced in `Asia/Manila`).
7. **Archived Subject Exclusion:** Tasks and flashcards under archived subjects are strictly excluded.

## Pre-Approval Student Edits Validation
Before accepting a recovery plan, students can adjust the start time or duration of proposed blocks in `ScheduleComparison.vue`. On `POST /api/recovery/accept`, `RecoverySchedulingService::validateEditedBlocks()` re-checks every submitted block server-side against:
- Subject/task/reviewer ownership (`user_id`) and non-archived subject check
- Future timestamp (`scheduled_start >= now`)
- Exact containment within configured availability windows
- Zero overlap with preserved locked/manual/completed blocks or sibling edited blocks
- Daily total within `max_daily_study_minutes`

Any violation returns `HTTP 422` with a clear field-level reason and leaves the database untouched.
