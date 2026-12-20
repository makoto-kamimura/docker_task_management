<?php

namespace App\Providers;

use App\Mcp\Tokens;
use App\Services\AiBreakdown\BreakdownQuota;
use App\Services\AiBreakdown\BreakdownSuggester;
use App\Services\AiBreakdown\ClaudeBreakdownSuggester;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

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
        // AI 連携トークン（MCP 用。login_method = mcp）は /api/v1/mcp だけで使う。通常の API（auth:sanctum）では受け付けない（README の 17 章）
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $isValid) => $isValid && $token->login_method !== Tokens::LOGIN_METHOD
        );
    }
}
