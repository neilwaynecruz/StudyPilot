# StudyPilot — Personalized Learning Recommendations (Phase 11D)

## Single Unified Engine
Topic-level learning recommendations from `KnowledgeGapService` merge directly into StudyPilot's existing `RecommendationService::forUser()` (capped at 6 total, deduplicated by `recommendation_key`). No second competing engine exists.

## 5-Part Grounded Explanations
Every recommendation provides plain-English fields:
1. `identified` — What StudyPilot observed
2. `evidence` — Exact score/review counts supporting it
3. `why_it_matters` — Upcoming exam timing or retention impact
4. `action_label` — Concrete next step
5. `action_url` — Verified destination pointing **only** to resources that actually exist for the student (linked flashcards → `/flashcards/practice?mode=scheduled&topic_id=...`, linked reviewers → `/reviewers?topic_id=...`, upcoming exam → `/exam-prep?task_id=...`, otherwise `/subjects/{id}`).

## Non-Punitive Lifecycle Tracking
`POST /api/recommendations/state` persists `viewed`, `accepted`, `dismissed` (7-day cooldown), or `completed` (3-day cooldown) in `learning_recommendation_states`. Dismissing a suggestion carries zero score or milestone penalty; only imminent `repeated_difficulty` topics (`exam <= 3 days`) override a cooldown.
