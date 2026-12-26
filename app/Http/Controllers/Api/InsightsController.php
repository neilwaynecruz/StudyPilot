<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WeeklyReflection;
use App\Services\BehaviorAnalyticsService;
use App\Services\RecommendationService;
use App\Services\SyncVersionService;
use App\Services\WeeklyReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InsightsController extends Controller
{
    public function behavior(Request $request, BehaviorAnalyticsService $service): JsonResponse
    {
        $days = (int) $request->input('days', 30);

        return response()->json($service->buildForUser(
            $request->user(),
            $days,
            includeLearning: $request->boolean('include_learning', true),
        ));
    }

    public function weeklyReview(Request $request, WeeklyReviewService $service, SyncVersionService $syncVersions): JsonResponse
    {
        $validated = $request->validate([
            'week_start' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        $weekKey = $validated['week_start'] ?? 'current';
        $payload = $syncVersions->rememberForUser(
            $user,
            ['account', 'subjects', 'tasks', 'sessions', 'planner', 'learning', 'reflections'],
            "weekly:{$weekKey}",
            fn (): array => $service->buildForWeek($user, $validated['week_start'] ?? null),
            ttlSeconds: 120,
        );

        return response()->json($payload);
    }

    public function saveReflection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'week_start' => ['required', 'date'],
            'went_well' => ['nullable', 'string', 'max:2000'],
            'challenges' => ['nullable', 'string', 'max:2000'],
            'improvements' => ['nullable', 'string', 'max:2000'],
            'next_week_priorities' => ['nullable', 'string', 'max:2000'],
        ]);

        $weekStart = CarbonImmutable::parse($validated['week_start'])->startOfWeek()->toDateString();

        $reflection = WeeklyReflection::updateOrCreate(
            ['user_id' => $request->user()->id, 'week_start_date' => $weekStart],
            [
                'went_well' => $validated['went_well'] ?? null,
                'challenges' => $validated['challenges'] ?? null,
                'improvements' => $validated['improvements'] ?? null,
                'next_week_priorities' => $validated['next_week_priorities'] ?? null,
            ]
        );

        return response()->json([
            'message' => 'Weekly reflection saved.',
            'data' => [
                'week_start' => $weekStart,
                'went_well' => $reflection->went_well ?? '',
                'challenges' => $reflection->challenges ?? '',
                'improvements' => $reflection->improvements ?? '',
                'next_week_priorities' => $reflection->next_week_priorities ?? '',
                'updated_at' => $reflection->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function recommendations(Request $request, RecommendationService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->forUser($request->user()),
        ]);
    }
}
