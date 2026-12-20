<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreComparisonRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Services\ComparisonPairSelector;
use App\Services\ComparisonRecorder;
use Illuminate\Http\Request;

class ComparisonController extends Controller
{
    public function __construct(
        private readonly ComparisonPairSelector $pairSelector,
        private readonly ComparisonRecorder $comparisonRecorder,
    ) {}

    public function next(Request $request)
    {
        $excludePairs = $this->parseExcludePairs($request->query('exclude', []));

        $pair = $this->pairSelector->selectPair($request->user(), $excludePairs);

        if ($pair === null) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => [
                'left' => TaskResource::make($pair[0]),
                'right' => TaskResource::make($pair[1]),
            ],
        ]);
    }

    public function store(StoreComparisonRequest $request)
    {
        $user = $request->user();

        $winner = Task::findOrFail($request->validated('winner_task_id'));
        $loser = Task::findOrFail($request->validated('loser_task_id'));

        $this->comparisonRecorder->record($user, $winner, $loser);

        return response()->json(null, 201);
    }

    /**
     * @param  list<string>  $rawPairs  "taskIdA_taskIdB" 形式の配列
     * @return list<array{0: int, 1: int}>
     */
    private function parseExcludePairs(array $rawPairs): array
    {
        $pairs = [];

        foreach ($rawPairs as $raw) {
            if (! is_string($raw) || ! preg_match('/^(\d+)_(\d+)$/', $raw, $matches)) {
                continue;
            }
            $pairs[] = [(int) $matches[1], (int) $matches[2]];
        }

        return $pairs;
    }
}
