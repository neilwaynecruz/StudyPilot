<?php

namespace App\Services;

use App\Models\ExamTopic;
use App\Models\LearningRecommendationState;
use App\Models\SubjectTopic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Explainable knowledge-gap detection and grounded learning recommendation service.
 * Reuses TopicMasteryService and integrates into the centralized RecommendationService.
 */
final class KnowledgeGapService
{
    public const GAP_LABELS = [
        'repeated_difficulty' => 'Repeated Difficulty',
        'needs_attention' => 'Needs Attention',
        'review_recommended' => 'Review Recommended',
        'insufficient_practice' => 'Insufficient Practice',
        'improving' => 'Improving',
        'performing_well' => 'Performing Well',
    ];

    public function __construct(
        private readonly TopicMasteryService $masteryService,
    ) {}

    /**
     * Analyze all active topics (optionally filtered by subject) into structured gap classifications
     * and grounded, deduplicated learning recommendations.
     *
     * @return array{
     *   gaps: array<int, array<string, mixed>>,
     *   confidence_divergences: array<int, array<string, mixed>>,
     *   improving_topics: array<int, array<string, mixed>>,
     *   insufficient_topics: array<int, array<string, mixed>>,
     *   recommendations: array<int, array<string, mixed>>,
     *   counts: array<string, int>
     * }
     */
    public function analyzeForUser(
        User $user,
        ?int $subjectId = null,
        ?CarbonImmutable $now = null,
        ?array $precomputedMastery = null,
        ?Collection $preloadedUpcomingExams = null,
        ?Collection $preloadedTopics = null,
        ?Collection $preloadedSubjects = null,
        bool $includeRecommendationStates = true,
    ): array {
        $now ??= CarbonImmutable::now();

        if ($preloadedTopics !== null) {
            /** @var Collection<int, SubjectTopic> $topics */
            $topics = $preloadedTopics;
            if ($preloadedSubjects !== null) {
                $subjectsById = $preloadedSubjects->keyBy('id');
                $topics->each(function (SubjectTopic $topic) use ($subjectsById): void {
                    if (! $topic->relationLoaded('subject') && $subjectsById->has($topic->subject_id)) {
                        $topic->setRelation('subject', $subjectsById->get($topic->subject_id));
                    }
                });
            }
            if ($topics->contains(fn (SubjectTopic $t) => ! $t->relationLoaded('subject'))) {
                $topics->load('subject:id,name,code,color');
            }
        } else {
            $topicsQuery = SubjectTopic::query()
                ->where('user_id', $user->id)
                ->active()
                ->whereHas('subject', fn ($q) => $q->active())
                ->with([
                    'subject:id,name,code,color',
                    'flashcards' => fn ($q) => $q->active()->select('flashcards.id'),
                    'flashcardDecks' => fn ($q) => $q->active()->withCount(['cards as active_cards_count' => fn ($cq) => $cq->whereNull('archived_at')]),
                    'reviewers:id,title,topic,confidence_level',
                ])
                ->orderBy('subject_id')
                ->orderBy('display_order')
                ->orderBy('name');

            if ($subjectId !== null) {
                $topicsQuery->where('subject_id', $subjectId);
            }

            /** @var Collection<int, SubjectTopic> $topics */
            $topics = $topicsQuery->get();
        }
        if ($topics->isEmpty()) {
            return [
                'gaps' => [],
                'confidence_divergences' => [],
                'improving_topics' => [],
                'insufficient_topics' => [],
                'recommendations' => [],
                'counts' => [
                    'repeated_difficulty' => 0,
                    'needs_attention' => 0,
                    'review_recommended' => 0,
                    'insufficient_practice' => 0,
                    'improving' => 0,
                    'performing_well' => 0,
                ],
            ];
        }

        $masteryMap = $precomputedMastery ?? $this->masteryService->evaluateAllForUser($user, $subjectId, false, $now);

        // Map upcoming exams (next 14 days) by topic_id and by subject_id
        $upcomingExams = $preloadedUpcomingExams ?? $user->tasks()
            ->where('task_type', 'Exam')
            ->where('status', '!=', 'Completed')
            ->whereBetween('due_date', [$now->toDateString(), $now->addDays(14)->toDateString()])
            ->orderBy('due_date')
            ->get(['id', 'subject_id', 'title', 'due_date']);

        $examBySubject = $upcomingExams->groupBy('subject_id')->map(fn (Collection $g) => $g->first());

        $examLinksByTopic = $upcomingExams->isEmpty()
            ? collect()
            : ExamTopic::query()
                ->whereIn('subject_topic_id', $topics->pluck('id'))
                ->whereHas('examPreparation.task', fn ($q) => $q
                    ->where('user_id', $user->id)
                    ->where('status', '!=', 'Completed')
                    ->whereBetween('due_date', [$now->toDateString(), $now->addDays(14)->toDateString()]))
                ->with('examPreparation.task:id,subject_id,title,due_date')
                ->get()
                ->groupBy('subject_topic_id')
                ->map(fn (Collection $g) => $g->first()?->examPreparation?->task);

        $states = $includeRecommendationStates
            ? LearningRecommendationState::query()
                ->where('user_id', $user->id)
                ->get()
                ->keyBy('recommendation_key')
            : collect();

        $counts = [
            'repeated_difficulty' => 0,
            'needs_attention' => 0,
            'review_recommended' => 0,
            'insufficient_practice' => 0,
            'improving' => 0,
            'performing_well' => 0,
        ];

        $gaps = [];
        $divergences = [];
        $improving = [];
        $insufficient = [];
        $recommendations = [];

        foreach ($topics as $topic) {
            $m = $masteryMap[$topic->id] ?? null;
            if (! $m) {
                continue;
            }

            $exam = $examLinksByTopic->get($topic->id) ?? $examBySubject->get($topic->subject_id);
            $daysToExam = $exam?->due_date
                ? (int) $now->startOfDay()->diffInDays(CarbonImmutable::parse($exam->due_date->toDateString())->startOfDay(), false)
                : null;

            $classification = $this->classifyGap($m, $daysToExam);
            $counts[$classification]++;

            $availableCards = $topic->flashcards->count()
                + (int) $topic->flashcardDecks->sum(fn ($d) => isset($d->active_cards_count) ? (int) $d->active_cards_count : ($d->relationLoaded('cards') ? $d->cards->count() : 0));
            $availableReviewers = $topic->reviewers->count();

            $action = $this->chooseGroundedAction($topic, $availableCards, $availableReviewers, $exam);
            $reason = $this->buildPlainExplanation($topic, $classification, $m, $exam, $daysToExam, $action);

            $urgencyScore = $this->computeUrgencyScore($classification, $m, $daysToExam);

            $entry = [
                'topic_id' => $topic->id,
                'topic_name' => $topic->name,
                'subject' => $topic->subject ? [
                    'id' => $topic->subject->id,
                    'name' => $topic->subject->name,
                    'code' => $topic->subject->code,
                    'color' => $topic->subject->color,
                ] : null,
                'classification' => $classification,
                'classification_label' => self::GAP_LABELS[$classification],
                'urgency_score' => $urgencyScore,
                'mastery_score' => $m['score'],
                'mastery_status' => $m['status'],
                'score_delta' => $m['score_delta'] ?? null,
                'confidence' => $m['confidence'],
                'upcoming_exam' => $exam ? [
                    'task_id' => $exam->id,
                    'title' => $exam->title,
                    'due_date' => $exam->due_date?->toDateString(),
                    'days_until' => $daysToExam,
                ] : null,
                'resources' => [
                    'active_cards' => $availableCards,
                    'reviewers' => $availableReviewers,
                ],
                'identified' => $reason['identified'],
                'evidence' => $reason['evidence'],
                'why_it_matters' => $reason['why_it_matters'],
                'action_label' => $action['label'],
                'action_url' => $action['url'],
                'recommendation_key' => "topic_gap:{$topic->id}:{$classification}",
            ];

            if (($m['confidence']['divergence'] ?? 'none') === 'overconfident') {
                $divergences[] = $entry;
            }

            if (in_array($classification, ['repeated_difficulty', 'needs_attention', 'review_recommended'], true)) {
                $gaps[] = $entry;
            } elseif ($classification === 'improving') {
                $improving[] = $entry;
            } elseif ($classification === 'insufficient_practice') {
                $insufficient[] = $entry;
            }

            // Build personalized learning recommendations for actionable gaps or exam-bound unpracticed topics
            $shouldRecommend = in_array($classification, ['repeated_difficulty', 'needs_attention', 'review_recommended'], true)
                || ($classification === 'insufficient_practice' && $daysToExam !== null && $daysToExam <= 10 && ($availableCards > 0 || $availableReviewers > 0));

            if ($shouldRecommend) {
                $recKey = $entry['recommendation_key'];
                $state = $states->get($recKey);
                $isSuppressed = $state
                    && in_array($state->status, ['dismissed', 'completed'], true)
                    && $state->cooldown_until
                    && $state->cooldown_until->gt($now)
                    && ! ($classification === 'repeated_difficulty' && $daysToExam !== null && $daysToExam <= 3);

                if (! $isSuppressed) {
                    $recommendations[] = [
                        'recommendation_key' => $recKey,
                        'type' => 'topic_'.$classification,
                        'priority' => $urgencyScore >= 75 ? 1 : ($urgencyScore >= 50 ? 2 : 3),
                        'urgency_score' => $urgencyScore,
                        'topic_id' => $topic->id,
                        'subject_code' => $topic->subject?->code,
                        'classification' => $classification,
                        'classification_label' => self::GAP_LABELS[$classification],
                        'title' => $reason['title'],
                        'explanation' => $reason['identified'].' '.$reason['why_it_matters'],
                        'identified' => $reason['identified'],
                        'evidence' => $reason['evidence'],
                        'why_it_matters' => $reason['why_it_matters'],
                        'period' => $exam ? "Exam in {$daysToExam}d" : 'Learning focus',
                        'action_label' => $action['label'],
                        'action_url' => $action['url'],
                        'state' => $state?->status ?? 'generated',
                    ];
                }
            }
        }

        usort($gaps, fn ($a, $b) => ($b['urgency_score'] <=> $a['urgency_score']) ?: strcmp($a['topic_name'], $b['topic_name']));
        usort($recommendations, fn ($a, $b) => ($b['urgency_score'] <=> $a['urgency_score']) ?: strcmp($a['title'], $b['title']));
        usort($improving, fn ($a, $b) => (($b['score_delta'] ?? 0) <=> ($a['score_delta'] ?? 0)) ?: strcmp($a['topic_name'], $b['topic_name']));

        return [
            'gaps' => array_values($gaps),
            'confidence_divergences' => array_values($divergences),
            'improving_topics' => array_values($improving),
            'insufficient_topics' => array_values($insufficient),
            'recommendations' => array_slice($recommendations, 0, 5),
            'counts' => $counts,
        ];
    }

