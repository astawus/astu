<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'two_factor_code' => ['nullable', 'string', 'max:30'],
        ]);

        $login = trim($data['login']);
        $column = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        /** @var User|null $user */
        $user = User::query()->where($column, $login)->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'login' => 'These credentials do not match our records.',
            ]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'login' => 'Your account has been suspended. Contact your school administrator.',
            ]);
        }

        $user->loadMissing('school');

        if ($user->school && $user->school->status !== 'active' && ! $user->isPlatformAdmin()) {
            throw ValidationException::withMessages([
                'login' => "Your school is currently {$user->school->status}. Contact the platform administrator.",
            ]);
        }

        if ($user->must_change_password) {
            return response()->json([
                'message' => 'Your password must be changed before using the API. Sign in through the web interface to change it.',
            ], 403);
        }

        if ($user->isPrivileged() && ! $user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication must be enabled before using the API. Sign in through the web interface to set it up.',
            ], 403);
        }

        $twoFactorMethod = null;

        if ($user->hasTwoFactorEnabled()) {
            $throttleKey = 'api-two-factor:'.$user->id.'|'.$request->ip();

            if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
                $seconds = RateLimiter::availableIn($throttleKey);

                throw ValidationException::withMessages([
                    'two_factor_code' => "Too many authentication attempts. Please try again in {$seconds} seconds.",
                ]);
            }

            $code = trim((string) ($data['two_factor_code'] ?? ''));

            if ($code === '') {
                throw ValidationException::withMessages([
                    'two_factor_code' => 'A two-factor authentication code is required for this account.',
                ]);
            }

            $result = $twoFactor->verify($user, $code);

            if (! $result['valid']) {
                RateLimiter::hit($throttleKey, 60);
                $this->audit('auth.api_two_factor_failed', $user, 'API two-factor authentication failed');

                throw ValidationException::withMessages([
                    'two_factor_code' => 'The authentication code is invalid.',
                ]);
            }

            RateLimiter::clear($throttleKey);
            $twoFactorMethod = $result['method'];

            $this->audit(
                'auth.two_factor_passed',
                $user,
                'API two-factor authentication passed via '.$twoFactorMethod,
            );
        }

        $deviceName = trim((string) ($data['device_name'] ?? '')) ?: 'api-client';
        $expirationMinutes = (int) config('sanctum.expiration');
        $expiresAt = $expirationMinutes > 0 ? now()->addMinutes($expirationMinutes) : null;
        $token = $user->createToken($deviceName, ['api'], $expiresAt);

        $user->forceFill(['last_login_at' => now()])->save();

        $description = "API token issued for {$deviceName}"
            .($twoFactorMethod ? " after {$twoFactorMethod} two-factor verification" : '');

        $this->audit('auth.api_login', $user, $description);

        return response()->json([
            'token_type' => 'Bearer',
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt?->toIso8601String(),
            'user' => new UserResource($user->fresh()->load(['roles.permissions', 'school'])),
        ], 201);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource(
            $request->user()->load(['roles.permissions', 'school'])
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        $this->audit('auth.api_logout', $user, 'Current API token revoked');

        return response()->json(['message' => 'Token revoked.']);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();
        $count = $user->tokens()->delete();

        $this->audit('auth.api_logout_all', $user, "All API tokens revoked ({$count})");

        return response()->json([
            'message' => 'All API tokens revoked.',
            'revoked' => $count,
        ]);
    }

    public function tokens(Request $request): JsonResponse
    {
        $currentId = $request->user()->currentAccessToken()?->getKey();

        $tokens = $request->user()->tokens()->latest()->get()->map(fn (PersonalAccessToken $token) => [
            'id' => $token->id,
            'name' => $token->name,
            'abilities' => $token->abilities,
            'current' => $token->id === $currentId,
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'created_at' => $token->created_at?->toIso8601String(),
        ])->values();

        return response()->json(['data' => $tokens]);
    }

    public function revokeToken(Request $request, int $token): JsonResponse
    {
        $record = $request->user()->tokens()->whereKey($token)->firstOrFail();

        $record->delete();

        $this->audit('auth.api_token_revoked', $request->user(), "API token #{$token} revoked");

        return response()->json(['message' => 'Token revoked.']);
    }
}
