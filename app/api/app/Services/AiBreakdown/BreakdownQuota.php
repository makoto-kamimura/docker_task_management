<?php

namespace App\Services\AiBreakdown;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * AI のタスク分解を、1 人あたり 1 日（日本時間）に何回使えるか（README 6.7節）。
 * 数えるのは案を作れた回だけ（AI 側の失敗で回数を減らさない）。
 */
class BreakdownQuota
{
    private const TZ = 'Asia/Tokyo';

    public function __construct(private readonly int $dailyLimit) {}

    public function limit(): int
    {
        return max(0, $this->dailyLimit);
    }

    public function remaining(User $user): int
    {
        return max(0, $this->limit() - (int) Cache::get($this->key($user), 0));
    }

    public function consume(User $user): void
    {
        $key = $this->key($user);
        // 日が変わったら数え直す（鍵に日付を入れ、翌日の朝には消える期限を付ける）
        Cache::add($key, 0, Carbon::now(self::TZ)->endOfDay()->addHour());
        Cache::increment($key);
    }

    private function key(User $user): string
    {
        return 'ai-breakdown:'.$user->id.':'.Carbon::now(self::TZ)->toDateString();
    }
}
