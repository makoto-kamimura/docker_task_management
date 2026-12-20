<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Models\ScheduleBlock;
use App\Models\User;
use App\Services\FreeSlotService;

class GetSchedule extends Tool
{
    public function name(): string
    {
        return 'get_schedule';
    }

    public function title(): string
    {
        return '時間割と隙間時間';
    }

    public function description(): string
    {
        return '曜日ごとの時間割と、その日の隙間時間（スキマ時間設定の時間帯と最小の長さで算出）を返す。「今日はいつ空いている？」に使う。'.self::UNTRUSTED;
    }

    protected function properties(): array
    {
        return ['day_of_week' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 6, 'description' => '0 = 日曜 … 6 = 土曜。省略すると今日']];
    }

    public function outputSchema(): array
    {
        $hhmm = ['type' => 'string', 'pattern' => '^\d{2}:\d{2}$'];

        return self::obj([
            'day_of_week' => self::INT,
            'blocks' => self::listOf(self::obj([
                'id' => self::INT, 'title' => self::STR, 'start' => $hhmm, 'end' => $hhmm,
                'task_id' => self::nullable(self::INT), 'notify_at_start' => self::BOOL,
            ])),
            'free_slots' => self::listOf(self::obj(['start' => $hhmm, 'end' => $hhmm, 'minutes' => self::INT])),
        ]);
    }

    public function handle(array $args, User $user): array
    {
        $day = $args['day_of_week'] ?? now(config('app.timezone'))->dayOfWeek;
        $blocks = $user->scheduleBlocks()->where('day_of_week', $day)->orderBy('start_minute')->get();

        return [
            'day_of_week' => $day,
            'blocks' => $blocks->map(fn (ScheduleBlock $b) => [
                'id' => $b->id,
                'title' => $b->title,
                'start' => Present::hhmm((int) $b->start_minute),
                'end' => Present::hhmm((int) $b->end_minute),
                'task_id' => $b->task_id,
                'notify_at_start' => (bool) $b->notify_at_start,
            ])->all(),
            'free_slots' => array_map(fn (array $s) => [
                'start' => Present::hhmm($s['start_minute']),
                'end' => Present::hhmm($s['end_minute']),
                'minutes' => $s['duration_minutes'],
            ], app(FreeSlotService::class)->forDay($user, $day)),
        ];
    }
}
