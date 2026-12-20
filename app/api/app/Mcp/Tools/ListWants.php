<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Models\Task;
use App\Models\User;

class ListWants extends Tool
{
    public function name(): string
    {
        return 'list_wants';
    }

    public function title(): string
    {
        return 'やりたいことの一覧';
    }

    public function description(): string
    {
        return 'やりたいことの一覧を返す。既定はルートだけをランキング順に。scope を all にすると、子タスクも含めて返す。タイトルから ID を探すときにも使う。'.self::UNTRUSTED;
    }

    protected function properties(): array
    {
        return [
            'scope' => ['type' => 'string', 'enum' => ['roots', 'all'], 'default' => 'roots', 'description' => 'roots はルート（やりたいこと）だけ、all は子タスクも含む'],
            'status' => ['type' => 'string', 'enum' => ['active', 'archived'], 'default' => 'active'],
            'query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'タイトルの部分一致（大文字小文字・全角半角を区別しない）'],
        ] + self::pagingProperties();
    }

    public function outputSchema(): array
    {
        $task = Present::taskSchema();
        $task['properties']['rank'] = ['type' => ['integer', 'null'], 'description' => 'ルートのランキングの順位（子タスク・アーカイブは null）'];
        $task['properties']['children_count'] = ['type' => 'integer'];
        $task['required'] = [...$task['required'], 'rank', 'children_count'];

        return self::obj([
            'tasks' => self::listOf($task),
            'total' => self::INT,
            'next_cursor' => self::nullable(self::STR),
        ]);
    }

    public function handle(array $args, User $user): array
    {
        $status = $args['status'] ?? 'active';
        $tasks = $user->tasks()
            ->where('status', $status)
            ->when(($args['scope'] ?? 'roots') === 'roots', fn ($q) => $q->whereNull('parent_id'))
            ->withCount('children')
            ->orderByDesc('rating')
            ->orderBy('id')
            ->get();
        if (isset($args['query'])) {
            $needle = Present::normalize($args['query']);
            $tasks = $tasks->filter(fn (Task $t) => str_contains(Present::normalize($t->title), $needle));
        }

        // ランキング（active なルートを rating の降順）での順位
        $ranks = $status === 'active'
            ? $user->tasks()->where('status', 'active')->whereNull('parent_id')->orderByDesc('rating')->orderBy('id')->pluck('id')->flip()->all()
            : [];

        $rows = $tasks->values()->all();
        [$page, $next] = self::page($rows, $args);

        return [
            'tasks' => array_map(fn (Task $t) => Present::task($t) + [
                'rank' => isset($ranks[$t->id]) ? $ranks[$t->id] + 1 : null,
                'children_count' => (int) $t->children_count,
            ], $page),
            'total' => count($rows),
            'next_cursor' => $next,
        ];
    }

    public function targetIds(array $args, ?array $result): array
    {
        return [];
    }
}
