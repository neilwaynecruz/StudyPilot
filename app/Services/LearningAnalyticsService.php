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
        $todayStartStr = $todayStart->toDateTimeString();
        $todayDateStr = $todayStart->toDateString();
        $nowStr = $now->toDateTimeString();
        $windowStart = $todayStart->subDays(29);

        // Single flat base query avoids hydrating hundreds of Eloquent models & Carbon casts
        $activeCards = $user->flashcards()
            ->toBase()
            ->join('flashcard_decks', 'flashcard_decks.id', '=', 'flashcards.deck_id')
            ->join('subjects', 'subjects.id', '=', 'flashcard_decks.subject_id')
            ->leftJoin('reviewers', 'reviewers.id', '=', 'flashcards.reviewer_id')
            ->whereNull('flashcards.archived_at')
            ->whereNull('flashcard_decks.archived_at')
            ->whereNull('subjects.archived_at')
            ->select([
                'flashcards.id',
                'flashcards.topic',
                'flashcards.state',
                'flashcards.due_at',
                'flashcard_decks.name as deck_name',
                'subjects.code as subject_code',
                'reviewers.topic as reviewer_topic',
                'reviewers.confidence_level as reviewer_confidence',
            ])
            ->get();

        $reviews30d = $user->flashcardReviews()
            ->where('reviewed_at', '>=', $windowStart)
            ->toBase()
            ->selectRaw('is_scheduled, flashcard_id, rating, DATE(reviewed_at) as review_day, COUNT(*) as total')
            ->groupBy('is_scheduled', 'flashcard_id', 'rating', 'review_day')
            ->get();

        $freePractice30d = 0;
        $totalScheduled = 0;
        $ratings = array_fill_keys(Flashcard::RATINGS, 0);
        $reviewsByDay = [];
        $cardReviewStats = []; // [flashcard_id => ['total' => int, 'struggles' => int]]

        foreach ($reviews30d as $row) {
            $cnt = (int) $row->total;
            if (! $row->is_scheduled) {
                $freePractice30d += $cnt;

                continue;
            }
            $totalScheduled += $cnt;
            if (isset($ratings[$row->rating])) {
                $ratings[$row->rating] += $cnt;
            }
            $dayKey = (string) $row->review_day;
            $reviewsByDay[$dayKey] = ($reviewsByDay[$dayKey] ?? 0) + $cnt;

            $cid = (int) $row->flashcard_id;
            if (! isset($cardReviewStats[$cid])) {
                $cardReviewStats[$cid] = ['total' => 0, 'struggles' => 0];
            }
            $cardReviewStats[$cid]['total'] += $cnt;
            if ($row->rating === 'again' || $row->rating === 'hard') {
                $cardReviewStats[$cid]['struggles'] += $cnt;
            }
        }

        $goodOrEasy = $ratings['good'] + $ratings['easy'];
        $recallSuccessRate = $totalScheduled >= self::MIN_REVIEWS_FOR_RATE
            ? round(($goodOrEasy / $totalScheduled) * 100, 1)
            : null;

        // Single pass over active cards for states, due/overdue counts, 7-day due load, and topic buckets
        $states = ['new' => 0, 'learning' => 0, 'review' => 0, 'relearning' => 0];
        $dueNow = 0;
        $overdueCount = 0;
        $dueByDay = [];
        $topicBuckets = [];

        foreach ($activeCards as $c) {
            $state = (string) $c->state;
            if (isset($states[$state])) {
                $states[$state]++;
            }

            $dueAt = $c->due_at !== null ? (string) $c->due_at : null;
            $isOverdue = false;
            if ($state !== 'new' && $dueAt !== null) {
                if ($dueAt <= $nowStr) {
                    $dueNow++;
                }
                if ($state === 'review' && $dueAt < $todayStartStr) {
                    $overdueCount++;
                    $isOverdue = true;
                }
                $dueDate = substr($dueAt, 0, 10);
                $bucketDate = $dueDate < $todayDateStr ? $todayDateStr : $dueDate;
                $dueByDay[$bucketDate] = ($dueByDay[$bucketDate] ?? 0) + 1;
            }

            $subjectCode = $c->subject_code ?: 'GEN';
            $topicName = trim((string) ($c->topic ?: $c->reviewer_topic ?: $c->deck_name ?: 'General'));
            $key = $subjectCode.'::'.$topicName;

            if (! isset($topicBuckets[$key])) {
                $topicBuckets[$key] = [
                    'subject_code' => $subjectCode,
                    'topic' => $topicName,
                    'evidence_reviews' => 0,
                    'struggles' => 0,
                    'relearning' => 0,
                    'overdue' => 0,
                    'low_conf' => false,
                ];
            }

            if ($state === 'relearning') {
                $topicBuckets[$key]['relearning']++;
            }
            if ($isOverdue) {
                $topicBuckets[$key]['overdue']++;
            }
            if ($c->reviewer_confidence === 'not_understood' || $c->reviewer_confidence === 'little') {
                $topicBuckets[$key]['low_conf'] = true;
            }
            $cid = (int) $c->id;
            if (isset($cardReviewStats[$cid])) {
                $topicBuckets[$key]['evidence_reviews'] += $cardReviewStats[$cid]['total'];
                $topicBuckets[$key]['struggles'] += $cardReviewStats[$cid]['struggles'];
            }
        }

        // 14-day scheduled review consistency trend
        $dailyTrend = [];
        $reviewedDaysCount = 0;
        for ($d = 13; $d >= 0; $d--) {
            $day = $todayStart->subDays($d);
            $dayStr = $day->toDateString();
            $cnt = $reviewsByDay[$dayStr] ?? 0;
            if ($cnt > 0) {
                $reviewedDaysCount++;
            }
            $dailyTrend[] = [
                'date' => $dayStr,
                'label' => $day->format('M j'),
                'count' => $cnt,
            ];
        }

        // 7-day upcoming review workload forecast (existing scheduled cards only)
        $upcomingLoad = [];
        for ($d = 0; $d < 7; $d++) {
            $day = $todayStart->addDays($d);
            $dayStr = $day->toDateString();
            $upcomingLoad[] = [
                'date' => $dayStr,
                'label' => $d === 0 ? 'Today' : $day->format('D'),
                'count' => $dueByDay[$dayStr] ?? 0,
            ];
        }

        // Combined weak-topic detection: self-reported reviewer confidence vs recorded flashcard recall difficulty
        $weakTopics = [];
        foreach ($topicBuckets as $bucket) {
            $reasons = [];
            if ($bucket['evidence_reviews'] >= 3 && $bucket['struggles'] >= 2) {
                $reasons[] = "{$bucket['struggles']} of {$bucket['evidence_reviews']} recent reviews were rated Again or Hard.";
            }
            if ($bucket['relearning'] >= 2) {
                $reasons[] = "{$bucket['relearning']} cards are currently in relearning.";
            }
            if ($bucket['overdue'] >= 3) {
                $reasons[] = "{$bucket['overdue']} cards for this topic are overdue.";
            }
            if ($bucket['low_conf']) {
                $reasons[] = 'Linked reviewer is marked as low confidence (self-reported).';
            }

            if ($reasons !== []) {
                $weakTopics[] = [
                    'topic' => $bucket['topic'],
                    'subject_code' => $bucket['subject_code'],
                    'source' => $bucket['low_conf'] && count($reasons) === 1
                        ? 'confidence'
                        : ($bucket['low_conf'] ? 'both' : 'recall'),
                    'evidence_reviews' => $bucket['evidence_reviews'],
                    'struggle_count' => $bucket['struggles'],
                    'relearning_count' => $bucket['relearning'],
                    'overdue_count' => $bucket['overdue'],
                    'reasons' => $reasons,
                ];
            }
        }

        usort($weakTopics, fn ($a, $b) => ($b['relearning_count'] <=> $a['relearning_count']) ?: ($b['struggle_count'] <=> $a['struggle_count']) ?: strcmp($a['topic'], $b['topic']));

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
