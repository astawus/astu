<?php

namespace App\Services;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TwoFactorService
{
    public const PENDING_USER_SESSION_KEY = 'auth.two_factor.pending_user_id';

    public const PENDING_REMEMBER_SESSION_KEY = 'auth.two_factor.pending_remember';

    public const ENROLLMENT_REQUIRED_SESSION_KEY = 'auth.two_factor.enrollment_required';

    public const RECOVERY_CODE_COUNT = 8;

    public function prepare(User $user): string
    {
        $secret = Totp::generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestep' => null,
        ])->save();

        return $secret;
    }

    /**
     * Confirm a pending secret and return the one-time plaintext recovery codes.
     *
     * @return array<int, string>|null
     */
    public function confirm(User $user, string $code): ?array
    {
        $secret = $user->two_factor_secret;

        if (! is_string($secret) || $secret === '' || $user->hasTwoFactorEnabled()) {
            return null;
        }

        try {
            if (Totp::verify($secret, $code, 1) === null) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        $codes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_timestep' => null,
        ])->save();

        return $codes;
    }

    /**
     * Replace the account's recovery codes and invalidate every previous code.
     *
     * @return array<int, string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($codes),
        ])->save();

        return $codes;
    }

    public function enable(User $user, string $secret): void
    {
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_timestep' => null,
        ])->save();
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestep' => null,
        ])->save();
    }

    /**
     * Verify a TOTP or recovery code for an enabled account.
     *
     * @return array{valid: bool, method: string|null, remaining_recovery_codes: int}
     */
    public function verify(User $user, string $code): array
    {
        if (! $user->hasTwoFactorEnabled()) {
            return ['valid' => false, 'method' => null, 'remaining_recovery_codes' => 0];
        }

        $code = trim($code);
        $secret = $user->two_factor_secret;

        if (is_string($secret) && $secret !== '' && preg_match('/^\d{6}$/', $code) === 1) {
            try {
                $timestep = Totp::verify($secret, $code, 1);
            } catch (\Throwable) {
                $timestep = null;
            }

            if ($timestep === null || ($user->two_factor_last_timestep !== null && $timestep <= $user->two_factor_last_timestep)) {
                return [
                    'valid' => false,
                    'method' => null,
                    'remaining_recovery_codes' => count($user->two_factor_recovery_codes ?? []),
                ];
            }

            $user->forceFill(['two_factor_last_timestep' => $timestep])->save();

            return [
                'valid' => true,
                'method' => 'totp',
                'remaining_recovery_codes' => count($user->two_factor_recovery_codes ?? []),
            ];
        }

        return $this->consumeRecoveryCode($user, $code);
    }

    /**
     * @return array{valid: bool, method: string|null, remaining_recovery_codes: int}
     */
    private function consumeRecoveryCode(User $user, string $code): array
    {
        $normalized = $this->normalizeRecoveryCode($code);
        $codes = $user->two_factor_recovery_codes ?? [];

        if ($normalized === '' || ! is_array($codes)) {
            return ['valid' => false, 'method' => null, 'remaining_recovery_codes' => count($codes)];
        }

        foreach ($codes as $index => $hash) {
            if (is_string($hash) && Hash::check($normalized, $hash)) {
                unset($codes[$index]);
                $codes = array_values($codes);

                $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

                return [
                    'valid' => true,
                    'method' => 'recovery',
                    'remaining_recovery_codes' => count($codes),
                ];
            }
        }

        return ['valid' => false, 'method' => null, 'remaining_recovery_codes' => count($codes)];
    }

    public function normalizeRecoveryCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    private function hashRecoveryCodes(array $codes): array
    {
        return array_map(
            fn (string $recoveryCode): string => Hash::make($this->normalizeRecoveryCode($recoveryCode)),
            $codes,
        );
    }

    /**
     * @return array<int, string>
     */
    public function generateRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $codes[] = Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        }

        return $codes;
    }
}
