<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\FreeSlotService;
use App\Services\TodayStepNotifier;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

class DispatchFreeSlotNotifications extends Command
{
    protected $signature = 'notifications:dispatch-free-slots';

    protected $description = '週間タイムテーブルの隙間時間が始まるたびに「今日の一歩」通知を生成・送信する';

    public function handle(FreeSlotService $freeSlotService, TodayStepNotifier $notifier): int
    {
        $now = Date::now(config('app.timezone'))->startOfMinute();
        $minuteOfDay = $now->hour * 60 + $now->minute;

        // 通知可能な時間帯の外にいるユーザーは、隙間を計算するまでもなく対象外。
        User::query()
            ->where('reminder_window_start_minute', '<=', $minuteOfDay)
            ->where('reminder_window_end_minute', '>', $minuteOfDay)
            ->chunkById(100, function (Collection $users) use ($freeSlotService, $notifier, $now, $minuteOfDay) {
                foreach ($users as $user) {
                    // 隙間が始まるちょうどその分だけ声をかける。途中の分では鳴らさない。
                    $startsNow = collect($freeSlotService->forDay($user, $now->dayOfWeek))
                        ->contains(fn (array $slot) => $slot['start_minute'] === $minuteOfDay);

                    if ($startsNow) {
                        $notifier->notify($user, $now);
                    }
                }
            });

        return self::SUCCESS;
    }
}
