<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\TaskSubtask;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AchievementService
{
    private const CORRECTABLE_TASK_METRICS = ['tasks', 'on_time_tasks', 'early_tasks', 'late_tasks', 'subtasks'];

    public function progressForUser(User $user, bool $celebrate = false): array
    {
        [$progress] = $this->evaluate($user, $celebrate);

        return $progress;
    }

    public function syncForUser(User $user): array
    {
        [, $slugs] = $this->evaluate($user, false);

        return $slugs === [] ? [] : $user->achievements()->whereIn('slug', $slugs)->get()->all();
    }

    private function evaluate(User $user, bool $celebrate): array
    {
        return DB::transaction(function () use ($user, $celebrate): array {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $now = CarbonImmutable::now();
            $progress = $this->measure($user, $now);
            $catalog = $this->catalogForUser($user, $progress);
            $writes = [];
            $newlyEarned = [];
            $canCelebrate = $celebrate && $user->milestone_celebrations && $user->milestones_started_at !== null;

            foreach ($catalog as &$item) {
                if (! $item['unlocked'] && $item['progress'] >= $item['target']) {
                    $writes[] = [
                        'user_id' => $user->id,
                        'slug' => $item['slug'],
                        'title' => $item['title'],
                        'description' => $item['description'],
                        'icon' => $item['icon'],
                        'achieved_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $item['unlocked'] = true;
                    $item['achieved_at'] = $now->toIso8601String();

                    if ($canCelebrate) {
                        $newlyEarned[] = $item;
                    }
                }
            }
            unset($item);

            if ($writes !== []) {
                // Atomic idempotent insert prevents 1062 duplicate key crashes under concurrent TiDB/MySQL checks
                $inserted = Achievement::insertOrIgnore($writes);
                if ($inserted === 0) {
                    $newlyEarned = [];
                }
            }

            if ($user->milestones_started_at === null) {
                $user->forceFill(['milestones_started_at' => $now])->save();
            }

            return [[
                'achievements' => $catalog,
                'newly_earned' => $newlyEarned,
                'onboarding' => [
                    'profile' => (bool) $progress['profile'],
                    'subject' => $progress['subjects'] > 0,
                    'task' => $progress['saved_tasks'] > 0,
                    'availability' => $progress['availability'] > 0,
                    'focus' => $progress['focus_sessions'] > 0,
                ],
                'study_days' => $progress['month_study_days'],
            ], array_column($writes, 'slug')];
        }, attempts: 3);
    }

    public function catalogForUser(User $user, array $progress = []): array
    {
        if (! array_key_exists('tasks', $progress)) {
            $progress += $this->taskProgress($user);
        }

        $earned = $user->achievements()->get()->keyBy('slug');
        $catalog = [];

        foreach (config('milestones') as $category => $group) {
            foreach ($group['items'] as $slug => [$title, $metric, $target, $description]) {
                $row = $earned->get($slug);
                $current = min($progress[$metric] ?? 0, $target);
                $unlocked = $row !== null && (
                    ! in_array($metric, self::CORRECTABLE_TASK_METRICS, true) || $current >= $target
                );
                $catalog[] = [
                    'slug' => $slug,
                    'title' => $title,
                    'description' => $description,
                    'category' => $category,
                    'category_title' => $group['title'],
                    'icon' => $group['icon'],
                    'tone' => $group['tone'],
                    'family' => $metric,
                    'action_url' => match ($metric) {
                        'reviewers', 'reviewed_notes' => '/reviewers',
                        'focus_sessions' => '/focus',
                        'study_minutes', 'best_week_minutes' => '/study-sessions',
                        'scheduled_reviews', 'relearned' => '/flashcards/practice',
                        default => $group['route'],
                    },
                    'target' => $target,
                    'progress' => $unlocked ? $target : $current,
                    'unlocked' => $unlocked,
                    'achieved_at' => $unlocked ? $row->achieved_at?->toIso8601String() : null,
                ];
            }
        }

        return $catalog;
    }

    public function recordWeeklyGoal(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $now = CarbonImmutable::now();
            $week = $now->startOfWeek()->toDateString();
            $minutes = $user->studySessions()->whereBetween('session_date', [$week, $now->toDateString()])->sum('duration_minutes');

            $this->saveGoalSnapshot($user, $week, (int) $minutes, $now);
        }, attempts: 3);
    }

    private function measure(User $user, CarbonImmutable $now): array
    {
        $today = $now->toDateString();
        $week = $now->startOfWeek()->toDateString();
        $uid = $user->id;
        $characterLength = DB::connection()->getDriverName() === 'sqlite' ? 'LENGTH' : 'CHAR_LENGTH';

        // Collapse 13 independent scalar counts into 1 round-trip (huge win on remote MySQL / TiDB)
        $stats = DB::selectOne(
            "SELECT
                (SELECT COUNT(*) FROM subjects WHERE user_id = ?) AS subjects_count,
                (SELECT COUNT(*) FROM study_availabilities WHERE user_id = ?) AS availability_count,
                (SELECT COUNT(*) FROM flashcards WHERE user_id = ?) AS cards_count,
                (SELECT COUNT(*) FROM study_plans WHERE user_id = ?) AS plans_count,
                (SELECT COUNT(*) FROM study_blocks WHERE user_id = ? AND study_plan_id IS NOT NULL AND status = 'completed') AS completed_blocks_count,
                (SELECT COUNT(*) FROM exam_preparations WHERE user_id = ?) AS exams_count,
                (SELECT COUNT(*) FROM exam_topics WHERE is_reviewed = 1 AND exam_preparation_id IN (SELECT id FROM exam_preparations WHERE user_id = ?)) AS exam_topics_count,
                (SELECT COUNT(*) FROM exam_preparations ep WHERE ep.user_id = ? AND EXISTS (SELECT 1 FROM exam_topics et WHERE et.exam_preparation_id = ep.id) AND NOT EXISTS (SELECT 1 FROM exam_topics et WHERE et.exam_preparation_id = ep.id AND et.is_reviewed = 0)) AS prepared_exams_count,
                (SELECT COUNT(*) FROM weekly_reflections WHERE user_id = ? AND week_start_date <= ? AND ({$characterLength}(TRIM(COALESCE(went_well, ''))) >= 10 OR {$characterLength}(TRIM(COALESCE(challenges, ''))) >= 10 OR {$characterLength}(TRIM(COALESCE(improvements, ''))) >= 10 OR {$characterLength}(TRIM(COALESCE(next_week_priorities, ''))) >= 10)) AS reflections_count,
                (SELECT COUNT(*) FROM tasks t INNER JOIN subjects s ON s.id = t.subject_id WHERE t.user_id = ? AND t.status != 'Completed' AND s.archived_at IS NULL) AS active_tasks_count,
                (SELECT COUNT(*) FROM tasks t INNER JOIN subjects s ON s.id = t.subject_id WHERE t.user_id = ? AND t.status != 'Completed' AND s.archived_at IS NULL AND t.due_date < ?) AS overdue_tasks_count,
                (SELECT COUNT(*) FROM reviewers WHERE user_id = ?) AS reviewers_total,
                (SELECT COUNT(last_reviewed_at) FROM reviewers WHERE user_id = ?) AS reviewers_reviewed,
                (SELECT COUNT(*) FROM flashcard_reviews WHERE user_id = ? AND is_scheduled = 1) AS scheduled_reviews_total,
                (SELECT COALESCE(SUM(CASE WHEN prev_state = 'relearning' AND next_state = 'review' THEN 1 ELSE 0 END), 0) FROM flashcard_reviews WHERE user_id = ? AND is_scheduled = 1) AS relearned_total",
            [$uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $week, $uid, $uid, $today, $uid, $uid, $uid, $uid]
        );

        $taskProgress = $this->taskProgress($user);
        $clearDeadlines = ((int) $stats->active_tasks_count) > 0 && ((int) $stats->overdue_tasks_count) === 0;
        $subjects = (int) $stats->subjects_count;
        $availability = (int) $stats->availability_count;
        $profile = filled($user->name) && filled($user->program) && filled($user->semester);

        $daily = $user->studySessions()->where('session_date', '<=', $today)->toBase()
            ->selectRaw('session_date, SUM(duration_minutes) as minutes, COUNT(focus_session_id) as focus_sessions')
            ->groupBy('session_date')->get();
        $studyDays = $daily->where('minutes', '>=', 15);
        $focusSessions = (int) $daily->sum('focus_sessions');
        $weeks = $daily->groupBy(fn ($day) => CarbonImmutable::parse($day->session_date)->startOfWeek()->toDateString())
            ->map(fn ($days) => (int) $days->sum('minutes'));
        $this->saveGoalSnapshot($user, $week, $weeks->get($week, 0), $now);

        $plans = (int) $stats->plans_count;
        $scheduledReviewsTotal = (int) $stats->scheduled_reviews_total;

        return [
            'profile' => (int) $profile,
            'setup' => (int) $profile + (int) ($subjects > 0) + (int) ($taskProgress['saved_tasks'] > 0) + (int) ($availability > 0) + (int) ($focusSessions > 0),
            'subjects' => $subjects,
            ...$taskProgress,
            'clear_deadlines' => (int) $clearDeadlines,
            'focus_sessions' => $focusSessions,
            'study_minutes' => (int) $daily->sum('minutes'),
            'best_week_minutes' => $weeks->max() ?? 0,
            'study_days' => $studyDays->count(),
            'month_study_days' => $studyDays->where('session_date', '>=', $now->startOfMonth()->toDateString())->count(),
            'goal_weeks' => DB::table('weekly_study_goals')->where('user_id', $uid)->whereNotNull('reached_at')->count(),
            'reviewers' => (int) $stats->reviewers_total,
            'reviewed_notes' => (int) $stats->reviewers_reviewed,
            'cards' => (int) $stats->cards_count,
            'scheduled_reviews' => $scheduledReviewsTotal,
            'relearned' => (int) $stats->relearned_total,
            'availability' => $availability,
            'plans' => $plans,
            'blocks' => (int) $stats->completed_blocks_count,
            'exams' => (int) $stats->exams_count,
            'exam_topics' => (int) $stats->exam_topics_count,
            'prepared_exams' => (int) $stats->prepared_exams_count,
            'reflections' => (int) $stats->reflections_count,
            'journey' => (int) ($plans > 0) + (int) $studyDays->isNotEmpty() + (int) ($scheduledReviewsTotal > 0),
        ];
    }

    private function taskProgress(User $user): array
    {
        $taskCounts = $user->tasks()->toBase()->selectRaw(
            "COUNT(*) as saved, SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as finished, "
            ."SUM(CASE WHEN status = 'Completed' AND DATE(completed_at) <= due_date THEN 1 ELSE 0 END) as on_time, "
            ."SUM(CASE WHEN status = 'Completed' AND DATE(completed_at) < due_date THEN 1 ELSE 0 END) as early, "
            ."SUM(CASE WHEN status = 'Completed' AND DATE(completed_at) > due_date THEN 1 ELSE 0 END) as late"
        )->first();

        return [
            'saved_tasks' => (int) $taskCounts->saved,
            'tasks' => (int) $taskCounts->finished,
            'on_time_tasks' => (int) $taskCounts->on_time,
            'early_tasks' => (int) $taskCounts->early,
            'late_tasks' => (int) $taskCounts->late,
            'subtasks' => TaskSubtask::query()->where('is_completed', true)
                ->whereIn('task_id', $user->tasks()->select('id'))->count(),
        ];
    }

    private function saveGoalSnapshot(User $user, string $week, int $minutes, CarbonImmutable $now): void
    {
        $key = ['user_id' => $user->id, 'week_start' => $week];
        $query = DB::table('weekly_study_goals')->where($key);
        $snapshot = $query->first();

        if ($snapshot?->reached_at !== null) {
            return;
        }

        $goal = $user->weekly_study_goal_hours * 60;
        if ($goal > 0 && ($snapshot === null || (int) $snapshot->goal_minutes !== $goal || $minutes >= $goal)) {
            $incoming = DB::connection()->getDriverName() === 'sqlite' ? 'excluded.%s' : 'VALUES(%s)';

            DB::table('weekly_study_goals')->upsert(
                $key + ['goal_minutes' => $goal, 'reached_at' => $minutes >= $goal ? $now : null],
                array_keys($key),
                [
                    'goal_minutes' => DB::raw(sprintf("CASE WHEN reached_at IS NULL THEN {$incoming} ELSE goal_minutes END", 'goal_minutes')),
                    'reached_at' => DB::raw(sprintf("COALESCE(reached_at, {$incoming})", 'reached_at')),
                ],
            );
        }
    }
}
