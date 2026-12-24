<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // MCP の保護されたリソースのメタデータ（RFC 9728）。セッションを使わないので、web のグループに入れない
        then: function () {
            Illuminate\Support\Facades\Route::get('/.well-known/oauth-protected-resource/api/v1/mcp', [App\Http\Controllers\Api\McpController::class, 'protectedResource']);
            Illuminate\Support\Facades\Route::get('/.well-known/oauth-protected-resource', [App\Http\Controllers\Api\McpController::class, 'protectedResource']);
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // 前段のプロキシが渡す X-Forwarded-For から、接続元の IP を読む（回数の制限は接続元ごとに数える）
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'login.method' => \App\Http\Middleware\EnforceLoginMethod::class,
            'auth.mcp' => \App\Http\Middleware\AuthenticateMcp::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
