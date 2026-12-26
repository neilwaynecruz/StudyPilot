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
     * Each table uses a single-pass aggregate (count + max updated_at) to halve DB scans.
     *
     * @return array{versions: array<string, string>, unread_notifications_count: int, etag: string}
     */
    public function stateForUser(User $user): array
    {
        $uid = (int) $user->id;
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $pair = static fn (string $countExpr = 'COUNT(*)', string $maxExpr = 'MAX(updated_at)'): string => $isSqlite
            ? "({$countExpr} || ':' || COALESCE({$maxExpr}, ''))"
            : "CONCAT({$countExpr}, ':', COALESCE({$maxExpr}, ''))";

        $p = $pair();
        $notifExpr = $isSqlite
            ? "(COUNT(*) || ':' || COALESCE(SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END), 0) || ':' || COALESCE(MAX(updated_at), ''))"
            : "CONCAT(COUNT(*), ':', COALESCE(SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END), 0), ':', COALESCE(MAX(updated_at), ''))";

        $row = DB::selectOne(
            "SELECT
                (SELECT {$p} FROM subjects WHERE user_id = ?) AS subjects_v,
                (SELECT {$p} FROM tasks WHERE user_id = ?) AS tasks_v,
                (SELECT {$p} FROM task_subtasks WHERE task_id IN (SELECT id FROM tasks WHERE user_id = ?)) AS subtasks_v,
                (SELECT {$p} FROM reviewers WHERE user_id = ?) AS reviewers_v,
                (SELECT {$p} FROM study_sessions WHERE user_id = ?) AS sessions_v,
                (SELECT {$p} FROM study_blocks WHERE user_id = ?) AS blocks_v,
                (SELECT {$p} FROM study_availabilities WHERE user_id = ?) AS avail_v,
                (SELECT {$p} FROM availability_exceptions WHERE user_id = ?) AS exc_v,
                (SELECT COALESCE(MAX(updated_at), '') FROM study_preferences WHERE user_id = ?) AS prefs_v,
                (SELECT {$p} FROM recovery_plans WHERE user_id = ?) AS recovery_v,
                (SELECT {$p} FROM flashcards WHERE user_id = ?) AS cards_v,
                (SELECT {$p} FROM flashcard_decks WHERE user_id = ?) AS decks_v,
                (SELECT {$p} FROM flashcard_review_sessions WHERE user_id = ?) AS revsess_v,
                (SELECT COUNT(*) FROM flashcard_reviews WHERE user_id = ?) AS reviews_cnt,
                (SELECT {$p} FROM subject_topics WHERE user_id = ?) AS topics_v,
                (SELECT {$p} FROM exam_preparations WHERE user_id = ?) AS exams_v,
                (SELECT {$p} FROM exam_topics WHERE exam_preparation_id IN (SELECT id FROM exam_preparations WHERE user_id = ?)) AS exam_topics_v,
                (SELECT {$p} FROM learning_recommendation_states WHERE user_id = ?) AS rec_states_v,
                (SELECT {$notifExpr} FROM notifications WHERE user_id = ?) AS notif_v,
                (SELECT {$p} FROM weekly_reflections WHERE user_id = ?) AS refl_v,
                (SELECT {$p} FROM achievements WHERE user_id = ?) AS ach_v",
            array_fill(0, 21, $uid),
        );

        $avatarHash = $user->avatar_data ? (string) crc32((string) $user->avatar_data) : '0';
        $accountStamp = implode(':', [
            (string) ($user->updated_at?->timestamp ?? 0),
            (string) ($user->email_verified_at?->timestamp ?? 0),
            (string) ($user->two_factor_confirmed_at?->timestamp ?? 0),
            $avatarHash,
        ]);

        $notifParts = explode(':', (string) ($row->notif_v ?? '0:0:'), 3);
        $unreadCount = (int) ($notifParts[1] ?? 0);

        $versions = [
            'account' => $accountStamp,
            'subjects' => (string) ($row->subjects_v ?? '0:'),
            'tasks' => "{$row->tasks_v}:{$row->subtasks_v}",
            'reviewers' => (string) ($row->reviewers_v ?? '0:'),
            'sessions' => (string) ($row->sessions_v ?? '0:'),
            'planner' => "{$row->blocks_v}:{$row->avail_v}:{$row->exc_v}:{$row->prefs_v}:{$row->recovery_v}",
            'learning' => "{$row->cards_v}:{$row->decks_v}:{$row->revsess_v}:{$row->reviews_cnt}:{$row->topics_v}:{$row->exams_v}:{$row->exam_topics_v}:{$row->rec_states_v}",
            'notifications' => (string) ($row->notif_v ?? '0:0:'),
            'reflections' => "{$row->refl_v}:{$row->ach_v}",
        ];

        $etag = 'W/"'.substr(hash('sha256', implode('|', $versions).'|'.$unreadCount), 0, 16).'"';

        return [
            'versions' => $versions,
            'unread_notifications_count' => $unreadCount,
            'etag' => $etag,
        ];
    }

    /**
     * Cache a computed payload keyed by the exact version stamps of its dependent domains.
     * Payloads are JSON-normalized to pure arrays/scalars so Laravel 13's `allowed_classes => false`
     * cache deserialization can never corrupt Collection/Carbon instances into incomplete objects.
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

        /** @var array<string, mixed> $value */
        $value = json_decode(json_encode($compute(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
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

        return "sp:resp:v2:{$user->id}:{$bucket}:{$fingerprint}";
    }
}
