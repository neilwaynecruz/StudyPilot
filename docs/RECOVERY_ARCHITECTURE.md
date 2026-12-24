# StudyPilot — Smart Recovery Architecture (Phase 12)

## Overview
Phase 12 transforms StudyPilot's adaptive scheduler into an explicit, student-controlled **Smart Recovery & Adaptive Study Planning** workflow. Instead of silently rearranging schedules or double-counting missed sessions, StudyPilot detects elapsed missed/partially completed blocks, reconciles true remaining effort, compares four deterministic recovery strategies on top of the existing `AdaptiveSchedulerService` (`greedy-v1`), and applies changes only after explicit student approval.

## Core Design Principles
1. **Single Scheduling Engine:** All four recovery strategies execute inside `App\Services\AdaptiveSchedulerService::preview(..., array $options = [])` rather than maintaining a parallel scheduler.
2. **Hard Constraints Never Weakened:** Recurring weekly availability, date-specific exceptions, break buffers, daily study limits, and locked/manual/completed study blocks are strictly preserved during recovery.
3. **Explicit Student Approval:** Previewing never writes to the database. Applying requires a valid SHA-256 `fingerprint` (`409 Conflict` on stale schedule state) and supports atomic `idempotency_key` deduplication.
4. **Supportive Tone:** Calm, non-judgmental status labels and plain-English explanations replace punitive warnings.

## Database Schema (Additive Migration `2026_12_24_230001`)
- **`recovery_plans`**: Stores accepted and rejected recovery decisions (`user_id`, `study_plan_id`, `strategy`, `status`, `period_start`, `period_end`, `schedule_fingerprint`, `idempotency_key` unique per user, `recovery_reason`, JSON snapshots of assessment/original/proposed schedules and `changes_summary`, `decided_at`).
- **`study_blocks` extensions**:
  - `recovery_plan_id` (nullable FK -> `recovery_plans.id`, `nullOnDelete`)
  - `rescheduled_from_block_id` (nullable self-FK -> `study_blocks.id`, `nullOnDelete`)
  - `status` now supports `'rescheduled'` alongside `'scheduled'`, `'completed'`, `'missed'`, and `'cancelled'`.

## Backend Service Layer
| Service | Responsibility |
| :--- | :--- |
| `RemainingWorkloadService` | Computes true remaining effort per task without double-counting missed blocks (subtask floor + conservative session credit). |
| `MissedBlockDetectionService` | Classifies blocks across `Asia/Manila` boundaries with a 15-minute wrap-up grace window and `>= 80%` session completion check. |
| `RecoveryAssessmentService` | Evaluates 6 calm recovery statuses, remaining workload vs usable capacity, upcoming deadlines, Phase 11 knowledge gaps, and recommended strategy. |
| `AdaptiveSchedulerService` | Shared deterministic `greedy-v1` scheduler extended with strategy options (`balanced`, `deadline_first`, `light`, `focused`). |
| `RecoverySchedulingService` | Generates single/all-4 previews, compares daily workload before vs after, validates student block edits, executes transactional approval/rejection, and computes live outcome metrics. |

## API Contract (`routes/api.php`, all `auth:sanctum`)
- `GET /api/recovery/assessment?days=7` — Current recovery status, missed/partial blocks, capacity, deadlines, and topic priorities.
- `POST /api/recovery/blocks/{block}/resolve` — Resolve a missed block (`mark_completed`, `dismiss`, or `keep_for_recovery`).
- `POST /api/recovery/preview` (`throttle:20,1`) — Non-mutating preview of one strategy or `compare_all: true` for all 4 strategies with before/after daily workload comparison and `fingerprint`.
- `POST /api/recovery/accept` (`throttle:10,1`) — Transactional approval with `fingerprint` conflict check (`409`), `idempotency_key`, optional `edited_blocks` (re-validated against all hard constraints), and optional `reason`.
- `POST /api/recovery/reject` (`throttle:10,1`) — Records declined recovery proposal without modifying existing study blocks.
- `GET /api/recovery/history` — Private recovery history and live outcome indicators.

## Frontend & Module Integrations
- **Dedicated Workspace:** `/recovery` (`RecoveryAssistantPage.vue`, `ScheduleComparison.vue`, `RecoveryApprovalDialog.vue`, `RecoveryHistory.vue`) under **Planning -> Recovery**.
- **Surgical Integrations:** `Dashboard` (calm 1-row recovery notice when needed), `Study Plan` (`Recovery` button + calm `Recovery` badge on blocks), `Calendar/Timeline` (distinct recovery block styling), `Task Detail` (true remaining effort + linked missed blocks notice), `Focus Mode` (recovery block context banner), `Weekly Review` (accepted plans & recovery block completion), `Analytics` (Schedule recovery outcomes panel), and `Notifications` (at most 1 daily calm recovery suggestion, auto-resolved once cleared).
