# StudyPilot — Learning Evidence Model

## What Counts as Demonstrated Evidence
Only timestamped, verified active-recall or assessment actions produce rows in `learning_evidence_events`:
- `flashcard_scheduled` (`is_scheduled = true`, `1.0x` base weight) — Recorded transactionally inside `SpacedRepetitionService::submitReview()`.
- `flashcard_free` & `flashcard_exam` (`is_scheduled = false`, `0.45x` weight, capped at 25% of recall weight) — Recorded separately so cramming never mimics spaced retention.
- `assessment_answer` — Extensible normalized slot (`LearningEvidenceService::recordAssessmentAnswer()`) ready for future quiz/assessment modules.

## Explicitly Excluded Passive Activity
- Creating or editing flashcards or decks
- Viewing or downloading reviewers
- Marking an `exam_topics` checklist row reviewed
- Raw `StudySession` / Focus Mode duration alone

## Idempotency, Archiving & Historical Preservation
- `UNIQUE (user_id, subject_topic_id, source_type, source_id)` guarantees duplicate submissions and historical backfills (`LearningEvidenceService::backfillForTopic`) never double-count events.
- Hard deletion of a `SubjectTopic` is blocked (`422`) whenever `learning_evidence_events` or `topic_mastery_snapshots` exist; students archive the topic instead so historical records remain intact.
