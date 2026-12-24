<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudyBlock;
use App\Services\AdaptiveSchedulerService;
use App\Services\WorkloadForecastService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlannerController extends Controller
{
    public function forecast(Request $request, WorkloadForecastService $service): JsonResponse
    {
        $validated = $request->validate([
            'start' => ['nullable', 'date'],
            'days' => ['nullable', 'integer', 'min:1', 'max:28'],
        ]);

        $start = isset($validated['start']) ? CarbonImmutable::parse($validated['start']) : null;
        $days = (int) ($validated['days'] ?? 7);

        return response()->json($service->forecastForPeriod($request->user(), $start, $days));
    }

    public function preview(Request $request, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        $validated = $request->validate([
            'start' => ['nullable', 'date'],
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'replace_unlocked' => ['nullable', 'boolean'],
        ]);

        $start = isset($validated['start']) ? CarbonImmutable::parse($validated['start']) : null;
        $days = (int) ($validated['days'] ?? 7);
        $replaceUnlocked = (bool) ($validated['replace_unlocked'] ?? true);

        return response()->json($scheduler->preview($request->user(), $start, $days, $replaceUnlocked));
    }

    public function accept(Request $request, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        $validated = $request->validate([
            'start' => ['nullable', 'date'],
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'replace_unlocked' => ['nullable', 'boolean'],
            'fingerprint' => ['required', 'string', 'size:64'],
        ]);

        $start = isset($validated['start']) ? CarbonImmutable::parse($validated['start']) : null;
        $days = (int) ($validated['days'] ?? 7);
        $replaceUnlocked = (bool) ($validated['replace_unlocked'] ?? true);

        $result = $scheduler->accept(
            $request->user(),
            $start,
            $days,
            $replaceUnlocked,
            $validated['fingerprint']
        );

        return response()->json([
            'message' => $result['already_accepted']
                ? 'This plan was already accepted.'
                : 'Study plan saved to your schedule.',
            'plan_id' => $result['plan']->id,
            'already_accepted' => $result['already_accepted'],
            'blocks' => $result['blocks'],
        ]);
    }

    public function reschedulePreview(Request $request, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
        ]);

        return response()->json($scheduler->previewReschedule($request->user(), (int) ($validated['days'] ?? 7)));
    }

    public function rescheduleAccept(Request $request, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
            'fingerprint' => ['required', 'string', 'size:64'],
        ]);

        $result = $scheduler->accept(
            $request->user(),
            CarbonImmutable::today(),
            (int) ($validated['days'] ?? 7),
            true,
            $validated['fingerprint']
        );

        return response()->json([
            'message' => $result['already_accepted']
                ? 'This rescheduling proposal was already applied.'
                : 'Rescheduled study plan applied.',
            'plan_id' => $result['plan']->id,
            'already_accepted' => $result['already_accepted'],
            'blocks' => $result['blocks'],
        ]);
    }

    public function blocks(Request $request, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        $query = $request->user()->studyBlocks()
            ->with(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic'])
            ->orderBy('scheduled_start');

        if ($request->filled('start') && $request->filled('end')) {
            $query->whereBetween('scheduled_start', [
                CarbonImmutable::parse((string) $request->query('start'))->startOfDay(),
                CarbonImmutable::parse((string) $request->query('end'))->endOfDay(),
            ]);
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        return response()->json([
            'data' => $query->get()->map(fn (StudyBlock $b) => $scheduler->formatBlock($b))->values(),
        ]);
    }

    public function storeBlock(Request $request, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        $userId = $request->user()->id;
        $subjectId = (int) $request->input('subject_id');

        $validated = $request->validate([
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where(fn ($q) => $q->where('user_id', $userId)->whereNull('archived_at'))],
            'task_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')->where(fn ($q) => $q->where('user_id', $userId)->where('subject_id', $subjectId))],
            'reviewer_id' => ['nullable', 'integer', Rule::exists('reviewers', 'id')->where(fn ($q) => $q->where('user_id', $userId)->where('subject_id', $subjectId))],
            'scheduled_start' => ['required', 'date'],
            'planned_minutes' => ['required', 'integer', 'min:10', 'max:240'],
            'reason' => ['nullable', 'string', 'max:500'],
            'is_locked' => ['nullable', 'boolean'],
        ]);

        $start = CarbonImmutable::parse($validated['scheduled_start']);
        $end = $start->addMinutes((int) $validated['planned_minutes']);

        if ($this->hasOverlap($userId, $start, $end)) {
            return response()->json([
                'message' => 'This time overlaps an existing scheduled study block.',
                'errors' => ['scheduled_start' => ['This time overlaps an existing scheduled study block.']],
            ], 422);
        }

        $block = $request->user()->studyBlocks()->create([
            'subject_id' => $subjectId,
            'task_id' => $validated['task_id'] ?? null,
            'reviewer_id' => $validated['reviewer_id'] ?? null,
            'scheduled_start' => $start,
            'scheduled_end' => $end,
            'planned_minutes' => (int) $validated['planned_minutes'],
            'block_type' => 'manual',
            'status' => 'scheduled',
            'is_locked' => (bool) ($validated['is_locked'] ?? true),
            'reason' => $validated['reason'] ?? 'Manually scheduled study block.',
        ]);
        $block->load(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic']);

        return response()->json([
            'message' => 'Study block added.',
            'data' => $scheduler->formatBlock($block),
        ], 201);
    }

    public function updateBlock(Request $request, StudyBlock $block, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        abort_if($block->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'scheduled_start' => ['sometimes', 'required', 'date'],
            'planned_minutes' => ['sometimes', 'required', 'integer', 'min:10', 'max:240'],
            'is_locked' => ['sometimes', 'boolean'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $start = isset($validated['scheduled_start']) ? CarbonImmutable::parse($validated['scheduled_start']) : CarbonImmutable::parse($block->scheduled_start);
        $mins = (int) ($validated['planned_minutes'] ?? $block->planned_minutes);
        $end = $start->addMinutes($mins);

        if ($block->status === 'scheduled' && $this->hasOverlap($request->user()->id, $start, $end, $block->id)) {
            return response()->json([
                'message' => 'Updated time overlaps another scheduled study block.',
                'errors' => ['scheduled_start' => ['Updated time overlaps another scheduled study block.']],
            ], 422);
        }

        $block->update([
            'scheduled_start' => $start,
            'scheduled_end' => $end,
            'planned_minutes' => $mins,
            'is_locked' => $validated['is_locked'] ?? $block->is_locked,
            'reason' => array_key_exists('reason', $validated) ? $validated['reason'] : $block->reason,
        ]);
        $block->load(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic']);

        return response()->json([
            'message' => 'Study block updated.',
            'data' => $scheduler->formatBlock($block),
        ]);
    }

    public function toggleLock(Request $request, StudyBlock $block, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        abort_if($block->user_id !== $request->user()->id, 404);
        $block->update(['is_locked' => ! $block->is_locked]);
        $block->load(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic']);

        return response()->json([
            'message' => $block->is_locked ? 'Block locked against automatic rescheduling.' : 'Block unlocked.',
            'data' => $scheduler->formatBlock($block),
        ]);
    }

    public function updateStatus(Request $request, StudyBlock $block, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        abort_if($block->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(StudyBlock::STATUSES)],
        ]);

        $newStatus = $validated['status'];
        // Prevent reverting completed blocks back to scheduled silently
        if ($block->status === 'completed' && $newStatus !== 'completed') {
            return response()->json([
                'message' => 'Completed blocks are preserved for study history and cannot be changed.',
            ], 422);
        }

        $block->update([
            'status' => $newStatus,
            'completed_at' => $newStatus === 'completed' ? ($block->completed_at ?? now()) : null,
        ]);
        $block->load(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic']);

        return response()->json([
            'message' => "Block marked as {$newStatus}.",
            'data' => $scheduler->formatBlock($block),
        ]);
    }

    public function destroyBlock(Request $request, StudyBlock $block): JsonResponse
    {
        abort_if($block->user_id !== $request->user()->id, 404);
        if ($block->status === 'completed') {
            return response()->json(['message' => 'Completed blocks are preserved as study history.'], 422);
        }
        $block->delete();

        return response()->json(['message' => 'Study block removed.']);
    }

    private function hasOverlap(int $userId, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreId = null): bool
    {
        return StudyBlock::where('user_id', $userId)
            ->where('status', 'scheduled')
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('scheduled_start', '<', $end)
            ->where('scheduled_end', '>', $start)
            ->exists();
    }
}
