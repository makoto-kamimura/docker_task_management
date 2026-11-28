<?php

namespace Tests\Fakes;

use App\Models\Task;
use App\Services\AiBreakdown\AiBreakdownException;
use App\Services\AiBreakdown\BreakdownSuggester;

/** テスト用：Claude API を呼ばずに、決めた案を返す */
class FakeBreakdownSuggester implements BreakdownSuggester
{
    /** @var list<array{task: int, hint: ?string, levels: int}> */
    public array $calls = [];

    public ?AiBreakdownException $failWith = null;

    public function __construct(public bool $isEnabled = true, public ?array $steps = null) {}

    public function enabled(): bool
    {
        return $this->isEnabled;
    }

    public function suggest(Task $task, ?string $hint, int $levels): array
    {
        $this->calls[] = ['task' => $task->id, 'hint' => $hint, 'levels' => $levels];
        if ($this->failWith !== null) {
            throw $this->failWith;
        }

        return $this->steps ?? [
            ['title' => '公式チュートリアルを15分読む', 'duration_minutes' => 15, 'children' => []],
            ['title' => '小さな画面を1つ作る', 'duration_minutes' => 60, 'children' => $levels >= 2 ? [
                ['title' => '画面の部品を書き出す', 'duration_minutes' => 15],
                ['title' => '1つ目の部品を作る', 'duration_minutes' => 30],
            ] : []],
        ];
    }
}
