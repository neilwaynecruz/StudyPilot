# StudyPilot — Knowledge Gap Detection (Phase 11D)

`KnowledgeGapService` evaluates active topics using `TopicMasteryService` output, overdue scheduled cards, practice recency, confidence divergence, and upcoming `Exam` deadlines (within 14 days).

## Classifications
| Classification | Label | Trigger Rules |
| :--- | :--- | :--- |
| `repeated_difficulty` | Repeated Difficulty | `>= 3` events AND (`>= 2` consecutive `again/incorrect`, OR `>= 2` `relearning` cards, OR `>= 50%` non-positive in last 4–6 events with score `< 65`) |
| `needs_attention` | Needs Attention | Valid score `M < 50` |
| `review_recommended` | Review Recommended | `>= 2` overdue scheduled cards, OR last practiced `> 14` days ago, OR upcoming exam `<= 10` days with `M < 75`, OR overconfidence divergence, OR `50 <= M < 75` without recent surge |
| `insufficient_practice` | Insufficient Practice | Fails minimum-evidence gate — **never** classified as a weakness |
| `improving` | Improving | Valid score `M >= 50` and `>= +10` points over prior 1–30 day snapshot |
| `performing_well` | Performing Well | Valid score `M >= 75` with no overdue backlog or overconfidence mismatch |
