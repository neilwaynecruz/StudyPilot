<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\User;
use Carbon\CarbonImmutable;

final class AchievementService
{
    public const DEFINITIONS = [
        [
            'slug' => 'first_task_completed',
            'title' => 'First Victory',
            'description' => 'Completed your first academic task.',
            'icon' => 'check-circle',
        ],
        [
            'slug' => 'ten_tasks_completed',
            'title' => 'Momentum Builder',
            'description' => 'Completed 10 academic tasks.',
            'icon' => 'trophy',
        ],
        [
            'slug' => 'five_hours_week',
            'title' => 'Deep Focus Week',
            'description' => 'Studied at least 5 hours in a single week.',
            'icon' => 'flame',
        ],
        [
            'slug' => 'zero_overdue',
            'title' => 'Deadline Master',
            'description' => 'Kept zero overdue tasks with active coursework.',
            'icon' => 'shield-check',
        ],
        [
            'slug' => 'reviewed_five_topics',
            'title' => 'Active Recall Pro',
            'description' => 'Reviewed 5 or more reviewer topics.',
            'icon' => 'book-open',
        ],
        [
            'slug' => 'early_finisher',
            'title' => 'Ahead of Schedule',
            'description' => 'Finished a task before its due date.',
            'icon' => 'sparkles',
        ],
    ];

    /**
     * Evaluate and persist newly unlocked achievements idempotently.
     *
     * @return array<int, Achievement>
     */
    public function syncForUser(User $user): array
    {
        $weekStart = CarbonImmutable::today()->startOfWeek()->toDateString();
        $today = CarbonImmutable::today()->toDateString();

        $completedCount = $user->tasks()->where('status', 'Completed')->count();
        $activeCount = $user->tasks()->where('status', '!=', 'Completed')->count();
        $overdueCount = $user->tasks()
            ->where('status', '!=', 'Completed')
            ->whereDate('due_date', '<', $today)
            ->count();

        $weekMinutes = (int) $user->studySessions()
            ->whereDate('session_date', '>=', $weekStart)
            ->sum('duration_minutes');

        $reviewedCount = $user->reviewers()->whereNotNull('last_reviewed_at')->count();

        $earlyFinishExists = $user->tasks()
            ->where('status', 'Completed')
            ->whereNotNull('completed_at')
            ->get()
            ->contains(fn ($t) => $t->due_date && $t->completed_at->toDateString() < $t->due_date->toDateString());

        $checks = [
            'first_task_completed' => $completedCount >= 1,
            'ten_tasks_completed' => $completedCount >= 10,
            'five_hours_week' => $weekMinutes >= 300,
            'zero_overdue' => $activeCount >= 1 && $overdueCount === 0,
            'reviewed_five_topics' => $reviewedCount >= 5,
            'early_finisher' => $earlyFinishExists,
        ];

        $existingSlugs = $user->achievements()->pluck('slug')->all();
        $newlyEarned = [];

        foreach (self::DEFINITIONS as $def) {
            if (($checks[$def['slug']] ?? false) && ! in_array($def['slug'], $existingSlugs, true)) {
                $newlyEarned[] = $user->achievements()->create([
                    'slug' => $def['slug'],
                    'title' => $def['title'],
                    'description' => $def['description'],
                    'icon' => $def['icon'],
                    'achieved_at' => now(),
                ]);
            }
        }

        return $newlyEarned;
    }

    /**
     * Return all achievement definitions merged with user unlock state.
     *
     * @return array<int, array<string, mixed>>
     */
    public function catalogForUser(User $user): array
    {
        $earned = $user->achievements()->get()->keyBy('slug');

        return array_map(function (array $def) use ($earned): array {
            $row = $earned->get($def['slug']);

            return [
                ...$def,
                'unlocked' => $row !== null,
                'achieved_at' => $row?->achieved_at?->toIso8601String(),
            ];
        }, self::DEFINITIONS);
    }
}
