<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExamPreparation;
use App\Models\ExamTopic;
use App\Models\Task;
use App\Services\ExamPreparationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExamPrepController extends Controller
{
    public function index(Request $request, ExamPreparationService $service): JsonResponse
    {
        $user = $request->user();
        $examTasks = $user->tasks()
            ->with('subject')
            ->where('task_type', 'Exam')
            ->orderBy('due_date')
            ->get();

        $items = $examTasks->map(fn (Task $t) => $service->buildForTask($user, $t))->values();

        return response()->json(['data' => $items]);
    }

    public function ensureForTask(Request $request, Task $task, ExamPreparationService $service): JsonResponse
    {
        abort_if($task->user_id !== $request->user()->id, 404);
        if ($task->task_type !== 'Exam') {
            return response()->json(['message' => 'Exam preparation is only available for tasks of type Exam.'], 422);
        }

        ExamPreparation::firstOrCreate(
            ['task_id' => $task->id],
            ['user_id' => $request->user()->id, 'target_recall_percent' => 80]
        );

        $task->load('subject');

        return response()->json([
            'data' => $service->buildForTask($request->user(), $task),
        ]);
    }

    public function update(Request $request, ExamPreparation $prep, ExamPreparationService $service): JsonResponse
    {
        abort_if($prep->user_id !== $request->user()->id, 404);
        $userId = $request->user()->id;

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'target_recall_percent' => ['sometimes', 'integer', 'min:50', 'max:100'],
            'flashcard_ids' => ['sometimes', 'array'],
            'flashcard_ids.*' => ['integer', Rule::exists('flashcards', 'id')->where('user_id', $userId)],
        ]);

        $prep->update(collect($validated)->only(['notes', 'target_recall_percent'])->all());

        if (array_key_exists('flashcard_ids', $validated)) {
            $prep->flashcards()->sync($validated['flashcard_ids']);
        }

        $prep->load('task.subject');

        return response()->json([
            'message' => 'Exam preparation updated.',
            'data' => $service->buildForTask($request->user(), $prep->task),
        ]);
    }

    public function storeTopic(Request $request, ExamPreparation $prep, ExamPreparationService $service): JsonResponse
    {
        abort_if($prep->user_id !== $request->user()->id, 404);
        $userId = $request->user()->id;
        $subjectId = $prep->task?->subject_id;

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'reviewer_id' => ['nullable', Rule::exists('reviewers', 'id')->where('user_id', $userId)],
            'deck_id' => ['nullable', Rule::exists('flashcard_decks', 'id')->where('user_id', $userId)],
            'subject_topic_id' => [
                'nullable',
                Rule::exists('subject_topics', 'id')->where(function ($q) use ($userId, $subjectId): void {
                    $q->where('user_id', $userId);
                    if ($subjectId) {
                        $q->where('subject_id', $subjectId);
                    }
                }),
            ],
        ]);

        $prep->topics()->create($validated);
        $prep->touch();
        $prep->load('task.subject');

        return response()->json([
            'message' => 'Exam topic added.',
            'data' => $service->buildForTask($request->user(), $prep->task),
        ], 201);
    }

    public function updateTopic(Request $request, ExamPreparation $prep, ExamTopic $topic, ExamPreparationService $service): JsonResponse
    {
        abort_if($prep->user_id !== $request->user()->id || $topic->exam_preparation_id !== $prep->id, 404);
        $userId = $request->user()->id;
        $subjectId = $prep->task?->subject_id;

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_reviewed' => ['sometimes', 'boolean'],
            'reviewer_id' => ['nullable', Rule::exists('reviewers', 'id')->where('user_id', $userId)],
            'deck_id' => ['nullable', Rule::exists('flashcard_decks', 'id')->where('user_id', $userId)],
            'subject_topic_id' => [
                'nullable',
                Rule::exists('subject_topics', 'id')->where(function ($q) use ($userId, $subjectId): void {
                    $q->where('user_id', $userId);
                    if ($subjectId) {
                        $q->where('subject_id', $subjectId);
                    }
                }),
            ],
        ]);

        if (array_key_exists('is_reviewed', $validated)) {
            $validated['reviewed_at'] = $validated['is_reviewed'] ? ($topic->reviewed_at ?? now()) : null;
        }

        $topic->update($validated);
        $prep->touch();
        $prep->load('task.subject');

        return response()->json([
            'message' => 'Exam topic updated.',
            'data' => $service->buildForTask($request->user(), $prep->task),
        ]);
    }

    public function destroyTopic(Request $request, ExamPreparation $prep, ExamTopic $topic, ExamPreparationService $service): JsonResponse
    {
        abort_if($prep->user_id !== $request->user()->id || $topic->exam_preparation_id !== $prep->id, 404);
        $topic->delete();
        $prep->touch();
        $prep->load('task.subject');

        return response()->json([
            'message' => 'Exam topic removed.',
            'data' => $service->buildForTask($request->user(), $prep->task),
        ]);
    }
}
