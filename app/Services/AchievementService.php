<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\ExamTopic;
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
                Achievement::insert($writes);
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
        $taskProgress = $this->taskProgress($user);
        $active = $user->tasks()->where('status', '!=', 'Completed')
            ->whereHas('subject', fn ($subject) => $subject->whereNull('archived_at'));
        $clearDeadlines = (clone $active)->exists() && ! $active->where('due_date', '<', $today)->exists();
        $subjects = $user->subjects()->count();
        $availability = $user->studyAvailabilities()->count();
        $profile = filled($user->name) && filled($user->program) && filled($user->semester);
        $notes = $user->reviewers()->toBase()->selectRaw('COUNT(*) as total, COUNT(last_reviewed_at) as reviewed')->first();

        $daily = $user->studySessions()->where('session_date', '<=', $today)->toBase()
            ->selectRaw('session_date, SUM(duration_minutes) as minutes, COUNT(focus_session_id) as focus_sessions')
            ->groupBy('session_date')->get();
        $studyDays = $daily->where('minutes', '>=', 15);
        $focusSessions = (int) $daily->sum('focus_sessions');
        $weeks = $daily->groupBy(fn ($day) => CarbonImmutable::parse($day->session_date)->startOfWeek()->toDateString())
            ->map(fn ($days) => (int) $days->sum('minutes'));
        $week = $now->startOfWeek()->toDateString();
        $this->saveGoalSnapshot($user, $week, $weeks->get($week, 0), $now);

        $reviews = $user->flashcardReviews()->where('is_scheduled', true)->toBase()->selectRaw(
            "COUNT(*) as total, SUM(CASE WHEN prev_state = 'relearning' AND next_state = 'review' THEN 1 ELSE 0 END) as relearned"
        )->first();
        $plans = $user->studyPlans()->count();
        $characterLength = DB::connection()->getDriverName() === 'sqlite' ? 'LENGTH' : 'CHAR_LENGTH';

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
            'goal_weeks' => DB::table('weekly_study_goals')->where('user_id', $user->id)->whereNotNull('reached_at')->count(),
            'reviewers' => (int) $notes->total,
            'reviewed_notes' => (int) $notes->reviewed,
            'cards' => $user->flashcards()->count(),
            'scheduled_reviews' => (int) $reviews->total,
            'relearned' => (int) $reviews->relearned,
            'availability' => $availability,
            'plans' => $plans,
            'blocks' => $user->studyBlocks()->whereNotNull('study_plan_id')->where('status', 'completed')->count(),
            'exams' => $user->examPreparations()->count(),
            'exam_topics' => ExamTopic::query()->where('is_reviewed', true)
                ->whereIn('exam_preparation_id', $user->examPreparations()->select('id'))->count(),
            'prepared_exams' => $user->examPreparations()->has('topics')
                ->whereDoesntHave('topics', fn ($topics) => $topics->where('is_reviewed', false))->count(),
            'reflections' => $user->weeklyReflections()->toBase()->where('week_start_date', '<=', $week)
                ->whereRaw("({$characterLength}(TRIM(COALESCE(went_well, ''))) >= 10 OR {$characterLength}(TRIM(COALESCE(challenges, ''))) >= 10 OR {$characterLength}(TRIM(COALESCE(improvements, ''))) >= 10 OR {$characterLength}(TRIM(COALESCE(next_week_priorities, ''))) >= 10)")
                ->count(),
            'journey' => (int) ($plans > 0) + (int) $studyDays->isNotEmpty() + (int) ($reviews->total > 0),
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
            DB::table('weekly_study_goals')->updateOrInsert($key, [
                'goal_minutes' => $goal,
                'reached_at' => $minutes >= $goal ? $now : null,
            ]);
        }
    }
}
