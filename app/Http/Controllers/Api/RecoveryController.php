<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecoveryPlan;
use App\Models\StudyBlock;
use App\Services\RecoveryAssessmentService;
use App\Services\RecoverySchedulingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecoveryController extends Controller
{
    public function assessment(Request $request, RecoveryAssessmentService $service): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
        ]);

        return response()->json([
            'data' => $service->assess($request->user(), (int) ($validated['days'] ?? 7)),
        ]);
    }

    public function resolveBlock(Request $request, StudyBlock $block): JsonResponse
    {
        abort_if($block->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['completed', 'cancelled'])],
        ]);

        if ($block->status === 'completed' && $validated['action'] !== 'completed') {
            return response()->json(['message' => 'Completed blocks are preserved as study history.'], 422);
        }

        $block->update([
            'status' => $validated['action'],
            'completed_at' => $validated['action'] === 'completed' ? ($block->completed_at ?? now()) : null,
        ]);

        return response()->json([
            'message' => $validated['action'] === 'completed'
                ? 'Block marked as completed.'
                : 'Missed block dismissed from recovery.',
        ]);
    }

    public function preview(Request $request, RecoverySchedulingService $service): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'strategy' => ['nullable', Rule::in(RecoveryPlan::STRATEGIES)],
            'compare_all' => ['nullable', 'boolean'],
        ]);

        $days = (int) ($validated['days'] ?? 7);

        if ($request->boolean('compare_all', empty($validated['strategy']))) {
            return response()->json([
                'data' => $service->compareAll($request->user(), $days),
            ]);
        }

        return response()->json([
            'data' => $service->previewStrategy($request->user(), (string) $validated['strategy'], $days),
        ]);
    }

    public function accept(Request $request, RecoverySchedulingService $service): JsonResponse
    {
        $validated = $request->validate([
            'strategy' => ['required', Rule::in(RecoveryPlan::STRATEGIES)],
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'fingerprint' => ['required', 'string', 'size:64'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'reason' => ['nullable', 'string', 'max:500'],
            'edited_blocks' => ['nullable', 'array', 'max:60'],
            'edited_blocks.*.subject_id' => ['required_with:edited_blocks', 'integer'],
            'edited_blocks.*.task_id' => ['nullable', 'integer'],
            'edited_blocks.*.reviewer_id' => ['nullable', 'integer'],
            'edited_blocks.*.rescheduled_from_block_id' => ['nullable', 'integer'],
            'edited_blocks.*.scheduled_start' => ['required_with:edited_blocks', 'date'],
            'edited_blocks.*.planned_minutes' => ['required_with:edited_blocks', 'integer', 'min:10', 'max:240'],
            'edited_blocks.*.block_type' => ['nullable', 'string', 'max:24'],
            'edited_blocks.*.reason' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $service->accept(
            $request->user(),
            $validated['strategy'],
            (int) ($validated['days'] ?? 7),
            $validated['fingerprint'],
            $validated['idempotency_key'] ?? null,
            $validated['edited_blocks'] ?? null,
            $validated['reason'] ?? null,
        );

        return response()->json([
            'message' => $result['already_accepted']
                ? 'This recovery plan was already applied.'
                : 'Recovery plan applied to your study schedule.',
            'already_accepted' => $result['already_accepted'],
            'recovery_plan_id' => $result['recovery_plan']->id,
            'blocks' => $result['blocks'],
        ]);
    }

    public function reject(Request $request, RecoverySchedulingService $service): JsonResponse
    {
        $validated = $request->validate([
            'strategy' => ['required', Rule::in(RecoveryPlan::STRATEGIES)],
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'fingerprint' => ['required', 'string', 'size:64'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $plan = $service->reject(
            $request->user(),
            $validated['strategy'],
            (int) ($validated['days'] ?? 7),
            $validated['fingerprint'],
            $validated['reason'] ?? null,
        );

        return response()->json([
            'message' => 'Kept your existing schedule unchanged.',
            'recovery_plan_id' => $plan->id,
        ]);
    }

    public function history(Request $request, RecoverySchedulingService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->historyAndOutcomes($request->user()),
        ]);
    }
}
