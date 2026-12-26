<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Single-query per-user domain change stamps used by both /api/sync/state
 * and version-keyed server response caching (instant repeat loads, zero stale data).
 */
final class SyncVersionService
{
    /**
     * Compute compact per-domain change stamps for a user in a single SQL round-trip.
     *
     * @return array{versions: array<string, string>, unread_notifications_count: int}
     */
    public function stateForUser(User $user): array
    {
        $uid = (int) $user->id;

        $row = DB::selectOne(
            'SELECT
                (SELECT COUNT(*) FROM subjects WHERE user_id = ?) AS subjects_cnt,
                (SELECT MAX(updated_at) FROM subjects WHERE user_id = ?) AS subjects_max,
                (SELECT COUNT(*) FROM tasks WHERE user_id = ?) AS tasks_cnt,
                (SELECT MAX(updated_at) FROM tasks WHERE user_id = ?) AS tasks_max,
                (SELECT COUNT(*) FROM task_subtasks WHERE task_id IN (SELECT id FROM tasks WHERE user_id = ?)) AS subtasks_cnt,
                (SELECT MAX(updated_at) FROM task_subtasks WHERE task_id IN (SELECT id FROM tasks WHERE user_id = ?)) AS subtasks_max,
                (SELECT COUNT(*) FROM reviewers WHERE user_id = ?) AS reviewers_cnt,
                (SELECT MAX(updated_at) FROM reviewers WHERE user_id = ?) AS reviewers_max,
                (SELECT COUNT(*) FROM study_sessions WHERE user_id = ?) AS sessions_cnt,
                (SELECT MAX(updated_at) FROM study_sessions WHERE user_id = ?) AS sessions_max,
                (SELECT COUNT(*) FROM study_blocks WHERE user_id = ?) AS blocks_cnt,
                (SELECT MAX(updated_at) FROM study_blocks WHERE user_id = ?) AS blocks_max,
                (SELECT COUNT(*) FROM study_availabilities WHERE user_id = ?) AS avail_cnt,
                (SELECT MAX(updated_at) FROM study_availabilities WHERE user_id = ?) AS avail_max,
                (SELECT COUNT(*) FROM availability_exceptions WHERE user_id = ?) AS exc_cnt,
                (SELECT MAX(updated_at) FROM availability_exceptions WHERE user_id = ?) AS exc_max,
                (SELECT MAX(updated_at) FROM study_preferences WHERE user_id = ?) AS prefs_max,
                (SELECT COUNT(*) FROM recovery_plans WHERE user_id = ?) AS recovery_cnt,
                (SELECT MAX(updated_at) FROM recovery_plans WHERE user_id = ?) AS recovery_max,
                (SELECT COUNT(*) FROM flashcards WHERE user_id = ?) AS cards_cnt,
                (SELECT MAX(updated_at) FROM flashcards WHERE user_id = ?) AS cards_max,
                (SELECT COUNT(*) FROM flashcard_decks WHERE user_id = ?) AS decks_cnt,
                (SELECT MAX(updated_at) FROM flashcard_decks WHERE user_id = ?) AS decks_max,
                (SELECT COUNT(*) FROM flashcard_review_sessions WHERE user_id = ?) AS revsess_cnt,
                (SELECT MAX(updated_at) FROM flashcard_review_sessions WHERE user_id = ?) AS revsess_max,
                (SELECT COUNT(*) FROM flashcard_reviews WHERE user_id = ?) AS reviews_cnt,
                (SELECT COUNT(*) FROM subject_topics WHERE user_id = ?) AS topics_cnt,
                (SELECT MAX(updated_at) FROM subject_topics WHERE user_id = ?) AS topics_max,
                (SELECT COUNT(*) FROM exam_preparations WHERE user_id = ?) AS exams_cnt,
                (SELECT MAX(updated_at) FROM exam_preparations WHERE user_id = ?) AS exams_max,
                (SELECT COUNT(*) FROM exam_topics WHERE exam_preparation_id IN (SELECT id FROM exam_preparations WHERE user_id = ?)) AS exam_topics_cnt,
                (SELECT MAX(updated_at) FROM exam_topics WHERE exam_preparation_id IN (SELECT id FROM exam_preparations WHERE user_id = ?)) AS exam_topics_max,
                (SELECT COUNT(*) FROM learning_recommendation_states WHERE user_id = ?) AS rec_states_cnt,
                (SELECT MAX(updated_at) FROM learning_recommendation_states WHERE user_id = ?) AS rec_states_max,
                (SELECT COUNT(*) FROM notifications WHERE user_id = ?) AS notif_cnt,
                (SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0) AS notif_unread,
                (SELECT MAX(updated_at) FROM notifications WHERE user_id = ?) AS notif_max,
                (SELECT COUNT(*) FROM weekly_reflections WHERE user_id = ?) AS refl_cnt,
                (SELECT MAX(updated_at) FROM weekly_reflections WHERE user_id = ?) AS refl_max,
                (SELECT COUNT(*) FROM achievements WHERE user_id = ?) AS ach_cnt,
                (SELECT MAX(updated_at) FROM achievements WHERE user_id = ?) AS ach_max',
            array_fill(0, 41, $uid),
        );

        $avatarHash = $user->avatar_data ? (string) crc32((string) $user->avatar_data) : '0';
        $accountStamp = implode(':', [
            (string) ($user->updated_at?->timestamp ?? 0),
            (string) ($user->email_verified_at?->timestamp ?? 0),
            (string) ($user->two_factor_confirmed_at?->timestamp ?? 0),
            $avatarHash,
        ]);

        return [
            'versions' => [
                'account' => $accountStamp,
                'subjects' => "{$row->subjects_cnt}:{$row->subjects_max}",
                'tasks' => "{$row->tasks_cnt}:{$row->tasks_max}:{$row->subtasks_cnt}:{$row->subtasks_max}",
                'reviewers' => "{$row->reviewers_cnt}:{$row->reviewers_max}",
                'sessions' => "{$row->sessions_cnt}:{$row->sessions_max}",
                'planner' => "{$row->blocks_cnt}:{$row->blocks_max}:{$row->avail_cnt}:{$row->avail_max}:{$row->exc_cnt}:{$row->exc_max}:{$row->prefs_max}:{$row->recovery_cnt}:{$row->recovery_max}",
                'learning' => "{$row->cards_cnt}:{$row->cards_max}:{$row->decks_cnt}:{$row->decks_max}:{$row->revsess_cnt}:{$row->revsess_max}:{$row->reviews_cnt}:{$row->topics_cnt}:{$row->topics_max}:{$row->exams_cnt}:{$row->exams_max}:{$row->exam_topics_cnt}:{$row->exam_topics_max}:{$row->rec_states_cnt}:{$row->rec_states_max}",
                'notifications' => "{$row->notif_cnt}:{$row->notif_unread}:{$row->notif_max}",
                'reflections' => "{$row->refl_cnt}:{$row->refl_max}:{$row->ach_cnt}:{$row->ach_max}",
            ],
            'unread_notifications_count' => (int) ($row->notif_unread ?? 0),
        ];
    }

