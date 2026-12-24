# StudyPilot — Recovery Assessment Rules (Phase 12B)

## Purpose
`RecoveryAssessmentService::assess()` evaluates missed blocks, true remaining workload, usable open capacity, upcoming deadline shortfalls, active flashcard review demand, and Phase 11 `KnowledgeGapService` priorities to produce one clear, non-alarmist status.

## Status Classifications
Evaluated in deterministic precedence order:

| Status Key | Label | Trigger Condition |
| :--- | :--- | :--- |
| `no_available_time` | No Available Study Time | Remaining work or missed blocks `> 0`, but usable open capacity in the horizon is `<= 0`. |
| `deadline_at_risk` | Deadline at Risk | `WorkloadForecastService` reports `>= 1` task that cannot realistically fit into open windows before its due date. |
| `high_workload` | High Workload | Utilization exceeds `100%` (true remaining workload exceeds usable capacity for the horizon). |
| `recovery_recommended` | Recovery Recommended | `>= 2` actionable missed/partial blocks OR missed shortfall `>= 60` minutes. |
| `needs_rescheduling` | Needs Rescheduling | Exactly `1` actionable missed/partial block with `< 60m` shortfall and comfortable capacity. |
| `on_track` | On Track | No missed blocks needing recovery and workload fits within available time. |

## Default Strategy Recommendation
- `deadline_at_risk` or deadline shortfalls `> 0` -> **`deadline_first`**
- `high_workload` or utilization `> 85%` -> **`focused`**
- `>= 3` missed blocks with light utilization (`<= 65%`) -> **`light`**
- `>= 2` Phase 11 knowledge gaps and `0` missed blocks -> **`focused`**
- Otherwise -> **`balanced`**

## Honest Infeasibility Reporting
StudyPilot never fabricates extra hours or claims an impossible week can be recovered. When remaining workload exceeds usable capacity before a deadline, the assessment surfaces exact `deadline_shortfalls`, `unallocated_minutes`, and `missing_estimate_tasks` alongside a link to Settings (`/settings#availability`) and the What-If Simulator (`/scenarios`).
