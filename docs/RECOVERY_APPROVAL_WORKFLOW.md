# StudyPilot — Recovery Approval, Concurrency & Outcomes (Phase 12D)

## Approval Lifecycle
1. **Preview (`POST /api/recovery/preview`):** Read-only computation returning proposed blocks, preserved locked/manual blocks, unlocked blocks that will be replaced, before/after daily workload comparison, and a deterministic SHA-256 `fingerprint`.
2. **Optional Inline Adjustments:** Student may adjust start times or durations of proposed blocks locally before approving.
3. **Explicit Confirmation (`RecoveryApprovalDialog.vue`):** Summarizes chosen strategy, created blocks, replaced unlocked/missed blocks, untouched locked blocks, any unscheduled shortfall, and an optional recovery note.
4. **Transactional Acceptance (`POST /api/recovery/accept`):**
   - Runs inside `DB::transaction()`.
   - Verifies `idempotency_key` first: an exact retry returns the already-created `recovery_plan_id` and blocks cleanly (`already_accepted: true`) without duplicating records.
   - Recomputes the current schedule SHA-256 `fingerprint` (incorporating active tasks, study blocks, availability, exceptions, preferences, and due flashcards). If anything changed since preview, aborts with **`HTTP 409 Conflict`** and prompts the UI to refresh the preview.
   - Re-validates any `edited_blocks` against all hard constraints (`HTTP 422` on violation).
   - Marks replaced unlocked/missed blocks as `status = 'rescheduled'` (preserving historical lineage), creates a `StudyPlan` snapshot + `RecoveryPlan` (`status = 'accepted'`), and inserts new `StudyBlock` rows linked via `recovery_plan_id` and `rescheduled_from_block_id`.
   - Marks prior pending/accepted `recovery_plans` in overlapping windows cleanly and keeps all locked, manual, and completed blocks untouched.
5. **Explicit Rejection (`POST /api/recovery/reject`):** Records a `RecoveryPlan` (`status = 'rejected'`) for personal reference without altering a single study block.

## Non-Judgmental Outcomes (`GET /api/recovery/history`)
Computed live from linked `study_blocks` and `tasks` (no redundant counters):
- `plans_accepted`, `plans_rejected`
- `recovery_blocks_completed`, `recovery_blocks_pending`, `repeated_missed_blocks`
- `workload_rescheduled_minutes`
- `deadlines_recovered` (tasks linked to accepted recovery blocks completed on or before due date)
