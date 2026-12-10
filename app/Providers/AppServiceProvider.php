<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::share('ppn', config('ppn'));

        RateLimiter::for('auth-login', function (Request $request) {
            $email = mb_strtolower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by($request->ip().'|'.$email);
        });

        RateLimiter::for('auth-password-reset', function (Request $request) {
            $email = mb_strtolower((string) $request->input('email', ''));

            return Limit::perMinute(3)->by($request->ip().'|'.$email);
        });

        RateLimiter::for('auth-unlock', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip().'|'.($request->user()?->id ?? 'guest'));
        });

        RateLimiter::for('api-authenticated', function (Request $request) {
            return Limit::perMinute(120)->by(($request->user()?->id ?? 'guest').'|'.$request->ip());
        });

        RateLimiter::for('api-import-chunk', function (Request $request) {
            return Limit::perMinute(600)->by(($request->user()?->id ?? 'guest').'|'.$request->ip());
        });

        RateLimiter::for('api-health', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });
    }
}
