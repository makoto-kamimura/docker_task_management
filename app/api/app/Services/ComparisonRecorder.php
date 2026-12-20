<?php

namespace App\Services;

use App\Models\Comparison;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 二択の結果の登録と Elo の更新（README の 18.2 節）。画面の API（POST /api/v1/comparisons）と MCP の submit_comparison が同じ処理を通る
 */
class ComparisonRecorder
{
    public function __construct(private readonly EloRatingService $eloRatingService) {}

    public function record(User $user, Task $winner, Task $loser): void
    {
        DB::transaction(function () use ($user, $winner, $loser) {
            $winnerPriorComparisons = $winner->wonComparisons()->count() + $winner->lostComparisons()->count();
            $loserPriorComparisons = $loser->wonComparisons()->count() + $loser->lostComparisons()->count();

            $result = $this->eloRatingService->update(
                winnerRating: $winner->rating,
                loserRating: $loser->rating,
                winnerPriorComparisons: $winnerPriorComparisons,
                loserPriorComparisons: $loserPriorComparisons,
            );

            $winner->update(['rating' => $result['winner']]);
            $loser->update(['rating' => $result['loser']]);

            Comparison::create([
                'user_id' => $user->id,
                'winner_task_id' => $winner->id,
                'loser_task_id' => $loser->id,
                'compared_at' => now(),
            ]);
        });
    }
}
