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
        $headerBearer = (string) ($request->bearerToken() ?? '');
        $cookieToken = (string) $request->cookie(ApiToken::COOKIE_NAME, '');
        $bearer = $headerBearer !== '' ? $headerBearer : $cookieToken;
        $authenticatedViaCookie = $headerBearer === '' && $cookieToken !== '';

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

        if ($authenticatedViaCookie && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $csrfFailure = $this->verifyCookieCsrfAndOrigin($request, $cookieToken);
            if ($csrfFailure !== null) {
                return $csrfFailure;
            }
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

    private function verifyCookieCsrfAndOrigin(Request $request, string $cookieToken): ?Response
    {
        $secFetchSite = strtolower(trim((string) $request->header('Sec-Fetch-Site', '')));
        if ($secFetchSite !== '' && ! in_array($secFetchSite, ['same-origin', 'none'], true)) {
            return ApiResponse::error('Cross-site request blocked.', 403, 'CSRF_REJECTED');
        }

        $expectedOrigin = strtolower($request->getSchemeAndHttpHost());

        if ($request->headers->has('Origin')) {
            $rawOrigin = trim((string) $request->header('Origin', ''));
            $parsedOrigin = $this->extractOrigin($rawOrigin);
            if ($parsedOrigin === null || ! hash_equals($expectedOrigin, $parsedOrigin)) {
                return ApiResponse::error('Cross-site origin rejected.', 403, 'CSRF_REJECTED');
            }
        } elseif ($request->headers->has('Referer')) {
            $rawReferer = trim((string) $request->header('Referer', ''));
            if ($rawReferer !== '') {
                $parsedRefererOrigin = $this->extractOrigin($rawReferer);
                if ($parsedRefererOrigin === null || ! hash_equals($expectedOrigin, $parsedRefererOrigin)) {
                    return ApiResponse::error('Cross-site referer rejected.', 403, 'CSRF_REJECTED');
                }
            }
        }

        $csrfHeader = trim((string) $request->header(ApiToken::CSRF_HEADER_NAME, ''));
        $expectedCsrf = ApiToken::csrfTokenFor($cookieToken);

        if ($csrfHeader === '' || ! hash_equals($expectedCsrf, $csrfHeader)) {
            return ApiResponse::error('Invalid or missing CSRF token.', 403, 'CSRF_REJECTED');
        }

        return null;
    }

    private function extractOrigin(string $url): ?string
    {
        if ($url === '' || strtolower($url) === 'null') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $origin = $scheme.'://'.strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        $isDefaultPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);

        if ($port !== null && ! $isDefaultPort) {
            $origin .= ':'.$port;
        }

        return $origin;
    }
}
