<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureWebAuthenticated
{
    public function handle(Request $request, Closure $next, string $mode = 'unlocked'): Response
    {
        $rawToken = (string) $request->cookie(ApiToken::COOKIE_NAME, '');
        $resolved = ApiToken::resolveActiveToken($rawToken);
        $apiToken = $resolved['token'];

        if ($apiToken === null) {
            return redirect()
                ->route('login')
                ->withCookie(ApiToken::forgetAuthCookie())
                ->withCookie(ApiToken::forgetCsrfCookie());
        }

        if ($apiToken->is_locked && $mode !== 'allow-locked') {
            return redirect()->route('lock');
        }

        if (! $apiToken->is_locked) {
            $apiToken->forceFill(['last_used_at' => now()])->save();
        }

        $user = $apiToken->user;
        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);
        $request->attributes->set('api_token', $apiToken);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

        $expectedCsrf = ApiToken::csrfTokenFor($rawToken);
        $currentCsrf = (string) $request->cookie(ApiToken::CSRF_COOKIE_NAME, '');
        if ($currentCsrf === '' || ! hash_equals($expectedCsrf, $currentCsrf)) {
            $response->headers->setCookie(ApiToken::makeCsrfCookie($rawToken, (bool) $apiToken->remember));
        }

        return $response;
    }
}
