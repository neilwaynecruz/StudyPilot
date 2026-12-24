<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LearningRecommendationState;
use App\Services\KnowledgeGapService;
use App\Services\LearningIntelligenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LearningIntelligenceController extends Controller
{
    public function index(Request $request, LearningIntelligenceService $service): JsonResponse
    {
        $subjectId = $request->filled('subject_id') ? (int) $request->query('subject_id') : null;

        return response()->json([
            'data' => $service->buildForUser($request->user(), $subjectId),
        ]);
    }

    public function gaps(Request $request, KnowledgeGapService $service): JsonResponse
    {
        $subjectId = $request->filled('subject_id') ? (int) $request->query('subject_id') : null;

        return response()->json([
            'data' => $service->analyzeForUser($request->user(), $subjectId),
        ]);
    }

    public function recordRecommendationState(Request $request, KnowledgeGapService $service): JsonResponse
    {
        $validated = $request->validate([
            'recommendation_key' => ['required', 'string', 'max:80'],
            'status' => ['required', Rule::in(LearningRecommendationState::STATUSES)],
        ]);

        $state = $service->recordState(
            $request->user(),
            $validated['recommendation_key'],
            $validated['status']
        );

        return response()->json([
            'message' => match ($state->status) {
                'dismissed' => 'Suggestion hidden for now.',
                'completed' => 'Marked as done.',
                'accepted' => 'Recommendation opened.',
                default => 'Recommendation updated.',
            },
            'data' => [
                'recommendation_key' => $state->recommendation_key,
                'status' => $state->status,
                'acted_at' => $state->acted_at?->toIso8601String(),
                'cooldown_until' => $state->cooldown_until?->toIso8601String(),
            ],
        ]);
    }
}
