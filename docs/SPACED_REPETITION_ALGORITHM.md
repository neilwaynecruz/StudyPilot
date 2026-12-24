# StudyPilot — Spaced Repetition Algorithm (`interval-v1`)

## 1. Overview & Honesty Note
`interval-v1` is a **deterministic, versioned, interval-based** spaced repetition engine implemented in `app/Services/SpacedRepetitionService.php`. It is **not** SM-2 or FSRS, and intervals are practical product heuristics rather than scientifically optimal predictions.

- **Learning steps (intraday):** `[1, 10]` minutes
- **Graduated interval ladder:** `[1, 3, 7, 14, 30, 60, 90]` days (`MIN_INTERVAL_DAYS = 1`, `MAX_INTERVAL_DAYS = 90`)
- **Timezone:** `Asia/Manila` (`config/app.php`). Intraday steps use `now + N minutes`; graduated day intervals anchor to `today->startOfDay()->addDays(N)`.

## 2. Exact State Transition Table

| Current State | Rating | Next State | Step | Interval | Lapse Δ | Next `due_at` |
| --- | --- | --- | --- | --- | --- | --- |
| `new` | `again` | `learning` | `0` | `0d` | `0` | `now + 1m` |
| `new` | `hard` | `learning` | `0` | `0d` | `0` | `now + 5m` |
| `new` | `good` | `learning` | `1` | `0d` | `0` | `now + 10m` |
| `new` | `easy` | `review` | `0` | `3d` | `0` | `(today + 3d) 00:00` |
| `learning` | `again` | `learning` | `0` | `0d` | `0` | `now + 1m` |
| `learning` | `hard` | `learning` | keep | `0d` | `0` | `now + (step==0 ? 5m : 10m)` |
| `learning` | `good` (`step < 1`) | `learning` | `1` | `0d` | `0` | `now + 10m` |
| `learning` | `good` (`step >= 1`) | `review` | `0` | `1d` | `0` | `(today + 1d) 00:00` |
| `learning` | `easy` | `review` | `0` | `3d` | `0` | `(today + 3d) 00:00` |
| `review` | `again` | `relearning` | `0` | `0d` | `+1` | `now + 1m` |
| `review` | `hard` | `review` | `0` | `clamp(round(max(1, cur) * 1.2))` | `0` | `(today + next) 00:00` |
| `review` | `good` | `review` | `0` | Next ladder step > `cur` | `0` | `(today + next) 00:00` |
| `review` | `easy` | `review` | `0` | Two ladder steps > `cur` | `0` | `(today + next) 00:00` |
| `relearning` | `again` | `relearning` | `0` | `0d` | `0` | `now + 1m` |
| `relearning` | `hard` | `relearning` | keep | `0d` | `0` | `now + 5m` |
| `relearning` | `good` | `review` | `0` | `1d` | `0` | `(today + 1d) 00:00` |
| `relearning` | `easy` | `review` | `0` | `3d` | `0` | `(today + 3d) 00:00` |

## 3. Worked Examples
1. **Brand-new card rated `good` twice (on Dec 24 at `23:55`):**
   - 1st `good`: `learning`, `step=1`, due `Dec 25 00:05`.
   - 2nd `good` (from `step=1`): graduates to `review`, `interval=1d`, due `Dec 25 00:00` (anchored to `today + 1d`).
2. **Late review (`interval=7d`, 5 days overdue on Dec 24):**
   - Rated `good` → `interval=14d`, due `Jan 7, 2027 00:00` (anchored to `today`, never in the past).
   - Rated `again` → `relearning`, `lapse_count + 1`, `interval=0d`, due `now + 1m`.
3. **Max cap (`interval=90d`):**
   - Rated `hard`, `good`, or `easy` → remains capped at `90d`.

## 4. Concurrency, Idempotency & Practice Modes
- Scheduled reviews run inside `DB::transaction()` with `Flashcard::lockForUpdate()`.
- Repeating the same `idempotency_key` returns the existing saved review (`duplicate: true`) without advancing state.
- Mismatched `expected_version` returns `409 Conflict` so stale tabs cannot overwrite newer progress.
- `free` and `exam` practice modes log `is_scheduled = false` events for transparency without altering card scheduling metadata or `version`.
