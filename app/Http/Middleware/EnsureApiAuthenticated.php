<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiAuthenticated
{
    public function handle(Request $request, Closure $next, string $mode = 'unlocked'): Response
    {
        $bearer = $request->bearerToken() ?: (string) $request->cookie(ApiToken::COOKIE_NAME, '');
        $resolved = ApiToken::resolveActiveToken($bearer);
        $apiToken = $resolved['token'];

        if ($apiToken === null) {
            return match ($resolved['reason']) {
                'TOKEN_EXPIRED' => ApiResponse::error('Your access token has expired. Please sign in again.', 401, 'TOKEN_EXPIRED'),
                'SESSION_TIMEOUT' => ApiResponse::error('Session timed out due to inactivity.', 401, 'SESSION_TIMEOUT'),
                default => ApiResponse::error(
                    $bearer === '' ? 'Authentication required.' : 'Invalid or revoked access token.',
                    401,
                    'UNAUTHENTICATED'
                ),
            };
        }

        if ($apiToken->is_locked && $mode !== 'allow-locked') {
            return ApiResponse::error('Session is locked. Unlock with your password to continue.', 423, 'SESSION_LOCKED');
        }

        if (! $apiToken->is_locked) {
            $apiToken->forceFill(['last_used_at' => now()])->save();
        }

        $user = $apiToken->user;
        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);
        $request->attributes->set('api_token', $apiToken);

        return $next($request);
    }
}
