# StudyPilot — Learning Analytics & Weak-Topic Detection

Implemented in `app/Services/LearningAnalyticsService.php`.

## 1. Metrics & Formulas
| Metric | Formula / Definition | Notes |
| --- | --- | --- |
| Self-rated recall success (30d) | `(Good + Easy) / scheduled reviews × 100` | Requires at least `3` scheduled reviews; otherwise returns `null` (`"Insufficient data"`). Excludes `free` and `exam` practice. |
| Card states | Counts of active cards in `new`, `learning`, `review`, `relearning` | Unreviewed `new` cards are never treated as failures. |
| Active days (14d) | Distinct dates with `>= 1` scheduled review | Rolling 14-day window anchored in `Asia/Manila`. |
| Upcoming workload (7d) | Non-new active cards with `due_at` on each upcoming day | Day 0 includes overdue + due today. |

## 2. Combined Weak-Topic Detection
Topics are grouped by `(subject_code, topic|reviewer.topic|deck.name)` and flagged with explicit source (`confidence`, `recall`, or `both`) when any rule matches:
- **Recall difficulty:** `>= 3` scheduled reviews in last 30d with `>= 2` rated `again` or `hard`.
- **Relearning cluster:** `>= 2` cards currently in `relearning`.
- **Overdue cluster:** `>= 3` graduated cards overdue (`due_at < today`).
- **Self-reported confidence:** Linked reviewer marked `not_understood` or `little`.

## 3. Limitations
- Self-rated recall reflects student recall confidence during practice, **not** objectively graded examination scores.
- Archived subjects, decks, and cards are excluded from active recall analytics while preserving historical `flashcard_reviews` rows.
