<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesScheduleOverlap;
use App\Models\ScheduleBlock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** 予定の登録と更新で共通の入力の規則。 */
abstract class ScheduleBlockRequest extends FormRequest
{
    use ValidatesScheduleOverlap;

    /** @param  'required'|'sometimes'  $presence  登録は必須、更新は送られた項目だけ */
    protected function blockRules(string $presence): array
    {
        return [
            'title' => [$presence, 'string', 'max:100'],
            'day_of_week' => [$presence, 'integer', 'min:0', 'max:'.ScheduleBlock::LAST_DAY_OF_WEEK],
            'start_minute' => [$presence, 'integer', 'min:0', 'max:'.(ScheduleBlock::MINUTES_PER_DAY - 1)],
            'end_minute' => [$presence, 'integer', 'min:1', 'max:'.ScheduleBlock::MINUTES_PER_DAY],
            'task_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('tasks', 'id')->where('user_id', $this->user()->id),
            ],
            'notify_at_start' => ['sometimes', 'boolean'],
        ];
    }
}
