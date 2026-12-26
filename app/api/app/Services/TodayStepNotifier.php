<?php

namespace App\Services;

use App\Jobs\SendPushNotificationJob;
use App\Models\PushNotification;
use App\Models\User;
use Illuminate\Support\Carbon;

/** 「今日の一歩」の通知を作って送る。隙間時間の通知と、予定の開始時刻の通知で使う。 */
class TodayStepNotifier
{
    public function __construct(private readonly TodayStepService $todayStepService) {}

    /** $now（分まで）の通知を 1 通だけ送る。送る内容が無ければ何もしない。 */
    public function notify(User $user, Carbon $now): void
    {
        // スケジューラの二重起動やリトライ、同じ分に始まる複数の枠、隙間時間と予定の重なりでも、1 通だけにする。
        $alreadySent = PushNotification::query()
            ->where('user_id', $user->id)
            ->whereDate('scheduled_at', $now->toDateString())
            ->whereTime('scheduled_at', $now->format('H:i:s'))
            ->exists();

        if ($alreadySent) {
            return;
        }

        // 実施できるやりたいことが無くても、二択・細分化を今日の一歩として声をかける。
        $step = $this->todayStepService->resolve($user);

        if (! $step->isActionable()) {
            return;
        }

        $notification = PushNotification::create([
            'user_id' => $user->id,
            'task_id' => $step->task?->id,
            'kind' => $step->kind->value,
            'scheduled_at' => $now,
        ]);

        SendPushNotificationJob::dispatch($notification);
    }
}