    /**
     * Persist non-punitive student interaction state for a recommendation key.
     */
    public function recordState(User $user, string $recommendationKey, string $status, ?CarbonImmutable $now = null): LearningRecommendationState
    {
        $now ??= CarbonImmutable::now();

        $cooldown = match ($status) {
            'dismissed' => $now->addDays(7),
            'completed' => $now->addDays(3),
            default => null,
        };

        return LearningRecommendationState::updateOrCreate(
            [
                'user_id' => $user->id,
                'recommendation_key' => $recommendationKey,
            ],
            [
                'status' => $status,
                'acted_at' => $now,
                'cooldown_until' => $cooldown,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $m
     */
    public function classifyGap(array $m, ?int $daysToExam): string
    {
        if ($m['score'] === null || $m['status'] === 'insufficient_data') {
            return 'insufficient_practice';
        }

        $score = (int) $m['score'];
        $ev = $m['evidence'];
        $strip = $m['attempt_strip'] ?? [];

        // Check repeated difficulty: >=2 consecutive recent Again/Incorrect OR >=2 relearning cards OR >=50% hard/again in last 6
        $lastSix = array_slice($strip, -6);
        $strugglesInLastSix = count(array_filter($lastSix, fn ($a) => ! ($a['is_positive'] ?? false)));

        $trailingAgain = 0;
        foreach (array_reverse($strip) as $attempt) {
            if (in_array($attempt['rating'] ?? '', ['again', 'incorrect'], true)) {
                $trailingAgain++;
            } else {
                break;
            }
        }

        if (
            $ev['total_events'] >= 3
            && (
                $trailingAgain >= 2
                || ($ev['relearning_cards'] ?? 0) >= 2
                || (count($lastSix) >= 4 && ($strugglesInLastSix / count($lastSix)) >= 0.50 && $score < 65)
            )
        ) {
            return 'repeated_difficulty';
        }

        if ($score < 50) {
            return 'needs_attention';
        }

        $overdue = (int) ($ev['overdue_cards'] ?? 0);
        $daysSince = $ev['days_since_last'];
        $overconfident = ($m['confidence']['divergence'] ?? 'none') === 'overconfident';

        if (
            $overdue >= 2
            || ($daysSince !== null && $daysSince > 14)
            || ($daysToExam !== null && $daysToExam <= 10 && $score < 75)
            || $overconfident
        ) {
            return 'review_recommended';
        }

        $delta = $m['score_delta'] ?? null;
        if ($delta !== null && $delta >= 10) {
            return 'improving';
        }

        if ($score >= 75) {
            return 'performing_well';
        }

        return 'review_recommended';
    }

    /**
     * Choose an action pointing strictly to resources that actually exist for this student.
     *
     * @return array{label: string, url: string}
     */
    private function chooseGroundedAction(SubjectTopic $topic, int $availableCards, int $availableReviewers, mixed $exam): array
    {
        if ($availableCards > 0) {
            return [
                'label' => 'Practice topic flashcards',
                'url' => "/flashcards/practice?mode=scheduled&topic_id={$topic->id}",
            ];
        }

        if ($availableReviewers > 0) {
            return [
                'label' => 'Revisit linked reviewer',
                'url' => "/reviewers?topic_id={$topic->id}",
            ];
        }

        if ($exam) {
            return [
                'label' => 'Open exam prep',
                'url' => "/exam-prep?task_id={$exam->id}",
            ];
        }

        return [
            'label' => 'Add study material',
            'url' => "/subjects/{$topic->subject_id}",
        ];
    }

    /**
     * Build transparent 5-part student-friendly explanation.
     *
     * @param  array<string, mixed>  $m
     * @param  array{label: string, url: string}  $action
     * @return array{title: string, identified: string, evidence: string, why_it_matters: string}
     */
    private function buildPlainExplanation(
        SubjectTopic $topic,
        string $classification,
        array $m,
        mixed $exam,
        ?int $daysToExam,
        array $action,
    ): array {
        $name = $topic->name;
        $score = $m['score'];
        $ev = $m['evidence'];
        $examClause = $exam && $daysToExam !== null
            ? "You have {$exam->title} in {$daysToExam} ".($daysToExam === 1 ? 'day' : 'days').'.'
            : 'Short, focused recall now helps keep this concept fresh.';

        if ($classification === 'repeated_difficulty') {
            return [
                'title' => "{$name} needs focused practice",
                'identified' => "{$name} shows repeated difficulty in recent practice.",
                'evidence' => "Current indicator: {$score}% across {$ev['total_events']} reviews".($ev['relearning_cards'] > 0 ? " ({$ev['relearning_cards']} card(s) in relearning)." : '.'),
                'why_it_matters' => $examClause.' '.($action['label'] === 'Practice topic flashcards' ? 'Reviewing the tough cards next will help stabilize recall.' : 'Revisiting your notes before quizzing again can clear up sticking points.'),
            ];
        }

        if ($classification === 'needs_attention') {
            return [
                'title' => "Strengthen {$name}",
                'identified' => "{$name} is currently below target recall.",
                'evidence' => "Current indicator: {$score}% across {$ev['total_events']} recorded reviews.",
                'why_it_matters' => $examClause,
            ];
        }

        if ($classification === 'review_recommended') {
            $detail = ($m['confidence']['divergence'] ?? '') === 'overconfident'
                ? 'Your self-rated confidence is higher than your recent practice results.'
                : (($ev['overdue_cards'] ?? 0) >= 2
                    ? "{$ev['overdue_cards']} scheduled flashcards are overdue."
                    : (($ev['days_since_last'] ?? 0) > 14
                        ? "Last practiced {$ev['days_since_last']} days ago."
                        : "Current indicator is {$score}% before your upcoming exam."));

            return [
                'title' => "Review {$name}",
                'identified' => "{$name} is ready for a quick refresh.",
                'evidence' => $detail,
                'why_it_matters' => $examClause,
            ];
        }

        if ($classification === 'insufficient_practice') {
            return [
                'title' => "Start practicing {$name}",
                'identified' => "{$name} does not have enough practice yet to measure progress.",
                'evidence' => "{$ev['total_events']} of 3 minimum reviews recorded.",
                'why_it_matters' => $examClause,
            ];
        }

        if ($classification === 'improving') {
            return [
                'title' => "{$name} is improving",
                'identified' => "{$name} gained +{$m['score_delta']} points since your earlier snapshot.",
                'evidence' => "Now at {$score}% across {$ev['total_events']} reviews.",
                'why_it_matters' => 'Keep up light scheduled reviews to lock in retention.',
            ];
        }

        return [
            'title' => "{$name} is on track",
            'identified' => "{$name} is performing well.",
            'evidence' => "Indicator at {$score}% across {$ev['total_events']} reviews.",
            'why_it_matters' => 'Scheduled spaced reviews will maintain this smoothly.',
        ];
    }

    /**
     * @param  array<string, mixed>  $m
     */
    private function computeUrgencyScore(string $classification, array $m, ?int $daysToExam): int
    {
        $base = match ($classification) {
            'repeated_difficulty' => 78,
            'needs_attention' => 68,
            'review_recommended' => 50,
            'insufficient_practice' => 30,
            'improving' => 15,
            default => 10,
        };

        if ($daysToExam !== null && $daysToExam <= 7) {
            $base += 18;
        } elseif ($daysToExam !== null && $daysToExam <= 14) {
            $base += 10;
        }

        if (($m['confidence']['divergence'] ?? 'none') === 'overconfident') {
            $base += 8;
        }

        if ($m['score'] !== null && $m['score'] < 40) {
            $base += 6;
        }

        return min(100, $base);
    }
}
