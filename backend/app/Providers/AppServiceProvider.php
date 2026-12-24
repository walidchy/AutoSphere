<?php

namespace App\Providers;

use App\Services\CardGateway;
use App\Services\StripeGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CardGateway::class, StripeGateway::class);
    }

    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(24)->by('ip:'.$request->ip()),
            Limit::perMinute(8)->by('account:'.hash('sha256', strtolower(is_string($request->input('email')) ? $request->input('email') : '')).'|'.$request->ip()),
        ]);
        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('account-mail', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('stripe', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));
        RateLimiter::for('catalog', fn (Request $request) => Limit::perMinute(config('autosphere.catalog_per_minute'))->by($request->ip()));
        RateLimiter::for('media-image', fn (Request $request) => Limit::perMinute(360)->by($request->ip()));
        RateLimiter::for('media-upload', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?? $request->ip()));
        RateLimiter::for('quote', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('newsletter', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('ready', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('account', fn (Request $request) => Limit::perMinute(140)->by($request->user()?->id ?? $request->ip()));
        RateLimiter::for('staff-search', fn (Request $request) => Limit::perMinute(50)->by($request->user()?->id ?? $request->ip()));
        RateLimiter::for('lead', fn (Request $request) => Limit::perMinute(12)->by($request->user()?->id ?? $request->ip()));
        RateLimiter::for('support', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?? $request->ip()));
    }
}