    /**
     * Cache a computed payload keyed by the exact version stamps of its dependent domains.
     * Any write to those domains changes the stamp immediately, preventing stale responses.
     *
     * @param  array<int, string>  $domains
     * @param  callable(): array<string, mixed>  $compute
     * @return array<string, mixed>
     */
    public function rememberForUser(
        User $user,
        array $domains,
        string $bucket,
        callable $compute,
        int $ttlSeconds = 90,
        ?int $timeSliceSeconds = null,
        bool $storeUnderPostComputeStamp = false,
    ): array {
        $cacheKey = $this->buildCacheKey($user, $domains, $bucket, $timeSliceSeconds);
        $hit = Cache::get($cacheKey);
        if (is_array($hit)) {
            return $hit;
        }

        $value = $compute();
        Cache::put($cacheKey, $value, $ttlSeconds);

        if ($storeUnderPostComputeStamp) {
            $postKey = $this->buildCacheKey($user, $domains, $bucket, $timeSliceSeconds);
            if ($postKey !== $cacheKey) {
                Cache::put($postKey, $value, $ttlSeconds);
            }
        }

        return $value;
    }

    /**
     * @param  array<int, string>  $domains
     */
    private function buildCacheKey(
        User $user,
        array $domains,
        string $bucket,
        ?int $timeSliceSeconds = null,
    ): string {
        $state = $this->stateForUser($user);
        $parts = [CarbonImmutable::today()->toDateString()];

        if ($timeSliceSeconds !== null && $timeSliceSeconds > 0) {
            $parts[] = (string) intdiv(CarbonImmutable::now()->timestamp, $timeSliceSeconds);
        }

        foreach ($domains as $domain) {
            $parts[] = $domain.'='.($state['versions'][$domain] ?? '');
        }

        $fingerprint = substr(hash('sha256', implode('|', $parts)), 0, 24);

        return "sp:resp:v1:{$user->id}:{$bucket}:{$fingerprint}";
    }
}
