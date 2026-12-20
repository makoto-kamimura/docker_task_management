<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\User;
use App\Services\TaskLogRecorder;
use Illuminate\Support\Carbon;

class RecordStep extends Tool
{
    public function name(): string
    {
        return 'record_step';
    }

    public function title(): string
    {
        return '一歩を記録する';
    }

    public function description(): string
    {
        return 'タスクを実施した結果を記録する（done＝完了・partial＝少しだけ・skipped＝また今度）。利用者が実施を報告したときに使う。タスクの ID は get_today_step か list_wants（scope: all）で調べる。';
    }

    public function write(): bool
    {
        return true;
    }

    protected function properties(): array
    {
        return [
            'task_id' => ['type' => 'integer', 'minimum' => 1],
            'result' => ['type' => 'string', 'enum' => ['done', 'partial', 'skipped']],
            'elapsed_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 600, 'description' => 'かかった時間（分）'],
            'started_at' => ['type' => 'string', 'format' => 'date-time', 'description' => '始めた日時。省略すると、今から elapsed_minutes 前'],
        ];
    }

    protected function required(): array
    {
        return ['task_id', 'result'];
    }

    public function outputSchema(): array
    {
        return self::obj([
            'log' => self::obj([
                'id' => self::INT, 'task_id' => self::INT,
                'result' => ['type' => 'string', 'enum' => ['done', 'partial', 'skipped']],
                'elapsed_seconds' => self::nullable(self::INT),
                'started_at' => ['type' => 'string', 'format' => 'date-time'],
            ]),
            'task' => Present::taskSchema(),
        ]);
    }

    public function handle(array $args, User $user): array
    {
        $task = $user->tasks()->find($args['task_id']) ?? throw ToolError::notFound('タスク');
        $minutes = $args['elapsed_minutes'] ?? null;
        $startedAt = isset($args['started_at']) ? Carbon::parse($args['started_at']) : now()->subMinutes($minutes ?? 0);

        $log = app(TaskLogRecorder::class)->record($task, $startedAt, $args['result'], $minutes === null ? null : $minutes * 60, 'mcp')->refresh();

        return [
            'log' => [
                'id' => $log->id,
                'task_id' => $log->task_id,
                'result' => $log->result,
                'elapsed_seconds' => $log->elapsed_seconds === null ? null : (int) $log->elapsed_seconds,
                'started_at' => Present::datetime($log->started_at),
            ],
            'task' => Present::task($task->refresh()),
        ];
    }
}
