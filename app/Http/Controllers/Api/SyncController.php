<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Lightweight, single-query change-detection endpoint for cross-device and cross-tab live sync.
 * Clients compare compact domain stamps and only refresh modules whose data actually changed.
 */
class SyncController extends Controller
{
    public function state(Request $request): JsonResponse
    {
        $user = $request->user();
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
            array_fill(0, 40, $uid),
        );

        $avatarHash = $user->avatar_data ? (string) crc32((string) $user->avatar_data) : '0';
        $accountStamp = implode(':', [
            (string) ($user->updated_at?->timestamp ?? 0),
            (string) ($user->email_verified_at?->timestamp ?? 0),
            (string) ($user->two_factor_confirmed_at?->timestamp ?? 0),
            $avatarHash,
        ]);

        return response()->json([
            'versions' => [
                'account' => $accountStamp,
                'subjects' => "{$row->subjects_cnt}:{$row->subjects_max}",
                'tasks' => "{$row->tasks_cnt}:{$row->tasks_max}:{$row->subtasks_cnt}:{$row->subtasks_max}",
                'reviewers' => "{$row->reviewers_cnt}:{$row->reviewers_max}",
                'sessions' => "{$row->sessions_cnt}:{$row->sessions_max}",
                'planner' => "{$row->blocks_cnt}:{$row->blocks_max}:{$row->avail_cnt}:{$row->avail_max}:{$row->exc_cnt}:{$row->exc_max}:{$row->prefs_max}:{$row->recovery_cnt}:{$row->recovery_max}",
                'learning' => "{$row->cards_cnt}:{$row->cards_max}:{$row->decks_cnt}:{$row->decks_max}:{$row->revsess_cnt}:{$row->revsess_max}:{$row->topics_cnt}:{$row->topics_max}:{$row->exams_cnt}:{$row->exams_max}:{$row->exam_topics_cnt}:{$row->exam_topics_max}:{$row->rec_states_cnt}:{$row->rec_states_max}",
                'notifications' => "{$row->notif_cnt}:{$row->notif_unread}:{$row->notif_max}",
                'reflections' => "{$row->refl_cnt}:{$row->refl_max}:{$row->ach_cnt}:{$row->ach_max}",
            ],
            'unread_notifications_count' => (int) ($row->notif_unread ?? 0),
            'server_time' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }
}
