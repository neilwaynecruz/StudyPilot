# StudyPilot — Recovery Strategies (Phase 12C)

All four recovery strategies are generated on top of `AdaptiveSchedulerService` (`greedy-v1`) and respect every hard constraint. Each alters soft scheduling parameters so students get genuinely distinct, explainable options:

| Strategy | Key | Soft Scheduling Behavior | Best Used When |
| :--- | :--- | :--- | :--- |
| **Balanced Recovery** | `balanced` | Applies a soft daily spread cap (`ceil(total_demand / active_days)`) so rescheduled work distributes evenly across available days without spiking any single evening. | Moderate missed workload with several open days left in the week. |
| **Deadline-First Recovery** | `deadline_first` | Strictly prioritizes overdue tasks and nearest due dates first (`due_date ASC`, then study-load priority) and fills the earliest available windows to protect imminent deadlines. | One or more deadlines are at risk or overdue. |
| **Light Recovery** | `light` | Caps block duration at `<= 35m`, adds `+5m` extra break cushion between blocks, and caps daily load at `65%` of `max_daily_study_minutes` (min `45m`) for low-friction restart. | Coming back from burnout, illness, or a streak of missed blocks with spare capacity. |
| **Focused Recovery** | `focused` | Uses deeper sessions (toward `max_block_minutes`), applies a soft cap of `2` subjects per day to reduce context switching, and boosts priority for subjects carrying Phase 11 knowledge gaps. | High workload weeks or exam prep requiring sustained single-subject focus. |

## Comparing Strategies
`POST /api/recovery/preview` with `compare_all: true` computes all 4 strategies against the same snapshot and returns:
- Planned minutes, unallocated shortfall, active days, peak daily load, subject switches, and before-vs-after daily workload chart data.
- Clear `tradeoff` and `why_recommended` explanations for each card.
