<?php

namespace App\Mcp\Tools;

use App\Models\Task;
use Illuminate\Support\Carbon;

/** ツールの結果の組み立て（タスクの形・日時・時刻） */
class Present
{
    public static function task(Task $t): array
    {
        return [
            'id' => $t->id,
            'parent_id' => $t->parent_id,
            'title' => $t->title,
            'duration_minutes' => $t->duration_minutes === null ? null : (int) $t->duration_minutes,
            'deadline_type' => $t->deadline_type ?? 'none',
            'status' => $t->status ?? 'active',
            'needs_breakdown' => (bool) $t->needs_breakdown,
            'last_done_at' => self::datetime($t->last_done_at),
        ];
    }

    public static function taskSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'parent_id' => ['type' => ['integer', 'null']],
                'title' => ['type' => 'string'],
                'duration_minutes' => ['type' => ['integer', 'null']],
                'deadline_type' => ['type' => 'string', 'enum' => ['today', 'week', 'month', 'none']],
                'status' => ['type' => 'string', 'enum' => ['active', 'archived']],
                'needs_breakdown' => ['type' => 'boolean', 'description' => '分解待ち（大きすぎて今日の一歩にできない）'],
                'last_done_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
            ],
            'required' => ['id', 'parent_id', 'title', 'duration_minutes', 'deadline_type', 'status', 'needs_breakdown', 'last_done_at'],
        ];
    }

    public static function brief(Task $t): array
    {
        return ['id' => $t->id, 'title' => $t->title];
    }

    public static function briefSchema(): array
    {
        return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'title' => ['type' => 'string']], 'required' => ['id', 'title']];
    }

    /** オフセット付きの ISO 8601（アプリのタイムゾーン） */
    public static function datetime(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return Carbon::parse($v)->setTimezone(config('app.timezone'))->toIso8601String();
    }

    /** 0:00 からの経過分を HH:MM に（24:00 は 24:00 のまま） */
    public static function hhmm(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }

    /** 大文字小文字・全角半角の違いをなくす */
    public static function normalize(string $s): string
    {
        return mb_strtolower(mb_convert_kana($s, 'asKV'));
    }
}
