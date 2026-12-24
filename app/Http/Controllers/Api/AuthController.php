<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DemoWorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'program' => ['nullable', 'string', 'max:120'],
            'semester' => ['nullable', 'string', 'max:64'],
            'weekly_study_goal_hours' => ['nullable', 'integer', 'min:1', 'max:80'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'password' => Hash::make($validated['password']),
            'program' => $validated['program'] ?? null,
            'semester' => $validated['semester'] ?? '1st Semester 2026-2027',
            'weekly_study_goal_hours' => $validated['weekly_study_goal_hours'] ?? 15,
        ]);

        $token = $user->createToken('studypilot-web')->plainTextToken;

        return response()->json([
            'user' => $this->formatUser($user),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($validated['email']))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid email or password. Please check your credentials and try again.'],
            ]);
        }

        $token = $user->createToken('studypilot-web')->plainTextToken;

        return response()->json([
            'user' => $this->formatUser($user),
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->formatUser($request->user()),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email,'.$user->id],
            'program' => ['nullable', 'string', 'max:120'],
            'semester' => ['required', 'string', 'max:64'],
            'weekly_study_goal_hours' => ['required', 'integer', 'min:1', 'max:80'],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'program' => $validated['program'] ?? null,
            'semester' => $validated['semester'],
            'weekly_study_goal_hours' => $validated['weekly_study_goal_hours'],
        ]);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user' => $this->formatUser($user->fresh()),
        ]);
    }

    public function updateEngagement(Request $request): JsonResponse
    {
        $request->user()->update($request->validate([
            'milestone_celebrations' => ['sometimes', 'boolean'],
            'onboarding_dismissed' => ['sometimes', 'boolean'],
            'study_reminders' => ['sometimes', 'boolean'],
            'weekly_progress_summaries' => ['sometimes', 'boolean'],
        ]));

        return response()->json(['user' => $this->formatUser($request->user()->fresh())]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Your current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Revoke other active tokens after password change while keeping the current session alive
        $currentTokenId = $request->user()->currentAccessToken()?->id;
        $user->tokens()
            ->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))
            ->delete();

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function startDemo(DemoWorkspaceService $demoService): JsonResponse
    {
        $user = $demoService->createEphemeralDemoUser();
        $token = $user->createToken('studypilot-demo')->plainTextToken;

        return response()->json([
            'user' => $this->formatUser($user),
            'token' => $token,
            'is_demo' => true,
            'expires_hours' => 24,
        ], 201);
    }

    public function exportData(Request $request): JsonResponse
    {
        $user = $request->user();

        // Excludes password hash, remember_token, and Sanctum access tokens
        $payload = [
            'exported_at' => now()->toIso8601String(),
            'account' => $this->formatUser($user),
            'subjects' => $user->subjects()->get()->toArray(),
            'tasks' => $user->tasks()->with('subtasks')->get()->toArray(),
            'reviewers' => $user->reviewers()->get()->makeHidden(['attachment_path'])->toArray(),
            'study_sessions' => $user->studySessions()->get()->toArray(),
            'availability_windows' => $user->studyAvailabilities()->get()->toArray(),
            'availability_exceptions' => $user->availabilityExceptions()->get()->toArray(),
            'study_preferences' => $user->studyPreference()->first()?->toArray(),
            'study_plans' => $user->studyPlans()->get()->toArray(),
            'study_blocks' => $user->studyBlocks()->get()->toArray(),
            'flashcard_decks' => $user->flashcardDecks()->get()->toArray(),
            'flashcards' => $user->flashcards()->get()->toArray(),
            'flashcard_reviews' => $user->flashcardReviews()->get()->toArray(),
            'exam_preparations' => $user->examPreparations()->with('topics')->get()->toArray(),
            'weekly_reflections' => $user->weeklyReflections()->get()->toArray(),
            'weekly_study_goals' => DB::table('weekly_study_goals')->where('user_id', $user->id)->get(),
            'achievements' => $user->achievements()->get()->toArray(),
        ];

        return response()
            ->json($payload)
            ->header('Content-Disposition', 'attachment; filename="studypilot-export.json"');
    }

    public function destroyAccount(Request $request): JsonResponse
    {
        $user = $request->user();
        $isDemo = str_starts_with($user->email, 'demo-') && str_ends_with($user->email, '@studypilot.local');

        if (! $isDemo) {
            $validated = $request->validate([
                'current_password' => ['required', 'string'],
            ]);

            if (! Hash::check($validated['current_password'], $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['Your current password is incorrect.'],
                ]);
            }
        }

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });

        return response()->json(['message' => 'Your account and associated academic data have been permanently deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'program' => $user->program,
            'semester' => $user->semester,
            'weekly_study_goal_hours' => (int) $user->weekly_study_goal_hours,
            'milestone_celebrations' => $user->milestone_celebrations ?? true,
            'onboarding_dismissed' => $user->onboarding_dismissed ?? false,
            'study_reminders' => $user->study_reminders ?? true,
            'weekly_progress_summaries' => $user->weekly_progress_summaries ?? true,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
