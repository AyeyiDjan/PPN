<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Http\Requests\Api\V1\Auth\UpdatePasswordRequest;
use App\Http\Requests\Api\V1\Auth\UpdateProfileRequest;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $email = mb_strtolower(trim($request->validated('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($request->validated('password'), $user->password)) {
            return ApiResponse::error('Invalid email or password.', 401, 'INVALID_CREDENTIALS');
        }

        $deviceName = trim((string) ($request->validated('device_name') ?: $this->resolveDeviceName($request)));
        $remember = $request->boolean('remember');

        $payload = ApiToken::issueAccessSession($user, $deviceName, $remember, $request);

        return ApiResponse::success($payload, 'Authenticated successfully.')
            ->withCookie(ApiToken::makeAuthCookie($payload['token'], $remember))
            ->withCookie(ApiToken::makeCsrfCookie($payload['token'], $remember));
    }

    public function me(Request $request): JsonResponse
    {
        /** @var ApiToken $token */
        $token = $request->attributes->get('api_token');

        return ApiResponse::success([
            'user' => $request->user()->toApiArray(),
            'session' => $token->toSessionArray($token->id),
        ], 'Authenticated user profile.');
    }

    public function lock(Request $request): JsonResponse
    {
        /** @var ApiToken $token */
        $token = $request->attributes->get('api_token');
        $token->forceFill([
            'is_locked' => true,
            'locked_at' => now(),
        ])->save();

        return ApiResponse::success([
            'session' => $token->toSessionArray($token->id),
        ], 'Session locked.');
    }

    public function unlock(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['password'], $user->password)) {
            return ApiResponse::error('The provided password is incorrect.', 401, 'INVALID_CREDENTIALS');
        }

        /** @var ApiToken $token */
        $token = $request->attributes->get('api_token');
        $token->forceFill([
            'is_locked' => false,
            'locked_at' => null,
            'last_used_at' => now(),
        ])->save();

        return ApiResponse::success([
            'session' => $token->toSessionArray($token->id),
            'user' => $user->toApiArray(),
        ], 'Session unlocked.');
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var ApiToken $token */
        $token = $request->attributes->get('api_token');
        $token->delete();

        return ApiResponse::success(null, 'Logged out successfully.')
            ->withCookie(ApiToken::forgetAuthCookie())
            ->withCookie(ApiToken::forgetCsrfCookie());
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $keepCurrent = $request->boolean('keep_current');
        /** @var ApiToken $currentToken */
        $currentToken = $request->attributes->get('api_token');

        $query = $request->user()->apiTokens();

        if ($keepCurrent) {
            $query->where('id', '!=', $currentToken->id);
        }

        $revokedCount = $query->delete();

        $response = ApiResponse::success([
            'revoked_count' => $revokedCount,
        ], 'Sessions revoked successfully.');

        return $keepCurrent
            ? $response
            : $response
                ->withCookie(ApiToken::forgetAuthCookie())
                ->withCookie(ApiToken::forgetCsrfCookie());
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $newEmail = mb_strtolower(trim($request->validated('email')));
        $emailChanged = $newEmail !== mb_strtolower($user->email);

        if ($emailChanged && ! Hash::check((string) $request->validated('current_password'), $user->password)) {
            return ApiResponse::error(
                'Current password is incorrect.',
                422,
                'INVALID_CURRENT_PASSWORD',
                ['current_password' => ['The provided current password is incorrect.']]
            );
        }

        $user->forceFill([
            'name' => trim($request->validated('name')),
            'email' => $newEmail,
        ])->save();

        return ApiResponse::success([
            'user' => $user->fresh()->toApiArray(),
        ], 'Profile updated successfully.');
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->validated('current_password'), $user->password)) {
            return ApiResponse::error(
                'Current password is incorrect.',
                422,
                'INVALID_CURRENT_PASSWORD',
                ['current_password' => ['The provided current password is incorrect.']]
            );
        }

        $user->forceFill([
            'password' => $request->validated('password'),
        ])->save();

        /** @var ApiToken $currentToken */
        $currentToken = $request->attributes->get('api_token');
        $revoked = $user->apiTokens()
            ->where('id', '!=', $currentToken->id)
            ->delete();

        return ApiResponse::success([
            'revoked_other_sessions' => $revoked,
        ], 'Password updated successfully.');
    }

    public function updateSessionTimeout(Request $request): JsonResponse
    {
        $min = (int) config('ppn.auth.min_session_timeout_minutes', 5);
        $max = (int) config('ppn.auth.max_session_timeout_minutes', 1440);

        $validated = $request->validate([
            'session_timeout_minutes' => ['required', 'integer', "min:{$min}", "max:{$max}"],
        ]);

        $user = $request->user();
        $user->forceFill([
            'session_timeout_minutes' => (int) $validated['session_timeout_minutes'],
        ])->save();

        return ApiResponse::success([
            'user' => $user->fresh()->toApiArray(),
        ], 'Session timeout updated.');
    }

    public function sessions(Request $request): JsonResponse
    {
        /** @var ApiToken $currentToken */
        $currentToken = $request->attributes->get('api_token');

        $sessions = $request->user()
            ->apiTokens()
            ->orderByDesc('last_used_at')
            ->get()
            ->map(static fn (ApiToken $token): array => $token->toSessionArray($currentToken->id))
            ->values();

        return ApiResponse::success([
            'sessions' => $sessions,
        ], 'Active sessions retrieved.');
    }

    public function revokeSession(Request $request, int $id): JsonResponse
    {
        $token = $request->user()
            ->apiTokens()
            ->where('id', $id)
            ->first();

        if ($token === null) {
            return ApiResponse::error('Session not found.', 404, 'NOT_FOUND');
        }

        $token->delete();

        return ApiResponse::success(null, 'Session revoked successfully.');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        Password::broker()->sendResetLink([
            'email' => mb_strtolower(trim($validated['email'])),
        ]);

        return ApiResponse::success(
            null,
            'If that email matches the owner account, a password reset token has been sent.'
        );
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $credentials = [
            'email' => mb_strtolower(trim($request->validated('email'))),
            'password' => $request->validated('password'),
            'password_confirmation' => $request->validated('password_confirmation'),
            'token' => $request->validated('token'),
        ];

        $status = Password::broker()->reset(
            $credentials,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                ])->save();

                $user->apiTokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return ApiResponse::error(__($status), 422, 'INVALID_RESET_TOKEN');
        }

        return ApiResponse::success(
            null,
            'Password has been reset successfully. Please sign in with your new password.'
        );
    }

    private function resolveDeviceName(Request $request): string
    {
        $userAgent = trim((string) $request->userAgent());
        if ($userAgent === '') {
            return 'API Client';
        }

        return mb_substr($userAgent, 0, 100);
    }
}
