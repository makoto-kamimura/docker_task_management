<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Models\Task;
use App\Models\User;
use App\Services\DashboardService;

class GetDashboard extends Tool
{
    public function name(): string
    {
        return 'get_dashboard';
    }

    public function title(): string
    {
        return 'ダッシュボード';
    }

    public function description(): string
    {
        return '今日のおすすめ・TOP10・今週の完了数・比較の回数・継続日数を返す。振り返りや励ましに使う。'.self::UNTRUSTED;
    }

    protected function properties(): array
    {
        return [];
    }

    public function outputSchema(): array
    {
        return self::obj([
            'recommendation' => self::nullable(Present::taskSchema()),
            'top10' => self::listOf(self::obj(['id' => self::INT, 'title' => self::STR, 'rating' => self::NUM])),
            'done_this_week' => self::INT,
            'comparisons_count' => self::INT,
            'streak_days' => self::INT,
        ]);
    }

    public function handle(array $args, User $user): array
    {
        $s = app(DashboardService::class)->summary($user);

        return [
            'recommendation' => $s['today_recommendation'] ? Present::task($s['today_recommendation']) : null,
            'top10' => $s['top_tasks']->map(fn (Task $t) => ['id' => $t->id, 'title' => $t->title, 'rating' => round((float) $t->rating, 1)])->values()->all(),
            'done_this_week' => (int) $s['completed_this_week'],
            'comparisons_count' => (int) $s['comparison_count'],
            'streak_days' => (int) $s['streak_days'],
        ];
    }
}
