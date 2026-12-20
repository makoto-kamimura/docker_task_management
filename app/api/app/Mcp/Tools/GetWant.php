<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\Task;
use App\Models\User;

class GetWant extends Tool
{
    public function name(): string
    {
        return 'get_want';
    }

    public function title(): string
    {
        return 'やりたいことの詳細';
    }

    public function description(): string
    {
        return 'やりたいこと 1 つと、ルートからの道筋、直下の子タスクを返す。分解の前に今の子タスクを確かめるのに使う。'.self::UNTRUSTED;
    }

    protected function properties(): array
    {
        return ['task_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'やりたいこと（タスク）の ID（list_wants で調べる）']];
    }

    protected function required(): array
    {
        return ['task_id'];
    }

    public function outputSchema(): array
    {
        return self::obj([
            'task' => Present::taskSchema(),
            'path' => self::listOf(Present::briefSchema()),
            'children' => self::listOf(Present::taskSchema()),
            'depth' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
        ]);
    }

    public function handle(array $args, User $user): array
    {
        $task = $user->tasks()->find($args['task_id']) ?? throw ToolError::notFound('やりたいこと');

        return [
            'task' => Present::task($task),
            'path' => array_map(fn (Task $a) => Present::brief($a), $task->ancestors()),
            'children' => $task->children()->orderBy('id')->get()->map(fn (Task $c) => Present::task($c))->all(),
            'depth' => $task->depth(),
        ];
    }
}
