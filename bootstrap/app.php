<?php

use App\Http\Middleware\BlockSearchIndexing;
use App\Http\Middleware\EnsureApiAuthenticated;
use App\Http\Middleware\EnsureWebAuthenticated;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RedirectIfWebAuthenticated;
use App\Http\Middleware\SecurityHeaders;
use App\Models\ApiToken;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(BlockSearchIndexing::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->encryptCookies(except: [ApiToken::COOKIE_NAME, ApiToken::CSRF_COOKIE_NAME]);
        $middleware->api(prepend: [ForceJsonResponse::class]);
        $middleware->alias([
            'auth.api' => EnsureApiAuthenticated::class,
            'auth.web' => EnsureWebAuthenticated::class,
            'guest.web' => RedirectIfWebAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('Validation failed.', 422, 'VALIDATION_ERROR', $e->errors());
            }

            return null;
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('Authentication required.', 401, 'UNAUTHENTICATED');
            }

            return null;
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('Too many requests. Please try again later.', 429, 'RATE_LIMITED');
            }

            return null;
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('Endpoint or resource not found.', 404, 'NOT_FOUND');
            }

            return null;
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('HTTP method not allowed for this endpoint.', 405, 'METHOD_NOT_ALLOWED');
            }

            return null;
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*')) {
                $status = $e->getStatusCode();
                $code = $status === 403 ? 'FORBIDDEN' : 'HTTP_ERROR';

                return ApiResponse::error($e->getMessage() ?: 'Request failed.', $status, $code);
            }

            return null;
        });
    })->create();
