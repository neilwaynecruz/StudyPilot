<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\ScenarioSimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScenarioController extends Controller
{
    public function simulate(Request $request, ScenarioSimulationService $service): JsonResponse
    {
        $userId = $request->user()->id;

        $validated = $request->validate([
            'days' => ['sometimes', 'integer', 'min:1', 'max:14'],
            'added_tasks' => ['sometimes', 'array', 'max:10'],
            'added_tasks.*.title' => ['required', 'string', 'max:140'],
            'added_tasks.*.subject_code' => ['nullable', 'string', 'max:24'],
            'added_tasks.*.task_type' => ['nullable', Rule::in(Task::TYPES)],
            'added_tasks.*.priority' => ['nullable', Rule::in(Task::PRIORITIES)],
            'added_tasks.*.difficulty' => ['nullable', Rule::in(Task::DIFFICULTIES)],
            'added_tasks.*.due_date' => ['required', 'date'],
            'added_tasks.*.estimated_hours' => ['required', 'numeric', 'min:0.25', 'max:80'],
            'task_overrides' => ['sometimes', 'array', 'max:20'],
            'task_overrides.*.task_id' => ['required', 'integer', Rule::exists('tasks', 'id')->where('user_id', $userId)],
            'task_overrides.*.exclude' => ['sometimes', 'boolean'],
            'task_overrides.*.due_date' => ['nullable', 'date'],
            'task_overrides.*.estimated_hours' => ['nullable', 'numeric', 'min:0.25', 'max:80'],
            'task_overrides.*.priority' => ['nullable', Rule::in(Task::PRIORITIES)],
            'task_overrides.*.difficulty' => ['nullable', Rule::in(Task::DIFFICULTIES)],
            'unavailable_dates' => ['sometimes', 'array', 'max:14'],
            'unavailable_dates.*' => ['date'],
            'extra_daily_minutes' => ['sometimes', 'integer', 'min:-360', 'max:360'],
            'daily_study_limit_override' => ['nullable', 'integer', 'min:30', 'max:720'],
            'extra_review_minutes' => ['sometimes', 'integer', 'min:0', 'max:600'],
        ]);

        $result = $service->simulate(
            $request->user(),
            (int) ($validated['days'] ?? 7),
            $validated
        );

        return response()->json($result);
    }
}
