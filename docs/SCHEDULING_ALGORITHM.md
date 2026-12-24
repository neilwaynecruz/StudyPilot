# StudyPilot — Adaptive Scheduling Algorithm (`greedy-v1`)

## 1. Hard Constraints (Never Violated)
- Schedules strictly inside normalized availability windows after exceptions.
- Never schedules in the past (current day clipped up to next 5-minute mark in `Asia/Manila`).
- Never overlaps existing locked, manual, or preserved blocks (and reserves `break_minutes` cushion around them).
- Never exceeds `max_daily_study_minutes`.
- Never allocates more than task `remaining_minutes`.
- Excludes `Completed` tasks and tasks belonging to archived subjects.
- Never modifies task deadlines or accesses another user's records.

## 2. Allocation Procedure
1. Load recurring weekly windows + date-specific exceptions (`available` adds & merges, `unavailable` subtracts).
2. Subtract locked/manual blocks and break buffers from free intervals.
3. Compute `remaining_minutes = ceil(estimated_hours * 60 * (100 - progress) / 100)` (`null` if missing estimate; `0` if completed).
4. Rank eligible tasks deterministically:
   1. Overdue recovery tasks first (`block_type = 'recovery'`)
   2. Urgent tasks due within 2 days
   3. Existing `StudyLoadService` priority score (`DESC`)
   4. Earliest `due_date` (`ASC`)
   5. Largest `remaining_minutes` (`DESC`)
   6. Priority weight (`High > Medium > Low`)
   7. Stable `task_id` (`ASC`)
5. Allocate blocks day-by-day up to the task's `due_date` (or across the horizon for overdue recovery work), splitting around `preferred_block_minutes` (bounded by `min_block_minutes`/`max_block_minutes`) with `break_minutes` gaps.
6. Report any leftover minutes explicitly in `unallocated_tasks`.
7. Hash the resulting proposal (`fingerprint`, SHA-256) so acceptance rejects stale plans with `409 Conflict` and treats duplicate identical submissions idempotently.

## 3. Limitations
This is a deterministic greedy heuristic — not a mathematically optimal constraint solver and not machine learning. It is fast, explainable, and predictable for solo-developer maintainability.
