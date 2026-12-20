<?php

namespace App\Mcp\Tools;

use App\Http\Requests\StoreTaskRequest;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BreakDownWant extends Tool
{
    public const MAX_STEPS = 10;

    public function name(): string
    {
        return 'break_down_want';
    }

    public function title(): string
    {
        return 'やりたいことを分解する';
    }

    public function description(): string
    {
        return 'やりたいこと 1 つを、15〜30 分で終わる子タスクに分ける（1〜10 個。並び順のまま作る）。分解待ち（needs_breakdown）のタスクを今日の一歩にできる大きさにするときに使う。分ける前に、案を利用者に見せて了承を得てから confirmed_by_user を true にする。';
    }

    public function write(): bool
    {
        return true;
    }

    protected function properties(): array
    {
        return [
            'task_id' => ['type' => 'integer', 'minimum' => 1, 'description' => '分解するタスク'],
            'steps' => [
                'type' => 'array',
                'minItems' => 1,
                'maxItems' => self::MAX_STEPS,
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                        'duration_minutes' => ['type' => 'integer', 'enum' => [15, 30, 60]],
                    ],
                    'required' => ['title'],
                    'additionalProperties' => false,
                ],
            ],
            'confirmed_by_user' => ['type' => 'boolean', 'description' => '利用者が案を了承したら true'],
        ];
    }

    protected function required(): array
    {
        return ['task_id', 'steps', 'confirmed_by_user'];
    }

    public function outputSchema(): array
    {
        return self::obj([
            'task' => Present::taskSchema(),
            'children' => self::listOf(Present::taskSchema()),
        ]);
    }

    public function handle(array $args, User $user): array
    {
        $task = $user->tasks()->find($args['task_id']) ?? throw ToolError::notFound('やりたいこと');
        if ($args['confirmed_by_user'] !== true) {
            throw new ToolError('confirmation_required', '分解の案を利用者に見せて了承を得てから、confirmed_by_user を true にして呼び直してください');
        }
        if ($task->status !== 'active') {
            throw new ToolError('invalid', 'アーカイブしたタスクには追加できません。');
        }
        if ($task->depth() + 1 > StoreTaskRequest::MAX_DEPTH) {
            throw new ToolError('invalid', 'ツリーは最大5階層までです。');
        }
        foreach ($args['steps'] as $step) {
            if (trim($step['title']) === '') {
                throw new ToolError('invalid', '子タスクのタイトルを入れてください');
            }
        }

        // 途中で失敗したら何も作らない
        $children = DB::transaction(function () use ($user, $task, $args) {
            $children = [];
            foreach ($args['steps'] as $step) {
                $children[] = $user->tasks()->create([
                    'parent_id' => $task->id,
                    'title' => trim($step['title']),
                    'duration_minutes' => $step['duration_minutes'] ?? null,
                    'created_via' => 'mcp',
                ]);
            }
            $task->update(['needs_breakdown' => false]);

            return $children;
        });

        return [
            'task' => Present::task($task->refresh()),
            'children' => array_map(fn (Task $c) => Present::task($c->refresh()), $children),
        ];
    }
}
