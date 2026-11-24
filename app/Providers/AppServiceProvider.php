<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        \Illuminate\Pagination\Paginator::useTailwind();
        \Illuminate\Support\Facades\View::composer('layouts.app', function ($view) {
            $view->with('brand', \App\Models\Setting::current());
        });
        \Illuminate\Support\Carbon::setLocale('de');
        $this->configurePublicRateLimits();
    }

    private function configurePublicRateLimits(): void
    {
        $retry = function (Request $request, array $headers) {
            $seconds = max(1, (int) ($headers['Retry-After'] ?? 60));
            $message = 'Zu viele Versuche. Bitte versuchen Sie es in '.$seconds.' Sekunden erneut.';
            return $request->expectsJson()
                ? response()->json(['message' => $message], 429, $headers)
                : response($message, 429, $headers);
        };

        // Reading and tracking must never consume image or signature attempts.
        RateLimiter::for('proposal-activity', fn (Request $request) =>
            Limit::perMinute(180)->by($request->ip())->response($retry));

        RateLimiter::for('proposal-media', fn (Request $request) => [
            Limit::perMinute(1800)->by('ip:'.$request->ip())->response($retry),
            Limit::perMinute(600)->by('recipient:'.hash('sha256', $request->route('token').'|'.$request->ip()))->response($retry),
        ]);

        foreach (['proposal-accept', 'proposal-decline', 'proposal-pdf'] as $action) {
            RateLimiter::for($action, fn (Request $request) => [
                // Retain an IP ceiling even when a client rotates recipient tokens.
                Limit::perMinute(60)->by('ip:'.$request->ip())->response($retry),
                Limit::perMinute(10)->by('recipient:'.hash('sha256', $request->route('token').'|'.$request->ip()))->response($retry),
            ]);
        }
    }
}
