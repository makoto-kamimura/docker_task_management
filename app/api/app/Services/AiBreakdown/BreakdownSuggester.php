<?php

namespace App\Services\AiBreakdown;

use App\Models\Task;

/**
 * やりたいこと（タスク）を、15〜30分で終わる子タスクに分ける案を作る（README 6.7節）。
 * 案は保存しない。利用者が選んだものだけを ApplyBreakdownRequest で登録する。
 *
 * テストでは偽物に差し替える（AppServiceProvider で結び付ける）。
 */
interface BreakdownSuggester
{
    /** API のキーがあり、使える状態か */
    public function enabled(): bool;

    /**
     * @param  int  $levels  作ってよい階層の数（1 = 子だけ、2 = 子と孫）。ツリーの深さの上限から決める
     * @return list<array{title: string, duration_minutes: int|null, children: list<array{title: string, duration_minutes: int|null}>}>
     *
     * @throws AiBreakdownException 案を作れなかったとき（利用者に出す文言を持つ）
     */
    public function suggest(Task $task, ?string $hint, int $levels): array;
}
