<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfWebAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $rawToken = (string) $request->cookie(ApiToken::COOKIE_NAME, '');
        $resolved = ApiToken::resolveActiveToken($rawToken);
        $apiToken = $resolved['token'];

        if ($apiToken !== null) {
            return $apiToken->is_locked
                ? redirect()->route('lock')
                : redirect()->route('dashboard');
        }

        return $next($request);
    }
}
