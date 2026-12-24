<?php
namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider {
    public function register(): void {}

    public function boot(): void {
        if ($this->app->environment('production') && !$this->app->runningInConsole()) {
            $appUrl = (string) config('app.url');
            if (str_starts_with($appUrl, 'https://') || request()->isSecure() || request()->header('X-Forwarded-Proto') === 'https') {
                URL::forceScheme('https');
            }
        }
    }
}
