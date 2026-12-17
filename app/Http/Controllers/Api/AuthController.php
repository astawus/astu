<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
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

        $deviceName = trim((string) ($data['device_name'] ?? '')) ?: 'api-client';
        $token = $user->createToken($deviceName, ['api']);

        $user->forceFill(['last_login_at' => now()])->save();

        $this->audit('auth.api_login', $user, "API token issued for {$deviceName}");

        return response()->json([
            'token_type' => 'Bearer',
            'token' => $token->plainTextToken,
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
