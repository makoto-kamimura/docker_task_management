<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskLog;
use Illuminate\Support\Facades\DB;

/**
 * 実施の記録（README の 9.2 節）。画面の API（POST /api/v1/task-logs）と MCP の record_step が同じ処理を通る。
 * 完了・少しだけのときは、タスクの last_done_at も更新する
 */
class TaskLogRecorder
{
    public function record(Task $task, \DateTimeInterface|string $startedAt, string $result, ?int $elapsedSeconds, string $source): TaskLog
    {
        return DB::transaction(function () use ($task, $startedAt, $result, $elapsedSeconds, $source) {
            $taskLog = TaskLog::create([
                'task_id' => $task->id,
                'started_at' => $startedAt,
                'finished_at' => now(),
                'result' => $result,
                'elapsed_seconds' => $elapsedSeconds,
                'source' => $source,
            ]);

            if (in_array($result, ['done', 'partial'], true)) {
                $task->update(['last_done_at' => now()]);
            }

            return $taskLog;
        });
    }
}
