<?php

namespace App\Services;

use App\Models\LearningRecommendationState;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

/**
 * Centralized, deduplicated, evidence-thresholded academic recommendations.
 * Never fabricates insights when data is insufficient.
 */
final class RecommendationService
{
    public function __construct(
        private readonly WorkloadForecastService $forecastService,
        private readonly ReviewQueueService $reviewQueueService,
        private readonly BehaviorAnalyticsService $behaviorService,
        private readonly ExamPreparationService $examPrepService,
        private readonly ?KnowledgeGapService $knowledgeGapService = null,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forUser(User $user, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $recs = [];

        $forecast = $this->forecastService->forecastForPeriod($user, $now->startOfDay(), 7, $now);
        if ($forecast['classification'] === 'Overloaded') {
            $recs[] = [
                'type' => 'workload',
                'priority' => 1,
                'title' => 'More study time may be needed this week',
                'explanation' => $forecast['explanation'],
                'evidence' => count($forecast['deadline_shortfalls']).' tasks may need more time before they’re due.',
                'period' => 'Next 7 days',
                'action_label' => 'Simulate adjustments',
                'action_url' => '/scenarios',
            ];
        } elseif (! $forecast['has_availability_configured']) {
            $recs[] = [
                'type' => 'availability',
                'priority' => 2,
                'title' => 'Set weekly study availability',
                'explanation' => 'Add the days and times you can study so StudyPilot can suggest a schedule that fits.',
                'evidence' => 'No recurring study windows configured.',
                'period' => 'Ongoing',
                'action_label' => 'Set availability',
                'action_url' => '/settings#availability',
            ];
        } elseif (count($forecast['deadline_shortfalls']) > 0) {
            $recs[] = [
                'type' => 'deadline_shortfall',
                'priority' => 2,
                'title' => 'Short-term deadline conflict detected',
                'explanation' => $forecast['deadline_shortfalls'][0]['reason'],
                'evidence' => count($forecast['deadline_shortfalls']).' tasks may need extra study time before they’re due.',
                'period' => 'Next 7 days',
                'action_label' => 'Open study plan',
                'action_url' => '/study-plan',
            ];
        }

        $queue = $this->reviewQueueService->build($user, null, null, null, 'scheduled', $now);
        if ($queue['counts']['overdue'] >= 2) {
            $recs[] = [
                'type' => 'recall_backlog',
                'priority' => 2,
                'title' => 'Overdue flashcard review backlog',
                'explanation' => "{$queue['counts']['overdue']} scheduled review cards are overdue and waiting in your daily queue.",
                'evidence' => "Total due today: {$queue['counts']['included_today']} (~{$queue['counts']['estimated_minutes']}m).",
                'period' => 'Today',
                'action_label' => 'Start recall',
                'action_url' => '/flashcards/practice',
            ];
        }

        $behavior = $this->behaviorService->buildForUser($user, 30, $now);
        foreach ($behavior['effort_estimation']['by_task_type'] as $g) {
            if ($g['median_ratio'] > 1.2) {
                $recs[] = [
                    'type' => 'effort_estimate',
                    'priority' => 3,
                    'title' => "Consider more buffer for {$g['task_type']} estimates",
                    'explanation' => $g['suggestion'],
                    'evidence' => "Based on {$g['sample_size']} comparable completed tasks.",
                    'period' => 'Historical',
                    'action_label' => 'Review analytics',
                    'action_url' => '/analytics',
                ];
            }
        }

        if ($behavior['planned_vs_actual']['missed_blocks'] >= 2 && ($behavior['planned_vs_actual']['completed_blocks'] + $behavior['planned_vs_actual']['missed_blocks']) >= 3) {
            $recs[] = [
                'type' => 'planning_blocks',
                'priority' => 3,
                'title' => 'Revisit scheduled block length',
                'explanation' => "{$behavior['planned_vs_actual']['missed_blocks']} recent study blocks were missed. Shorter preferred blocks may fit more consistently.",
                'evidence' => 'Last 30 days elapsed study blocks.',
                'period' => 'Last 30 days',
                'action_label' => 'Adjust preferences',
                'action_url' => '/settings#availability',
            ];
        }

        $upcomingExams = $user->tasks()
            ->with('subject')
            ->where('task_type', 'Exam')
            ->where('status', '!=', 'Completed')
            ->whereBetween('due_date', [$now->toDateString(), $now->addDays(10)->toDateString()])
            ->orderBy('due_date')
            ->take(2)
            ->get();

        foreach ($upcomingExams as $exam) {
            $prep = $this->examPrepService->buildForTask($user, $exam, $now);
            if ($prep['indicators']['total_topics'] === 0 || $prep['indicators']['due_backlog'] > 0) {
                $recs[] = [
                    'type' => 'exam_prep',
                    'priority' => 2,
                    'title' => "Prepare for {$exam->title}",
                    'explanation' => $prep['indicators']['total_topics'] === 0
                        ? 'No coverage topics defined yet for this upcoming exam.'
                        : "{$prep['indicators']['due_backlog']} linked flashcard(s) are due or unreviewed before {$exam->due_date?->toDateString()}.",
                    'evidence' => "{$prep['indicators']['reviewed_topics']}/{$prep['indicators']['total_topics']} topics reviewed.",
                    'period' => 'Before exam',
                    'action_label' => 'Open exam prep',
                    'action_url' => "/exam-prep?task_id={$exam->id}",
                ];
            }
        }

        // Merge top grounded topic-level learning recommendations (Phase 11D) without duplicating engines
        if (Schema::hasTable('subject_topics')) {
            $gapService = $this->knowledgeGapService ?? app(KnowledgeGapService::class);
            $gapAnalysis = $gapService->analyzeForUser($user, null, $now);
            foreach (array_slice($gapAnalysis['recommendations'], 0, 3) as $topicRec) {
                $recs[] = $topicRec;
            }
        }

        // Respect non-punitive dismissed/completed cooldowns across all recommendations
        $suppressedKeys = [];
        if (Schema::hasTable('learning_recommendation_states')) {
            $suppressedKeys = LearningRecommendationState::query()
                ->where('user_id', $user->id)
                ->whereIn('status', ['dismissed', 'completed'])
                ->where('cooldown_until', '>', $now)
                ->pluck('recommendation_key')
                ->flip()
                ->all();
        }

        $deduped = [];
        foreach ($recs as $r) {
            $key = $r['recommendation_key'] ?? ($r['type'].':'.md5($r['title']));
            $r['recommendation_key'] = $key;
            if (isset($suppressedKeys[$key]) || isset($deduped[$key])) {
                continue;
            }
            $deduped[$key] = $r;
        }
        $recs = array_values($deduped);

        usort($recs, fn ($a, $b) => ($a['priority'] <=> $b['priority']) ?: strcmp($a['type'], $b['type']));

        return array_slice($recs, 0, 6);
    }
}
