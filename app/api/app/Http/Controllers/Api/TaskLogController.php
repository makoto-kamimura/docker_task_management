<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskLogRequest;
use App\Http\Resources\TaskLogResource;
use App\Models\Task;
use App\Services\TaskLogRecorder;

class TaskLogController extends Controller
{
    public function store(StoreTaskLogRequest $request, TaskLogRecorder $recorder)
    {
        $taskLog = $recorder->record(
            Task::findOrFail($request->validated('task_id')),
            $request->validated('started_at'),
            $request->validated('result'),
            $request->validated('elapsed_seconds'),
            $request->validated('source'),
        );

        return TaskLogResource::make($taskLog->refresh())->response()->setStatusCode(201);
    }
}
