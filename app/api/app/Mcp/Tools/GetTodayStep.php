<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Models\User;
use App\Services\TodayStepService;

class GetTodayStep extends Tool
{
    public function name(): string
    {
        return 'get_today_step';
    }

    public function title(): string
    {
        return '今日の一歩';
    }

    public function description(): string
    {
        return 'いま踏み出すべき一歩を 1 つ返す。kind が task ならそのタスクを実施、compare なら二択（get_next_comparison）、breakdown なら分解（break_down_want）を勧める。none はやりたいことがまだない。'.self::UNTRUSTED;
    }

    protected function properties(): array
    {
        return [];
    }

    public function outputSchema(): array
    {
        return self::obj([
            'kind' => ['type' => 'string', 'enum' => ['task', 'compare', 'breakdown', 'none']],
            'task' => self::nullable(Present::taskSchema()),
            'path' => self::listOf(Present::briefSchema()),
        ]);
    }

    public function handle(array $args, User $user): array
    {
        $step = app(TodayStepService::class)->resolve($user);
        $kind = $step->kind->value === 'empty' ? 'none' : $step->kind->value;

        return [
            'kind' => $kind,
            'task' => $step->task ? Present::task($step->task) : null,
            'path' => $step->path(),
        ];
    }
}
