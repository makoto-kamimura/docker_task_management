<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Models\User;
use App\Services\ComparisonPairSelector;

class GetNextComparison extends Tool
{
    public function name(): string
    {
        return 'get_next_comparison';
    }

    public function title(): string
    {
        return '次の二択';
    }

    public function description(): string
    {
        return '次に比べる 2 つのやりたいこと（ルート）を返す。利用者に「どちらが今重要？」と聞くために使う。AI が自分で選んではいけない。pair が null なら比べるものがない。'.self::UNTRUSTED;
    }

    protected function properties(): array
    {
        return [];
    }

    public function outputSchema(): array
    {
        return self::obj([
            'pair' => ['type' => ['array', 'null'], 'items' => Present::briefSchema(), 'minItems' => 2, 'maxItems' => 2],
        ]);
    }

    public function handle(array $args, User $user): array
    {
        $pair = app(ComparisonPairSelector::class)->selectPair($user);

        return ['pair' => $pair === null ? null : [Present::brief($pair[0]), Present::brief($pair[1])]];
    }
}
