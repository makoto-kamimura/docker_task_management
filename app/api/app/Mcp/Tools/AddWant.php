<?php

namespace App\Mcp\Tools;

use App\Http\Requests\StoreTaskRequest;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\User;

class AddWant extends Tool
{
    public function name(): string
    {
        return 'add_want';
    }

    public function title(): string
    {
        return 'やりたいことを登録する';
    }

    public function description(): string
    {
        return 'やりたいことをタイトルだけで登録する。parent_id を指定すると、そのやりたいことの子タスクになる。同じタイトルがないか、先に list_wants で確かめる。';
    }

    public function write(): bool
    {
        return true;
    }

    protected function properties(): array
    {
        return [
            'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
            'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => '省略するとルート（やりたいこと）'],
            'duration_minutes' => ['type' => 'integer', 'enum' => [15, 30, 60], 'description' => '所要時間（分）'],
            'deadline_type' => ['type' => 'string', 'enum' => ['today', 'week', 'month', 'none'], 'default' => 'none', 'description' => 'いつまでに'],
        ];
    }

    protected function required(): array
    {
        return ['title'];
    }

    public function outputSchema(): array
    {
        return self::obj(['task' => Present::taskSchema()]);
    }

    public function handle(array $args, User $user): array
    {
        $title = trim($args['title']);
        if ($title === '') {
            throw new ToolError('invalid', 'タイトルを入れてください');
        }
        $parentId = $args['parent_id'] ?? null;
        if ($parentId !== null) {
            // 画面の API と同じ検査 (StoreTaskRequest)。ほかの利用者のタスクは存在しないものと同じに扱う
            $parent = $user->tasks()->find($parentId) ?? throw ToolError::notFound('親のやりたいこと');
            if ($parent->status !== 'active') {
                throw new ToolError('invalid', 'アーカイブしたタスクには追加できません。');
            }
            if ($parent->depth() >= StoreTaskRequest::MAX_DEPTH) {
                throw new ToolError('invalid', 'ツリーは最大5階層までです。');
            }
        } elseif ($user->hasReachedRootTaskLimit()) {
            throw new ToolError('conflict', StoreTaskRequest::rootLimitMessage());
        }

        $task = $user->tasks()->create([
            'title' => $title,
            'parent_id' => $parentId,
            'duration_minutes' => $args['duration_minutes'] ?? null,
            'deadline_type' => $args['deadline_type'] ?? 'none',
            'created_via' => 'mcp',
        ])->refresh();

        return ['task' => Present::task($task)];
    }
}
