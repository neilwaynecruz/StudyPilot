# StudyPilot — Phase 6A Planning Architecture

## 1. Schema Extensions (Additive MySQL 8.4 Migrations)
- `subjects.archived_at` (`timestamp nullable`, indexed `(user_id, archived_at)`) — safe archiving without deleting tasks, reviewers, or study sessions.
- `study_availabilities` — recurring weekly windows (`user_id`, `day_of_week` 1–7, `start_time`, `end_time`).
- `availability_exceptions` — date-specific `available` or `unavailable` overrides (`user_id`, `exception_date`, `start_time`, `end_time`, `exception_type`, `description`).
- `study_preferences` — per-user unique constraints (`preferred_block_minutes`, `min_block_minutes`, `max_block_minutes`, `break_minutes`, `max_daily_study_minutes`, `flexibility_reserve_percent`).
- `study_plans` — accepted plan snapshots (`period_start`, `period_end`, `status`, `algorithm_version`, SHA-256 `fingerprint`, `metadata`).
- `study_blocks` — scheduled study blocks (`study_plan_id`, `subject_id`, `task_id?`, `reviewer_id?`, `scheduled_start`, `scheduled_end`, `planned_minutes`, `block_type`, `status`, `is_locked`, `reason`, `completed_at`).
- `study_sessions.study_block_id` (`nullable FK nullOnDelete`) — optional link from logged focus session to a planned block.

## 2. Service Layer
- `AvailabilityService` — merges overlapping intervals, applies date-specific additions/subtractions, clips past time (rounded up to next 5m mark), calculates usable daily minutes.
- `WorkloadForecastService` — computes remaining effort, gross vs usable capacity, uncapped utilization, deadline-specific shortfalls, and missing-estimate flags.
- `AdaptiveSchedulerService` — deterministic greedy deadline-aware planner (`greedy-v1`), read-only preview with SHA-256 fingerprint, transactional accept with duplicate/stale protection, minimal-disruption rescheduling preview/accept.

## 3. State Transitions & Safety
- **Subjects:** `active` ↔ `archived`. Archiving cancels future `scheduled` study blocks in a transaction while preserving `completed` blocks, tasks, reviewers, and study sessions.
- **Study blocks:** `scheduled` → `completed` | `missed` | `cancelled`. Completed blocks are immutable history (cannot be deleted or reverted). Locked/manual blocks are never overwritten by automatic rescheduling.
- **Focus Mode link:** Saving a study session with `study_block_id` marks that block `completed` without automatically marking the academic task completed, and Analytics tracks `planned_minutes` vs `actual_minutes` separately (no double-counting).
