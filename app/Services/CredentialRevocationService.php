<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CredentialRevocationService
{
    /**
     * Revoke the user's stored database sessions (optionally keeping the current
     * session), remember-me cookies and Sanctum API tokens.
     *
     * @return array{sessions: int, tokens: int}
     */
    public function revokeAll(User $user, ?string $exceptSessionId = null): array
    {
        return DB::transaction(function () use ($user, $exceptSessionId): array {
            $sessions = DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when(
                    $exceptSessionId !== null && $exceptSessionId !== '',
                    fn ($query) => $query->where('id', '!=', $exceptSessionId),
                )
                ->delete();

            $tokens = $this->revokeTokens($user);

            $user->forceFill(['remember_token' => Str::random(60)])->save();

            return ['sessions' => $sessions, 'tokens' => $tokens];
        });
    }

    public function revokeTokens(User $user): int
    {
        return $user->tokens()->delete();
    }
}
