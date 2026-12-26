<?php

namespace App\Http\Requests;

use App\Models\ScheduleBlock;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;

class UpdateScheduleBlockRequest extends ScheduleBlockRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('schedule_block'));
    }

    public function rules(): array
    {
        return $this->blockRules('sometimes');
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var ScheduleBlock $block */
            $block = $this->route('schedule_block');

            // 部分更新なので、未指定の項目は既存値を使って時間帯を組み立て直す。
            $dayOfWeek = (int) $this->input('day_of_week', $block->day_of_week);
            $startMinute = (int) $this->input('start_minute', $block->start_minute);
            $endMinute = (int) $this->input('end_minute', $block->end_minute);

            if ($endMinute <= $startMinute) {
                $validator->errors()->add('end_minute', '終了時刻は開始時刻より後にしてください。');

                return;
            }

            $this->validateNoOverlap($validator, $dayOfWeek, $startMinute, $endMinute, $block->id);
        });
    }
}
