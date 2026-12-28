<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Limit login attempts per email + IP so users on shared Wi-Fi never block each other.
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            return Limit::perMinute(10)->by($email . '|' . $request->ip());
        });

        // Force HTTPS links behind cloud reverse proxies (Render / Railway / Cloudflare).
        if ($this->app->environment('production') && !$this->app->runningInConsole()) {
            $appUrl = (string) config('app.url');
            if (str_starts_with($appUrl, 'https://') || request()->isSecure() || request()->header('X-Forwarded-Proto') === 'https') {
                URL::forceScheme('https');
            }
        }
    }
}
