<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorAuthService $twoFactor) {}

    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isEphemeralDemo()) {
            return response()->json([
                'message' => 'Two-factor authentication is only available for personal accounts.',
            ], 422);
        }

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication is already enabled. Turn it off before setting up a new authenticator.',
            ], 422);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Your current password is incorrect.'],
            ]);
        }

        $secret = $this->twoFactor->generateSecret();

        // Keep two_factor_confirmed_at null until the user verifies a live 6-digit code
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        return response()->json([
            'secret' => $secret,
            'otpauth_url' => $this->twoFactor->makeOtpAuthUrl($user, $secret),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication is already active.',
            ], 422);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $secret = $user->two_factor_secret;
        if (! is_string($secret) || $secret === '') {
            throw ValidationException::withMessages([
                'code' => ['Start two-factor setup first to generate a QR code.'],
            ]);
        }

        if (! $this->twoFactor->verifyCode($user, $secret, $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => ['That 6-digit code did not match. Check your authenticator app and try again.'],
            ]);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();

        $user->saveSecurityChanges([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $codes['hashed'],
        ]);

        return response()->json([
            'message' => 'Two-factor authentication is now enabled.',
            'recovery_codes' => $codes['plain'],
            'user' => AuthController::formatUserPayload($user->fresh()),
        ]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Enable two-factor authentication before generating recovery codes.',
            ], 422);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Your current password is incorrect.'],
            ]);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();

        $user->saveSecurityChanges([
            'two_factor_recovery_codes' => $codes['hashed'],
        ]);

        return response()->json([
            'message' => 'New recovery codes generated. Previous codes no longer work.',
            'recovery_codes' => $codes['plain'],
            'user' => AuthController::formatUserPayload($user->fresh()),
        ]);
    }

    public function disable(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Your current password is incorrect.'],
            ]);
        }

        $user->saveSecurityChanges([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);

        return response()->json([
            'message' => 'Two-factor authentication has been turned off.',
            'user' => AuthController::formatUserPayload($user->fresh()),
        ]);
    }

    public function challenge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_token' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:16'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $parsed = $this->twoFactor->parseChallengeToken($validated['challenge_token']);
        if (! $parsed) {
            throw ValidationException::withMessages([
                'code' => ['This verification step expired. Sign in again with your email and password.'],
            ]);
        }

        /** @var User $user */
        $user = $parsed['user'];
        $verified = false;
        $usedRecovery = false;

        if (! empty($validated['recovery_code'])) {
            $verified = $this->twoFactor->consumeRecoveryCode($user, (string) $validated['recovery_code']);
            $usedRecovery = $verified;
        } elseif (! empty($validated['code']) && is_string($user->two_factor_secret)) {
            $verified = $this->twoFactor->verifyCode($user, $user->two_factor_secret, (string) $validated['code']);
        }

        if (! $verified) {
            $field = ! empty($validated['recovery_code']) ? 'recovery_code' : 'code';
            $msg = $field === 'recovery_code'
                ? 'That recovery code is invalid or was already used.'
                : 'That 6-digit code did not match. Try again with the latest code from your authenticator app.';

            throw ValidationException::withMessages([$field => [$msg]]);
        }

        if (! $this->twoFactor->markChallengeConsumed($parsed['nonce'])) {
            throw ValidationException::withMessages([
                'code' => ['This verification step was already completed. Sign in again.'],
            ]);
        }

        $token = $user->createToken('studypilot-web')->plainTextToken;

        return response()->json([
            'user' => AuthController::formatUserPayload($user->fresh()),
            'token' => $token,
            'used_recovery_code' => $usedRecovery,
        ]);
    }
}
