# StudyPilot — Exam Preparation Workspace

Implemented in `app/Services/ExamPreparationService.php` and `app/Http/Controllers/Api/ExamPrepController.php`.

## 1. Authoritative Task Linkage
- Each `ExamPreparation` attaches 1:1 to an existing `Task` with `task_type = 'Exam'`.
- Exam title, subject, and deadline are **never duplicated** — updating the task deadline automatically propagates to preparation indicators and warnings.

## 2. Transparent Preparation Indicators (No Grade Predictions)
- **Topics reviewed (`coverage_reviewed_percent`):** `reviewed_topics / total_topics × 100` (`null` if 0 topics).
- **Card coverage (`flashcard_coverage_percent`):** Active linked cards (via topic `deck_id` or direct card links) with `last_reviewed_at != null` ÷ total active linked cards.
- **Recent recall (`recent_recall_success_percent`):** Self-rated `(Good + Easy) / scheduled reviews × 100` over the last 30 days (min `3` reviews, else `null`).
- **Due / relearning backlog:** Linked active cards currently `new` or with `due_at <= now`.
- **Available prep minutes:** Usable capacity before `task.due_date` computed via `AvailabilityService::windowsForPeriod()` + `usableDailyMinutes()` (capped at 30 days ahead).

## 3. Plain-Language Warnings & Review Mode
- Flags unreviewed topics, missing flashcards, relearning cards, due backlog, zero configured availability, and insufficient review history.
- Launching `"Review exam cards"` opens `/flashcards/practice?exam_preparation_id=<id>&mode=exam`, logging practice events without altering scheduled spaced-repetition intervals.
