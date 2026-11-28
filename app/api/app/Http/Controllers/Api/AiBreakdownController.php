<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSubtasksRequest;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\SuggestBreakdownRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Services\AiBreakdown\AiBreakdownException;
use App\Services\AiBreakdown\BreakdownQuota;
use App\Services\AiBreakdown\BreakdownSuggester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * AI によるタスク分解（README 6.7節・20.2節）。
 * 案を作る（保存しない）→ 利用者が選ぶ → 選んだものを子タスクとしてまとめて足す、の 2 段にする。
 */
class AiBreakdownController extends Controller
{
    public function __construct(
        private readonly BreakdownSuggester $suggester,
        private readonly BreakdownQuota $quota,
    ) {}

    /** 画面がボタンを出すか決めるための状態 */
    public function status(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'enabled' => $this->suggester->enabled() && $this->quota->limit() > 0,
            'limit' => $this->quota->limit(),
            'remaining' => $this->quota->remaining($request->user()),
        ]]);
    }

    public function suggest(SuggestBreakdownRequest $request, Task $task): JsonResponse
    {
        if (! $this->suggester->enabled() || $this->quota->limit() === 0) {
            return $this->error('AIのタスク分解は準備中です。', 503);
        }
        if ($task->status !== 'active') {
            return $this->error('アーカイブしたタスクは分けられません。', 422);
        }

        $levels = min(2, StoreTaskRequest::MAX_DEPTH - $task->depth());
        if ($levels < 1) {
            return $this->error('これ以上は分けられません（ツリーは最大5階層までです）。', 422);
        }

        $user = $request->user();
        if ($this->quota->remaining($user) === 0) {
            return $this->error('今日はAIのタスク分解を使える回数を使い切りました。明日またお試しください。', 429);
        }

        try {
            $steps = $this->suggester->suggest($task, $request->validated('hint'), $levels);
        } catch (AiBreakdownException $e) {
            return $this->error($e->getMessage(), $e->status);
        }

        $this->quota->consume($user);

        return response()->json([
            'data' => ['steps' => $steps, 'levels' => $levels],
            'meta' => ['limit' => $this->quota->limit(), 'remaining' => $this->quota->remaining($user)],
        ]);
    }

    /** 選んだ案を、子タスク（と孫）としてまとめて足す */
    public function storeSubtasks(StoreSubtasksRequest $request, Task $task): JsonResponse
    {
        $created = DB::transaction(function () use ($request, $task) {
            $created = [];
            foreach ($request->validated('items') as $item) {
                $child = $this->createChild($task, $item);
                $created[] = $child;
                foreach ($item['children'] ?? [] as $grand) {
                    $created[] = $this->createChild($child, $grand);
                }
            }

            return $created;
        });

        return TaskResource::collection(collect($created)->map->refresh())->response()->setStatusCode(201);
    }

    private function createChild(Task $parent, array $item): Task
    {
        return $parent->user->tasks()->create([
            'parent_id' => $parent->id,
            'title' => trim($item['title']),
            'duration_minutes' => $item['duration_minutes'] ?? null,
        ]);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
