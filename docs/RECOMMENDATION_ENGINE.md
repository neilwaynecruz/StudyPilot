# StudyPilot — Personalized Recommendation Engine

Implemented in `app/Services/RecommendationService.php` (`GET /api/recommendations`).

## 1. Sources & Thresholds
| Type | Trigger | Priority | Destination |
| --- | --- | --- | --- |
| `workload` | 7-day forecast classification `=== 'Overloaded'` | `1` | `/scenarios` |
| `availability` | No recurring or exception availability configured | `2` | `/settings#availability` |
| `deadline_shortfall` | `>= 1` short-term deadline shortfall (when not overloaded) | `2` | `/study-plan` |
| `recall_backlog` | `>= 2` overdue scheduled review flashcards | `2` | `/flashcards/practice` |
| `exam_prep` | Active `Exam` due `<= 10d` with `0` topics or `due_backlog > 0` | `2` | `/exam-prep?task_id={id}` |
| `effort_estimate` | `>= 5` comparable completed tasks with median ratio `> 1.2×` | `3` | `/analytics` |
| `planning_blocks` | `>= 2` missed blocks out of `>= 3` evaluated blocks (30d) | `3` | `/settings#availability` |

## 2. Safeguards
- Deduplicated, capped at `6` prioritized items, zero recommendations invented when data is insufficient.
- Every item explains why it appeared, its supporting evidence, relevant time period, and a concrete action link.
- No universal productivity score, no student ranking, and no automatic mutations without student approval.
