<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AvailabilityException;
use App\Models\StudyAvailability;
use App\Services\AvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AvailabilityController extends Controller
{
    public function index(Request $request, AvailabilityService $service): JsonResponse
    {
        $user = $request->user();
        $windows = $user->studyAvailabilities()
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get()
            ->map(fn (StudyAvailability $w) => [
                'id' => $w->id,
                'day_of_week' => $w->day_of_week,
                'day_name' => StudyAvailability::DAY_NAMES[$w->day_of_week] ?? '',
                'start_time' => substr((string) $w->start_time, 0, 5),
                'end_time' => substr((string) $w->end_time, 0, 5),
            ])
            ->values();

        $exceptions = $user->availabilityExceptions()
            ->orderBy('exception_date')
            ->orderBy('start_time')
            ->get()
            ->map(fn (AvailabilityException $e) => [
                'id' => $e->id,
                'exception_date' => $e->exception_date?->toDateString(),
                'start_time' => substr((string) $e->start_time, 0, 5),
                'end_time' => substr((string) $e->end_time, 0, 5),
                'exception_type' => $e->exception_type,
                'description' => $e->description,
            ])
            ->values();

        $prefs = $service->preferencesFor($user);

        return response()->json([
            'windows' => $windows,
            'exceptions' => $exceptions,
            'weekly_gross_minutes' => $service->weeklyGrossMinutes($user),
            'preferences' => [
                'preferred_block_minutes' => $prefs->preferred_block_minutes,
                'min_block_minutes' => $prefs->min_block_minutes,
                'max_block_minutes' => $prefs->max_block_minutes,
                'break_minutes' => $prefs->break_minutes,
                'max_daily_study_minutes' => $prefs->max_daily_study_minutes,
                'flexibility_reserve_percent' => $prefs->flexibility_reserve_percent,
                'daily_new_cards_limit' => $prefs->daily_new_cards_limit,
                'daily_review_limit' => $prefs->daily_review_limit,
                'estimated_minutes_per_card' => $prefs->estimated_minutes_per_card,
            ],
        ]);
    }

    public function store(Request $request, AvailabilityService $service): JsonResponse
    {
        $validated = $request->validate([
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ]);

        $newStart = $service->toMinutes($validated['start_time']);
        $newEnd = $service->toMinutes($validated['end_time']);

        // Reject overlapping recurring window on the same day so capacity stays unambiguous
        $overlaps = $request->user()->studyAvailabilities()
            ->where('day_of_week', $validated['day_of_week'])
            ->get()
            ->contains(function (StudyAvailability $w) use ($service, $newStart, $newEnd): bool {
                $s = $service->toMinutes((string) $w->start_time);
                $e = $service->toMinutes((string) $w->end_time);

                return $newStart < $e && $newEnd > $s;
            });

        if ($overlaps) {
            return response()->json([
                'message' => 'This time window overlaps an existing window on the same day.',
                'errors' => ['start_time' => ['This time window overlaps an existing window on the same day.']],
            ], 422);
        }

        $row = $request->user()->studyAvailabilities()->create([
            'day_of_week' => $validated['day_of_week'],
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
        ]);

        return response()->json([
            'message' => 'Availability window added.',
            'data' => [
                'id' => $row->id,
                'day_of_week' => $row->day_of_week,
                'day_name' => StudyAvailability::DAY_NAMES[$row->day_of_week] ?? '',
                'start_time' => substr((string) $row->start_time, 0, 5),
                'end_time' => substr((string) $row->end_time, 0, 5),
            ],
        ], 201);
    }

    public function destroy(Request $request, StudyAvailability $availability): JsonResponse
    {
        abort_if($availability->user_id !== $request->user()->id, 404);
        $availability->delete();

        return response()->json(['message' => 'Availability window removed.']);
    }

    public function storeException(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'exception_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'exception_type' => ['required', Rule::in(['available', 'unavailable'])],
            'description' => ['nullable', 'string', 'max:200'],
        ]);

        $row = $request->user()->availabilityExceptions()->create([
            ...$validated,
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
        ]);

        return response()->json([
            'message' => 'Availability exception saved.',
            'data' => [
                'id' => $row->id,
                'exception_date' => $row->exception_date?->toDateString(),
                'start_time' => substr((string) $row->start_time, 0, 5),
                'end_time' => substr((string) $row->end_time, 0, 5),
                'exception_type' => $row->exception_type,
                'description' => $row->description,
            ],
        ], 201);
    }

    public function destroyException(Request $request, AvailabilityException $exception): JsonResponse
    {
        abort_if($exception->user_id !== $request->user()->id, 404);
        $exception->delete();

        return response()->json(['message' => 'Exception removed.']);
    }

    public function updatePreferences(Request $request, AvailabilityService $service): JsonResponse
    {
        $validated = $request->validate([
            'min_block_minutes' => ['required', 'integer', 'min:10', 'max:120'],
            'preferred_block_minutes' => ['required', 'integer', 'min:15', 'max:180', 'gte:min_block_minutes'],
            'max_block_minutes' => ['required', 'integer', 'min:20', 'max:240', 'gte:preferred_block_minutes'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:60'],
            'max_daily_study_minutes' => ['required', 'integer', 'min:30', 'max:720'],
            'flexibility_reserve_percent' => ['required', 'integer', 'min:0', 'max:50'],
            'daily_new_cards_limit' => ['sometimes', 'integer', 'min:0', 'max:200'],
            'daily_review_limit' => ['sometimes', 'integer', 'min:5', 'max:500'],
            'estimated_minutes_per_card' => ['sometimes', 'integer', 'min:1', 'max:15'],
        ]);

        $prefs = $service->preferencesFor($request->user());
        $prefs->update($validated);

        return response()->json([
            'message' => 'Study preferences saved.',
            'preferences' => $validated,
        ]);
    }
}
