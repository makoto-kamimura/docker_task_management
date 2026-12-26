<?php

namespace App\Console\Commands;

use App\Models\ScheduleBlock;
use App\Services\TodayStepNotifier;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

class DispatchScheduleStartNotifications extends Command
{
    protected $signature = 'notifications:dispatch-schedule-starts';

    protected $description = '「スキマ」に指定した予定の開始時刻に「今日の一歩」通知を生成・送信する';

    public function handle(TodayStepNotifier $notifier): int
    {
        $now = Date::now(config('app.timezone'))->startOfMinute();
        $minuteOfDay = $now->hour * 60 + $now->minute;

        // 自動で求める隙間時間と違い、こちらはユーザーが自分で「ここに通知して」と指定した枠。
        // 指定を尊重したいので、通知してよい時間帯（reminder_window_*）では絞り込まない。
        ScheduleBlock::query()
            ->with('user')
            ->where('day_of_week', $now->dayOfWeek)
            ->where('start_minute', $minuteOfDay)
            ->where('notify_at_start', true)
            ->chunkById(100, function (Collection $blocks) use ($notifier, $now) {
                foreach ($blocks as $block) {
                    if ($block->user !== null) {
                        $notifier->notify($block->user, $now);
                    }
                }
            });

        return self::SUCCESS;
    }
}
