<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TwoFactorAuthService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const PERIOD = 30;

    private const DIGITS = 6;

    public function generateSecret(int $length = 32): string
    {
        $bytes = random_bytes($length);
        $secret = '';

        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[ord($bytes[$i]) & 31];
        }

        return $secret;
    }

    public function makeOtpAuthUrl(User $user, string $secret): string
    {
        $issuer = config('app.name', 'StudyPilot');
        $label = rawurlencode($issuer.':'.$user->email);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $label,
            rawurlencode($secret),
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD,
        );
    }

    public function generateCode(string $secret, ?int $timestamp = null): string
    {
        $timeSlice = (int) floor(($timestamp ?? time()) / self::PERIOD);

        return $this->codeForSlice($secret, $timeSlice);
    }

    public function verifyCode(User $user, string $secret, string $code, int $window = 1, bool $preventReplay = true): bool
    {
        $normalized = preg_replace('/\D+/', '', $code) ?? '';
        if (strlen($normalized) !== self::DIGITS) {
            return false;
        }

        $currentSlice = (int) floor(time() / self::PERIOD);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $slice = $currentSlice + $offset;
            if (! hash_equals($this->codeForSlice($secret, $slice), $normalized)) {
                continue;
            }

            if ($preventReplay) {
                $replayKey = "2fa_used:{$user->id}:{$slice}";
                if (! Cache::store(config('cache.limiter'))->add($replayKey, 1, self::PERIOD * 3)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * @return array{plain: array<int, string>, hashed: array<int, string>}
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $plain = [];
        $hashed = [];
        $alphabetLen = strlen(self::RECOVERY_ALPHABET);

        for ($i = 0; $i < $count; $i++) {
            $raw = '';
            for ($j = 0; $j < 8; $j++) {
                $raw .= self::RECOVERY_ALPHABET[random_int(0, $alphabetLen - 1)];
            }
            $formatted = substr($raw, 0, 4).'-'.substr($raw, 4, 4);
            $plain[] = $formatted;
            $hashed[] = Hash::make($this->normalizeRecoveryCode($formatted));
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    public function consumeRecoveryCode(User $user, string $input): bool
    {
        $normalized = $this->normalizeRecoveryCode($input);
        if (strlen($normalized) !== 8) {
            return false;
        }

        return DB::transaction(function () use ($user, $normalized): bool {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
            $hashes = $lockedUser?->two_factor_recovery_codes;

            if (! $lockedUser || ! is_array($hashes) || $hashes === []) {
                return false;
            }

            foreach ($hashes as $index => $hash) {
                if (is_string($hash) && Hash::check($normalized, $hash)) {
                    unset($hashes[$index]);
                    $lockedUser->forceFill([
                        'two_factor_recovery_codes' => array_values($hashes),
                    ])->save();

                    return true;
                }
            }

            return false;
        });
    }

    public function createChallengeToken(User $user): string
    {
        return Crypt::encryptString(json_encode([
            'uid' => $user->id,
            'nonce' => Str::random(24),
            'credentials' => $this->credentialVersion($user),
            'exp' => now()->addMinutes(5)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{user: User, nonce: string}|null
     */
    public function parseChallengeToken(string $token): ?array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (
            ! is_array($payload)
            || ! isset($payload['uid'], $payload['nonce'], $payload['exp'])
            || (int) $payload['exp'] < time()
        ) {
            return null;
        }

        $nonce = (string) $payload['nonce'];
        if (Cache::store(config('cache.limiter'))->has("2fa_challenge_used:{$nonce}")) {
            return null;
        }

        $user = User::find((int) $payload['uid']);
        if (! $user || ! $user->hasTwoFactorEnabled() || ($payload['credentials'] ?? null) !== $this->credentialVersion($user)) {
            return null;
        }

        return ['user' => $user, 'nonce' => $nonce];
    }

    public function markChallengeConsumed(string $nonce): bool
    {
        return Cache::store(config('cache.limiter'))->add("2fa_challenge_used:{$nonce}", 1, 360);
    }

    private function credentialVersion(User $user): string
    {
        return hash('sha256', implode('|', [
            $user->email, $user->getAuthPassword(),
            $user->getRawOriginal('two_factor_secret'),
            $user->getRawOriginal('two_factor_recovery_codes'),
        ]));
    }

    private function normalizeRecoveryCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    private function codeForSlice(string $secret, int $slice): string
    {
        $binaryKey = $this->base32Decode($secret);
        $timeBytes = pack('N*', 0, $slice);
        $hash = hash_hmac('sha1', $timeBytes, $binaryKey, true);
        $offset = ord($hash[19]) & 0x0F;

        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF)
        );

        return str_pad((string) ($truncated % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        for ($i = 0, $len = strlen($clean); $i < $len; $i++) {
            $val = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($val === false) {
                continue;
            }

            $buffer = ($buffer << 5) | $val;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
