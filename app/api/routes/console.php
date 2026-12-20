<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('notifications:dispatch-free-slots')->everyMinute();
Schedule::command('notifications:dispatch-schedule-starts')->everyMinute();

// MCP の記録（90 日）とべき等のキー（24 時間）を消す（README の 18.11 節）
Artisan::command('mcp:prune', function () {
    $n = \App\Mcp\Server::prune();
    $this->info("mcp_call_logs: {$n['logs']} 件、mcp_idempotency_keys: {$n['keys']} 件を消しました");
})->purpose('MCP の古い記録とべき等のキーを消す');
Schedule::command('mcp:prune')->daily();
