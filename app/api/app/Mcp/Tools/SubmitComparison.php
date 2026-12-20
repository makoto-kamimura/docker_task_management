<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\Task;
use App\Models\User;
use App\Services\ComparisonRecorder;

class SubmitComparison extends Tool
{
    public function name(): string
    {
        return 'submit_comparison';
    }

    public function title(): string
    {
        return '二択の結果を登録する';
    }

    public function description(): string
    {
        return '利用者が二択で選んだ結果を登録し、ランキング（Elo）を更新する。AI が推測して選んだ結果を送ってはいけない。利用者が自分で選んだときだけ、chosen_by_user を true にして使う。';
    }

    public function write(): bool
    {
        return true;
    }

    protected function properties(): array
    {
        return [
            'winner_id' => ['type' => 'integer', 'minimum' => 1, 'description' => '利用者が「今重要」と選んだ方'],
            'loser_id' => ['type' => 'integer', 'minimum' => 1],
            'chosen_by_user' => ['type' => 'boolean', 'description' => '利用者が自分で選んだときだけ true'],
        ];
    }

    protected function required(): array
    {
        return ['winner_id', 'loser_id', 'chosen_by_user'];
    }

    public function outputSchema(): array
    {
        $side = self::obj(['id' => self::INT, 'title' => self::STR, 'rating' => self::NUM]);

        return self::obj(['winner' => $side, 'loser' => $side]);
    }

    public function handle(array $args, User $user): array
    {
        if ($args['chosen_by_user'] !== true) {
            throw new ToolError('confirmation_required', '利用者に「どちらが今重要か」を選んでもらってから、chosen_by_user を true にして呼び直してください。AI が選んではいけません');
        }
        if ($args['winner_id'] === $args['loser_id']) {
            throw new ToolError('invalid', '違う 2 つを選んでください');
        }
        $winner = $user->tasks()->find($args['winner_id']) ?? throw ToolError::notFound('やりたいこと');
        $loser = $user->tasks()->find($args['loser_id']) ?? throw ToolError::notFound('やりたいこと');
        foreach ([$winner, $loser] as $t) {
            if (! $t->isRoot() || $t->status !== 'active') {
                throw new ToolError('invalid', '比べられるのは、アーカイブしていないルートのやりたいことだけです');
            }
        }

        app(ComparisonRecorder::class)->record($user, $winner, $loser);
        $side = fn (Task $t) => ['id' => $t->id, 'title' => $t->title, 'rating' => round((float) $t->refresh()->rating, 1)];

        return ['winner' => $side($winner), 'loser' => $side($loser)];
    }
}
