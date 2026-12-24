# StudyPilot — Learning Intelligence Architecture (Phase 11)

## Overview
Phase 11 adds structured subject-topic hierarchies, normalized demonstrated learning evidence, a versioned rule-based mastery engine (`mastery-v1`), explainable knowledge-gap detection, and a dedicated `/learning-intelligence` workspace integrated across existing StudyPilot modules without replacing `interval-v1` spaced repetition or duplicating recommendation engines.

## Database Schema (Additive, MySQL 8.4)
- `subject_topics` — Student-owned hierarchical topics (`user_id`, `subject_id`, nullable self-referencing `parent_id`, `name`, `description`, `display_order`, `archived_at`). Cycle-checked in `SubjectTopicService`; archiving preserves all linked resources and evidence.
- Explicit resource pivot tables (zero duplicated flashcards/reviewers, strict FK integrity):
  - `flashcard_subject_topic`
  - `flashcard_deck_subject_topic`
  - `reviewer_subject_topic`
- `exam_topics.subject_topic_id` — Additive nullable FK linking exam checklists to structured topics.
- `learning_evidence_events` — Idempotent (`UNIQUE(user_id, subject_topic_id, source_type, source_id)`) record of demonstrated learning events (`flashcard_scheduled`, `flashcard_free`, `flashcard_exam`, future `assessment_answer`).
- `topic_mastery_snapshots` — Daily versioned snapshots (`UNIQUE(user_id, subject_topic_id, captured_date, algorithm_version)`), preserving historical dates untouched.
- `learning_recommendation_states` — Persists non-punitive recommendation lifecycle (`viewed`, `accepted`, `dismissed`, `completed`, `cooldown_until`).

## Backend Services
| Service | Responsibility |
| :--- | :--- |
| `SubjectTopicService` | Topic CRUD, tree building, ancestor cycle prevention, archive/restore, same-subject resource linking & safe deletion guard |
| `LearningEvidenceService` | Normalizes `FlashcardReview` (and future assessment answers) into idempotent evidence events; safe 90-day backfill on link |
| `TopicMasteryService` | Pure deterministic `mastery-v1` scoring, min-evidence gate, parent rollups, confidence divergence, daily snapshots |
| `KnowledgeGapService` | 6-state gap classification, upcoming-exam weighting, grounded 5-part explanations, recommendation cooldowns |
| `LearningIntelligenceService` | Batched composer for `/learning-intelligence` and compact summaries for Dashboard, Subjects, Analytics, and Study Plan |

## Frontend Components & Integrations
- Shared components: `TopicTree.vue` (connected vertical rail hierarchy), `TopicFormModal.vue`, `TopicSelector.vue`, `MasteryBadge.vue` (icon + label + score), `MasteryArcGauge.vue`, `TopicDetailDrawer.vue` (dimension bars + segmented attempt strip + confidence comparison).
- Dedicated page: `/learning-intelligence` (`LearningIntelligencePage.vue`, lazy-loaded).
- Integrated across: `SubjectDetailPage`, `SubjectsPage`, `DashboardPage`, `FlashcardsPage`, `FlashcardPracticePage`, `ReviewersPage`, `ExamPrepPage`, `AnalyticsPage`, `StudyPlanPage`, and `AppLayout`.
