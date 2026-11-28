<?php

namespace App\Providers;

use App\Services\AiBreakdown\BreakdownQuota;
use App\Services\AiBreakdown\BreakdownSuggester;
use App\Services\AiBreakdown\ClaudeBreakdownSuggester;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // AI によるタスク分解（README 6.7節）。テストでは偽物に差し替える
        $this->app->singleton(BreakdownSuggester::class, fn () => new ClaudeBreakdownSuggester(
            apiKey: config('services.anthropic.key'),
            model: (string) config('services.anthropic.model'),
            timeout: (float) config('services.anthropic.timeout'),
        ));
        $this->app->singleton(BreakdownQuota::class, fn () => new BreakdownQuota(
            (int) config('services.anthropic.breakdown_daily_limit'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
