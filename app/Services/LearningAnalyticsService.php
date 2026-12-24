<?php

namespace App\Services;

use App\Models\Flashcard;
use App\Models\User;
use Carbon\CarbonImmutable;

final class LearningAnalyticsService
{
    public const MIN_REVIEWS_FOR_RATE = 3;

    /**
     * Build transparent recall, learning-state, and weak-topic analytics.
     * Separates self-rated scheduled reviews from free practice and flags insufficient data clearly.
     *
     * @return array<string, mixed>
     */
    public function buildForUser(User $user, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $todayStart = $now->startOfDay();
        $windowStart = $todayStart->subDays(29);

        $activeCards = $user->flashcards()
            ->with(['deck.subject:id,name,code,color,archived_at', 'reviewer:id,topic,confidence_level'])
            ->active()
            ->whereHas('deck', fn ($q) => $q->active()->whereHas('subject', fn ($sq) => $sq->active()))
            ->get();

        $scheduledReviews30d = $user->flashcardReviews()
            ->where('is_scheduled', true)
            ->where('reviewed_at', '>=', $windowStart)
            ->get();

        $freePractice30d = $user->flashcardReviews()
            ->where('is_scheduled', false)
            ->where('reviewed_at', '>=', $windowStart)
            ->count();

        $totalScheduled = $scheduledReviews30d->count();
        $ratings = [
            'again' => $scheduledReviews30d->where('rating', 'again')->count(),
            'hard' => $scheduledReviews30d->where('rating', 'hard')->count(),
            'good' => $scheduledReviews30d->where('rating', 'good')->count(),
            'easy' => $scheduledReviews30d->where('rating', 'easy')->count(),
        ];

        $goodOrEasy = $ratings['good'] + $ratings['easy'];
        $recallSuccessRate = $totalScheduled >= self::MIN_REVIEWS_FOR_RATE
            ? round(($goodOrEasy / $totalScheduled) * 100, 1)
            : null;

        // State breakdown for active cards (never treats unreviewed new cards as failures)
        $states = [
            'new' => $activeCards->where('state', 'new')->count(),
            'learning' => $activeCards->where('state', 'learning')->count(),
            'review' => $activeCards->where('state', 'review')->count(),
            'relearning' => $activeCards->where('state', 'relearning')->count(),
        ];

        $dueNow = $activeCards->filter(fn (Flashcard $c) => $c->state !== 'new' && $c->due_at && $c->due_at->lte($now))->count();
        $overdueCount = $activeCards->filter(fn (Flashcard $c) => $c->state === 'review' && $c->due_at && $c->due_at->lt($todayStart))->count();

        // 14-day scheduled review consistency trend
        $dailyTrend = [];
        for ($d = 13; $d >= 0; $d--) {
            $day = $todayStart->subDays($d);
            $dayStr = $day->toDateString();
            $count = $scheduledReviews30d->filter(fn ($r) => $r->reviewed_at && $r->reviewed_at->toDateString() === $dayStr)->count();
            $dailyTrend[] = [
                'date' => $dayStr,
                'label' => $day->format('M j'),
                'count' => $count,
            ];
        }

        // 7-day upcoming review workload forecast (existing scheduled cards only)
        $upcomingLoad = [];
        for ($d = 0; $d < 7; $d++) {
            $day = $todayStart->addDays($d);
            $dayStr = $day->toDateString();
            $count = $activeCards->filter(function (Flashcard $c) use ($dayStr, $d, $todayStart): bool {
                if ($c->state === 'new' || ! $c->due_at) {
                    return false;
                }
                if ($d === 0) {
                    return $c->due_at->lt($todayStart->addDay());
                }

                return $c->due_at->toDateString() === $dayStr;
            })->count();
            $upcomingLoad[] = [
                'date' => $dayStr,
                'label' => $d === 0 ? 'Today' : $day->format('D'),
                'count' => $count,
            ];
        }

        // Combined weak-topic detection: self-reported reviewer confidence vs recorded flashcard recall difficulty
        $reviewsByCard = $scheduledReviews30d->groupBy('flashcard_id');
        $weakTopics = [];

        $cardsByTopic = $activeCards->groupBy(fn (Flashcard $c) => ($c->deck?->subject?->code ?? 'GEN').'::'.trim($c->topic ?: $c->reviewer?->topic ?: $c->deck?->name ?? 'General'));

        foreach ($cardsByTopic as $key => $topicCards) {
            [$subjectCode, $topicName] = explode('::', $key, 2);
            $cardIds = $topicCards->pluck('id');
            $topicReviews = $cardIds->flatMap(fn ($id) => $reviewsByCard->get($id, collect()));
            $relearningCount = $topicCards->where('state', 'relearning')->count();
            $topicOverdue = $topicCards->filter(fn (Flashcard $c) => $c->state === 'review' && $c->due_at && $c->due_at->lt($todayStart))->count();
            $lowConfidenceReviewer = $topicCards->first(fn (Flashcard $c) => $c->reviewer?->isWeak());

            $struggles = $topicReviews->whereIn('rating', ['again', 'hard'])->count();
            $reasons = [];

            if ($topicReviews->count() >= 3 && $struggles >= 2) {
                $reasons[] = "{$struggles} of {$topicReviews->count()} recent reviews were rated Again or Hard.";
            }
            if ($relearningCount >= 2) {
                $reasons[] = "{$relearningCount} cards are currently in relearning.";
            }
            if ($topicOverdue >= 3) {
                $reasons[] = "{$topicOverdue} cards for this topic are overdue.";
            }
            if ($lowConfidenceReviewer) {
                $reasons[] = 'Linked reviewer is marked as low confidence (self-reported).';
            }

            if ($reasons !== []) {
                $weakTopics[] = [
                    'topic' => $topicName,
                    'subject_code' => $subjectCode,
                    'source' => $lowConfidenceReviewer && count($reasons) === 1
                        ? 'confidence'
                        : ($lowConfidenceReviewer ? 'both' : 'recall'),
                    'evidence_reviews' => $topicReviews->count(),
                    'struggle_count' => $struggles,
                    'relearning_count' => $relearningCount,
                    'overdue_count' => $topicOverdue,
                    'reasons' => $reasons,
                ];
            }
        }

        usort($weakTopics, fn ($a, $b) => ($b['relearning_count'] <=> $a['relearning_count']) ?: ($b['struggle_count'] <=> $a['struggle_count']) ?: strcmp($a['topic'], $b['topic']));

        $reviewedDaysCount = collect($dailyTrend)->where('count', '>', 0)->count();

        return [
            'period_days' => 30,
            'total_active_cards' => $activeCards->count(),
            'states' => $states,
            'due_now' => $dueNow,
            'overdue_count' => $overdueCount,
            'scheduled_reviews_30d' => $totalScheduled,
            'free_practice_reviews_30d' => $freePractice30d,
            'ratings_30d' => $ratings,
            'recall_success_rate' => $recallSuccessRate,
            'recall_success_label' => $recallSuccessRate === null
                ? 'Insufficient data'
                : "{$recallSuccessRate}%",
            'recall_formula' => '(Good + Easy) / scheduled reviews over the last 30 days (self-rated, min 3 reviews)',
            'reviewed_days_last_14' => $reviewedDaysCount,
            'daily_trend' => $dailyTrend,
            'upcoming_load' => $upcomingLoad,
            'weak_recall_topics' => array_slice($weakTopics, 0, 8),
        ];
    }
}
