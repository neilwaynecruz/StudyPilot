<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskSubtask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskSubtaskController extends Controller
{
    public function store(Request $request, Task $task): JsonResponse
    {
        abort_if($task->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
        ]);

        $subtask = $task->subtasks()->create([
            'title' => $validated['title'],
            'is_completed' => false,
        ]);

        return response()->json([
            'data' => [
                'id' => $subtask->id,
                'title' => $subtask->title,
                'is_completed' => (bool) $subtask->is_completed,
            ],
        ], 201);
    }

    public function update(Request $request, Task $task, TaskSubtask $subtask): JsonResponse
    {
        abort_if($task->user_id !== $request->user()->id || $subtask->task_id !== $task->id, 404);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'is_completed' => ['sometimes', 'boolean'],
        ]);

        $subtask->update($validated);

        return response()->json([
            'data' => [
                'id' => $subtask->id,
                'title' => $subtask->title,
                'is_completed' => (bool) $subtask->is_completed,
            ],
        ]);
    }

    public function destroy(Request $request, Task $task, TaskSubtask $subtask): JsonResponse
    {
        abort_if($task->user_id !== $request->user()->id || $subtask->task_id !== $task->id, 404);

        $subtask->delete();

        return response()->json(['message' => 'Subtask removed.']);
    }
}
