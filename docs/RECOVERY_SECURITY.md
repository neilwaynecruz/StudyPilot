# StudyPilot — Smart Recovery Security & Integrity (Phase 12)

## Authentication & Authorization
- All 6 recovery endpoints (`/api/recovery/*`) sit inside `Route::middleware('auth:sanctum')`. Unauthenticated requests return `HTTP 401`.
- Every model lookup (`StudyBlock`, `Task`, `Subject`, `Reviewer`, `RecoveryPlan`) is strictly scoped to `$request->user()->id`. Attempting to resolve another user's block returns `HTTP 404`; referencing another user's subject/task/reviewer in `edited_blocks` returns `HTTP 422`.

## Concurrency, Replay & Abuse Controls
- **Optimistic Concurrency (`409 Conflict`):** `POST /api/recovery/accept` verifies the SHA-256 `schedule_fingerprint` inside the transaction before writing, preventing stale previews from overwriting newly locked blocks, edited tasks, or updated availability.
- **Idempotency:** Unique composite index `(user_id, idempotency_key)` on `recovery_plans` prevents double-submissions from creating duplicate study blocks.
- **Rate Limiting:** `POST /api/recovery/preview` (`throttle:20,1`), `POST /api/recovery/accept` (`throttle:10,1`), `POST /api/recovery/reject` (`throttle:10,1`).
- **Server-Side Constraint Enforcement:** Client-edited block times/durations are never trusted blindly; `RecoverySchedulingService` re-verifies availability containment, future timestamps, non-overlap, and daily caps on the server.
- **Data Privacy:** Recovery plans, notes, and history are strictly private to the authenticated student and cascade cleanly upon account deletion (`DELETE /api/account`).
