# StudyPilot — Topic Mastery Algorithm (`mastery-v1`)

> **Transparency Disclaimer:** Mastery scores in StudyPilot are deterministic, rule-based indicators of recorded practice performance. They are **not** scientifically validated measures of actual knowledge or predicted exam grades.

## Honest Evidence Modes
Because StudyPilot currently captures active recall reviews (`flashcard_reviews`) and does not yet include a standalone practice-assessment/quiz table, `mastery-v1` never fabricates missing assessment scores:

- **Mode 1 — Active Recall Only** (`assessment_events < 3`):
  `M = round(100 * (0.55 * R + 0.25 * C + 0.20 * S))`
- **Mode 2 — Assessment + Active Recall** (auto-activates when `assessment_events >= 3`):
  `M = round(100 * (0.45 * A + 0.30 * R + 0.15 * C + 0.10 * S))`

## Hard Minimum-Evidence Gate
A topic displays **`Insufficient Data`** (`score = null`, UI: *"Not enough practice yet"*) unless **all** conditions hold within the last 90 days:
1. At least **3 demonstrated events**
2. At least **1 scheduled recall review** (or assessment answer) — free practice alone never unlocks mastery
3. Breadth across at least **2 distinct items (cards/questions) OR 2 distinct calendar days**

## Dimensions (Clamped `0.0`–`1.0`)
- **Recall Quality (`R`):** Recency-decayed (30-day half-life) per-card log-balanced recall score (`easy=1.0`, `good=0.85`, `hard=0.45`, `again=0.0`). Scheduled reviews carry weight `1.0`; free/exam practice carries weight `0.45` and is capped at **25% of total `R` weight**.
- **Consistency (`C`):** Positive rate over the last 10 events, minus trailing `again/incorrect` streak penalties (`-0.10` each, max `-0.30`) and active `relearning` card penalties (`-0.08` each, max `-0.24`). Capped at `0.65` if all events happened on a single day.
- **Retention & Recency (`S`):** 60% SRS interval maturity (`avg(min(1, interval_days / 14))`) + 40% practice freshness (`1.0` within 7d, linear decay to `0.35` by day 45).
- **Assessment Accuracy (`A`):** Recency-weighted accuracy of `assessment_answer` events (Mode 2 only).

## Status Thresholds
| Status | Score | Student-Facing Label |
| :--- | :--- | :--- |
| `insufficient_data` | `null` | Not enough practice yet |
| `needs_attention` | `0–49` | Needs Attention |
| `developing` | `50–69` | Developing |
| `proficient` | `70–84` | Proficient |
| `strong_retention` | `85–100` | Strong Retention |

## Confidence Separation & Snapshots
- Reviewer self-confidence (`not_understood`, `little`, `can_explain`, `ready`) is **never** added to `M`. It is evaluated separately to surface `overconfident` (*"Your confidence is higher than your recent results"*) or `underconfident` alerts.
- Daily snapshots in `topic_mastery_snapshots` are keyed by `(user_id, subject_topic_id, captured_date, algorithm_version)` so earlier dates and older algorithm versions are never silently rewritten.
