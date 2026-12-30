<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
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
        // The UI is Bootstrap 5; without this, paginator links render with
        // Tailwind classes and look broken (see the audit log page).
        Paginator::useBootstrapFive();

        // Fail loudly rather than run with unusable sessions and encryption.
        if (empty(config('app.key'))) {
            throw new \RuntimeException('APP_KEY is not set. Run `php artisan key:generate` or set it in .env.');
        }

        // The live APP_URL is still http, so links built outside a web request
        // (emailed sign-in links) would be http. Production is https-only.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
