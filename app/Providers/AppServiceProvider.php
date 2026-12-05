<?php

namespace App\Providers;

use App\Services\Strava\StravaClient;
use App\Support\CurrentAthlete;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(StravaClient::class, fn () => StravaClient::fromConfig());
        $this->app->scoped(CurrentAthlete::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // OAuth sign-in for MCP connectors: consent screen shown after logging in.
        Passport::authorizationView('mcp.authorize');
        Passport::tokensExpireIn(now()->addDays(30));
        Passport::refreshTokensExpireIn(now()->addDays(180));
    }
}
