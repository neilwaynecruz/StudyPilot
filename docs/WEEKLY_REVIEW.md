# StudyPilot — Weekly Academic Review

Implemented in `app/Services/WeeklyReviewService.php`, `app/Models/WeeklyReflection.php`, and `app/Http/Controllers/Api/InsightsController.php` (`GET /api/weekly-review`, `PUT /api/weekly-review/reflection`).

## 1. Week Boundaries & Sections
- Consistent **Monday–Sunday** weeks in `Asia/Manila` (`config/app.php`).
- Future weeks report `elapsed_days = 0` so consistency is `null` rather than misleadingly `0%`.
- Sections:
  1. **Academic responsibilities:** tasks due, completed, on-time rate, still open.
  2. **Study activity:** total recorded time, weekly goal attainment, active days, per-subject breakdown.
  3. **Planning execution:** planned blocks, linked actual minutes, completed / missed / cancelled counts.
  4. **Learning activity:** scheduled reviews separated from free practice, rating breakdown (`A/H/G/E`).
  5. **Upcoming week outlook:** clearly labeled as a **current-state snapshot** forecast from `WorkloadForecastService` plus current daily flashcard count.

## 2. Private Reflections
- Stored in `weekly_reflections` with unique `(user_id, week_start_date)`.
- Strictly optional, private per user, and excluded from unrelated endpoints.
- Saving a reflection **never** modifies `users.weekly_study_goal_hours` automatically.
