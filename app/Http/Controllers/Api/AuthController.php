<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DemoWorkspaceService;
use App\Services\TwoFactorAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', 'not_regex:/@studypilot\.local$/i', 'unique:users,email'],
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

        // Soft verification: never block registration if mail transport is unavailable
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'user' => $this->formatUser($user),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request, TwoFactorAuthService $twoFactor): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($validated['email']))->first();

        // Do comparable password work for unknown accounts as well.
        if (! $user) {
            Hash::make($validated['password']);
        }
        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid email or password. Please check your credentials and try again.'],
            ]);
        }

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'requires_two_factor' => true,
                'challenge_token' => $twoFactor->createChallengeToken($user),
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

    public function sessions(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken()?->id;
        $lifetime = config('sanctum.expiration');
        $now = now();
        $sessions = $request->user()->tokens()
            ->where('created_at', '>', $now->copy()->subMinutes($lifetime))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->latest('id')->get(['id', 'created_at', 'last_used_at', 'expires_at'])
            ->map(function (PersonalAccessToken $token) use ($current, $lifetime): array {
                $expires = $token->created_at->copy()->addMinutes($lifetime);

                return [
                    'id' => $token->id,
                    'current' => $token->id === $current,
                    'created_at' => $token->created_at,
                    'last_used_at' => $token->last_used_at,
                    'expires_at' => $token->expires_at ? $expires->min($token->expires_at) : $expires,
                ];
            });

        return response()->json(['sessions' => $sessions]);
    }

    public function revokeSession(Request $request, string $session): JsonResponse
    {
        $user = $request->user();
        $token = $user->tokens()->findOrFail($session);
        abort_if($token->id === $user->currentAccessToken()?->id, 422, 'Use Sign out to end this session.');
        $token->delete();

        return response()->json(['message' => 'Session signed out.']);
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

        $newEmail = strtolower($validated['email']);
        $emailChanged = $newEmail !== strtolower((string) $user->email);

        $updateData = [
            'name' => $validated['name'],
            'email' => $newEmail,
            'program' => $validated['program'] ?? null,
            'semester' => $validated['semester'],
            'weekly_study_goal_hours' => $validated['weekly_study_goal_hours'],
        ];

        if ($emailChanged) {
            if ($user->isEphemeralDemo() || str_ends_with($newEmail, '@studypilot.local')) {
                throw ValidationException::withMessages(['email' => ['Demo email addresses cannot be changed or used for personal accounts.']]);
            }
            $request->validate(['current_password' => ['required', 'string', 'current_password:sanctum']]);
            $updateData['email_verified_at'] = null;
            $user->saveSecurityChanges($updateData);
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                report($e);
            }
        } else {
            $user->update($updateData);
        }

        return response()->json([
            'message' => $emailChanged
                ? 'Profile updated. Please check your new email to verify it.'
                : 'Profile updated successfully.',
            'user' => $this->formatUser($user->fresh()),
        ]);
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        $rawBytes = null;

        if ($request->hasFile('avatar')) {
            $request->validate([
                'avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:215'],
            ]);
            $rawBytes = file_get_contents($request->file('avatar')->getRealPath());
        } else {
            $validated = $request->validate([
                'avatar_data' => ['required', 'string', 'max:310000'],
            ]);

            if (! preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $validated['avatar_data'], $matches)) {
                throw ValidationException::withMessages([
                    'avatar_data' => ['Upload a valid JPG, PNG, or WebP profile image.'],
                ]);
            }

            $rawBytes = base64_decode($matches[2], true);
        }

        if (! is_string($rawBytes) || $rawBytes === '' || strlen($rawBytes) > 220_000) {
            throw ValidationException::withMessages([
                'avatar_data' => ['Profile image must be 215 KB or smaller after cropping.'],
            ]);
        }

        $info = @getimagesizefromstring($rawBytes);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

        if (
            ! is_array($info)
            || ! in_array($info['mime'] ?? '', $allowedMimes, true)
            || (isset($matches[1]) && 'image/'.$matches[1] !== $info['mime'])
            || ($info[0] ?? 0) < 32
            || ($info[1] ?? 0) < 32
            || ($info[0] ?? 0) > 512
            || ($info[1] ?? 0) > 512
        ) {
            throw ValidationException::withMessages([
                'avatar_data' => ['Image must be a valid JPG, PNG, or WebP between 32x32 and 512x512 pixels.'],
            ]);
        }

        $image = @imagecreatefromstring($rawBytes);
        if (! $image) {
            throw ValidationException::withMessages(['avatar_data' => ['Choose a readable image file.']]);
        }

        imagesavealpha($image, true);
        ob_start();
        try {
            $encoded = match ($info['mime']) {
                'image/jpeg' => imagejpeg($image, null, 88),
                'image/webp' => imagewebp($image, null, 85),
                'image/png' => imagepng($image),
            };
        } finally {
            $rawBytes = ob_get_clean();
        }
        if (! $encoded || ! $rawBytes || strlen($rawBytes) > 220000) {
            throw ValidationException::withMessages(['avatar_data' => ['Choose a smaller photo or crop it again.']]);
        }

        $user->forceFill([
            'avatar_data' => sprintf('data:%s;base64,%s', $info['mime'], base64_encode($rawBytes)),
        ])->save();

        return response()->json([
            'message' => 'Profile photo updated.',
            'user' => $this->formatUser($user->fresh()),
        ]);
    }

    public function removeAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->forceFill(['avatar_data' => null])->save();

        return response()->json([
            'message' => 'Profile photo removed.',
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

        $user->saveSecurityChanges([
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
        ]);

        $email = strtolower(trim($validated['email']));
        $neutralMessage = 'If an account matches that email, we sent a password reset link.';

        if (str_ends_with($email, '@studypilot.local')) {
            return response()->json(['message' => $neutralMessage]);
        }

        try {
            PasswordBroker::sendResetLink(['email' => $email]);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['message' => $neutralMessage]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $status = PasswordBroker::reset(
            [
                'token' => $validated['token'],
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $user, string $password): void {
                $user->saveSecurityChanges([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ], keepCurrent: false);
            }
        );

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => ['This reset link is invalid or has expired. Please request a new one.'],
            ]);
        }

        return response()->json([
            'message' => 'Your password has been reset. You can sign in now.',
        ]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail() || $user->isEphemeralDemo()) {
            return response()->json(['message' => 'Your email is already verified.']);
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'We could not send the email right now. Please try again in a moment.',
            ], 503);
        }

        return response()->json([
            'message' => 'Verification link sent. Check your inbox.',
        ]);
    }

    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        // Support relative signatures (proxy/HTTPS-safe) as well as previously issued absolute signatures
        if (! $request->hasValidSignature(false) && ! $request->hasValidSignature(true)) {
            return response()->json([
                'message' => 'This verification link is invalid or has expired. Request a new one from Settings.',
            ], 403);
        }

        $user = User::find($id);
        if (! $user) {
            return response()->json([
                'message' => 'This verification link is no longer valid because the account could not be found.',
            ], 404);
        }

        if (! hash_equals(sha1((string) $user->getEmailForVerification()), $hash)) {
            return response()->json([
                'message' => 'This verification link does not match your email address.',
            ], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return response()->json([
            'message' => 'Email verified.',
            'user' => [
                'id' => $user->id,
                'email_verified_at' => $user->fresh()->email_verified_at?->toIso8601String(),
                'is_email_verified' => true,
            ],
        ]);
    }

    public function startDemo(DemoWorkspaceService $demoService): JsonResponse
    {
        $user = $demoService->createEphemeralDemoUser();
        $token = $user->createToken('studypilot-demo', ['*'], now()->addDay())->plainTextToken;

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
            'recovery_plans' => $user->recoveryPlans()->get()->toArray(),
            'subject_topics' => $user->subjectTopics()->get()->toArray(),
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
        $isDemo = $user->isEphemeralDemo();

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
    public static function formatUserPayload(User $user): array
    {
        $hasTwoFactor = $user->hasTwoFactorEnabled();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'is_email_verified' => $user->email_verified_at !== null || $user->isEphemeralDemo(),
            'avatar_url' => $user->avatar_data,
            'two_factor_enabled' => $hasTwoFactor,
            'two_factor_recovery_codes_remaining' => $hasTwoFactor && is_array($user->two_factor_recovery_codes)
                ? count($user->two_factor_recovery_codes)
                : 0,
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

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return self::formatUserPayload($user);
    }
}
