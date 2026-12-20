<?php

use App\Http\Controllers\Api\AiBreakdownController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ComparisonController;
use App\Http\Controllers\Api\CompassController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\McpSettingsController;
use App\Http\Controllers\Api\ReminderSettingController;
use App\Http\Controllers\Api\ResumeController;
use App\Http\Controllers\Api\ResumeEntryController;
use App\Http\Controllers\Api\ScheduleBlockController;
use App\Http\Controllers\Api\SsoController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TaskLogController;
use App\Http\Controllers\Api\TitlePresetController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware(['auth:sanctum', 'login.method']);

    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware(['auth:sanctum', 'login.method']);

    // SSO (OpenID Connect)。OIDC_ISSUER などが未設定なら 404 (providers は sso: false)
    Route::get('/auth/providers', [SsoController::class, 'providers']);
    Route::get('/auth/sso/start', [SsoController::class, 'start']);
    Route::get('/auth/sso/callback', [SsoController::class, 'callback']);
    Route::post('/auth/sso/exchange', [SsoController::class, 'exchange']);
    // MCP サーバー（README の 5.1 節・18.11 節）。ログインのトークンではなく、AI 連携トークンか認証サーバーのアクセストークンで入る。
    // MCP_ENABLED=false なら 404
    Route::post('/mcp', McpController::class)->middleware('auth.mcp');
    Route::match(['get', 'delete'], '/mcp', [McpController::class, 'methodNotAllowed']);

    Route::middleware(['auth:sanctum', 'login.method'])->group(function () {
        // 「AI との連携」（MCP）の設定。本人だけ
        Route::get('/me/mcp', [McpSettingsController::class, 'show']);
        Route::put('/me/mcp-access', [McpSettingsController::class, 'setAccess']);
        Route::get('/me/mcp-tokens', [McpSettingsController::class, 'index']);
        Route::post('/me/mcp-tokens', [McpSettingsController::class, 'store']);
        Route::delete('/me/mcp-tokens/{id}', [McpSettingsController::class, 'destroy'])->whereNumber('id');

        Route::get('/me/identities', [SsoController::class, 'identities']);
        Route::post('/me/identities/sso/intent', [SsoController::class, 'intent']);
        Route::delete('/me/identities/sso', [SsoController::class, 'unlink']);
        Route::put('/me/sso-only', [SsoController::class, 'setSsoOnly']);
    });

    Route::middleware(['auth:sanctum', 'login.method'])->group(function () {
        Route::apiResource('tasks', TaskController::class)->except(['show']);
        // AI によるタスク分解（README 6.7節）。案を作るのは 1 分に 5 回まで（1 日の回数は BreakdownQuota）
        Route::get('/ai/breakdown', [AiBreakdownController::class, 'status']);
        Route::post('/tasks/{task}/ai-breakdown', [AiBreakdownController::class, 'suggest'])->middleware('throttle:5,1');
        Route::post('/tasks/{task}/subtasks', [AiBreakdownController::class, 'storeSubtasks']);

        // apiResource より先に置く。/schedule-blocks/{id} と食い合わないようにするため。
        Route::get('/schedule-blocks/free-slots', [ScheduleBlockController::class, 'freeSlots']);
        Route::apiResource('schedule-blocks', ScheduleBlockController::class)->except(['show']);

        Route::apiResource('title-presets', TitlePresetController::class)->only(['index', 'store', 'destroy']);

        Route::get('/resume', [ResumeController::class, 'show']);
        Route::patch('/resume/profile', [ResumeController::class, 'updateProfile']);
        Route::post('/resume/entries', [ResumeEntryController::class, 'store']);
        Route::patch('/resume/entries/{resume_entry}', [ResumeEntryController::class, 'update']);
        Route::delete('/resume/entries/{resume_entry}', [ResumeEntryController::class, 'destroy']);
        Route::post('/resume/entries/{resume_entry}/achieve', [ResumeEntryController::class, 'achieve']);
        Route::post('/resume/entries/{resume_entry}/task', [ResumeEntryController::class, 'createTask']);

        Route::get('/reminder-settings', [ReminderSettingController::class, 'show']);
        Route::patch('/reminder-settings', [ReminderSettingController::class, 'update']);

        Route::get('/comparisons/next', [ComparisonController::class, 'next']);
        Route::post('/comparisons', [ComparisonController::class, 'store']);

        Route::get('/compass/today', [CompassController::class, 'today']);

        Route::post('/task-logs', [TaskLogController::class, 'store']);

        Route::get('/dashboard', [DashboardController::class, 'index']);

        Route::post('/devices', [DeviceTokenController::class, 'store']);
    });
});
