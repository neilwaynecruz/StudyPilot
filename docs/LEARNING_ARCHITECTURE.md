# StudyPilot — Phase 6B Learning Architecture

## 1. Schema Extensions (Additive MySQL 8.4 Migrations)
- `study_preferences` — added `daily_new_cards_limit` (default `20`), `daily_review_limit` (default `60`), `estimated_minutes_per_card` (default `1`).
- `flashcard_decks` — `user_id`, `subject_id`, `name`, `description`, `archived_at`; indexed `(user_id, subject_id, archived_at)`.
- `flashcards` — `user_id`, `deck_id`, `reviewer_id?`, `front`, `back`, `hint?`, `topic?`, `notes?`, `tags?`, `state` (`new|learning|review|relearning`), `interval_days`, `learning_step`, `repetition_count`, `lapse_count`, `due_at`, `last_reviewed_at`, `version` (optimistic concurrency), `archived_at`; indexed `(user_id, state, due_at)`, `(deck_id, archived_at)`, `(user_id, reviewer_id)`.
- `flashcard_review_sessions` — `user_id`, `deck_id?`, `exam_preparation_id?`, `study_block_id?`, `study_session_id?`, `mode` (`scheduled|free|exam`), `status` (`active|completed|abandoned`), `started_at`, `completed_at`, `duration_seconds`, `cards_reviewed`.
- `flashcard_reviews` — append-only event log with unique `(user_id, idempotency_key)`, `is_scheduled`, `rating`, `prev_*` / `next_*` snapshots, `reviewed_at`, `algorithm_version` (`interval-v1`).
- `exam_preparations` — 1:1 with `tasks` (`task_type = 'Exam'`), reusing the task's authoritative title, subject, and `due_date`.
- `exam_topics` — topic checklist linked to optional `reviewer_id` and `deck_id`.
- `exam_preparation_flashcards` — pivot for direct card links.

## 2. Service Layer
- `SpacedRepetitionService` — deterministic `interval-v1` transition table + transactional `submitReview()` with `lockForUpdate()`, unique `idempotency_key`, and optimistic `version` check (`409 Conflict`).
- `ReviewQueueService` — deterministic daily queue strictly excluding archived subjects/decks/cards, ordering `relearning` → `learning` → overdue `review` → due `review` → `new` (quota-capped).
- `LearningAnalyticsService` — self-rated 30d recall success, card states, rating distribution, 14d consistency, 7d upcoming workload, and combined weak-topic detection.
- `ExamPreparationService` — transparent, non-predictive indicators reusing `AvailabilityService` for remaining prep time before `task.due_date`.

## 3. API & Integration Points
- Controllers: `FlashcardController`, `ReviewController`, `ExamPrepController`.
- `AdaptiveSchedulerService` schedules independent `block_type = 'review'` blocks only in remaining open capacity after urgent tasks and includes `due_review_total` in its SHA-256 fingerprint.
- Completing a review session with `duration_minutes >= 1` creates one `StudySession` (linked to optional `study_block_id`) without double-counting or completing academic tasks.
- `DashboardService`, `AnalyticsService`, and `NotificationService` (`flashcards-due-*` auto-resolved when 0 due, `exam-prep-*`) integrate seamlessly with existing active-subject rules.

## 4. Archiving & Historical Preservation
- Archiving a subject, deck, or flashcard preserves all cards, review history, and exam preparation records while excluding archived items from active queues and new planner proposals.
- Reviewer links enforce subject compatibility (`reviewer.subject_id === deck.subject_id`) and editing a reviewer never silently overwrites existing flashcards.
