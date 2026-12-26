<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;

class StoreScheduleBlockRequest extends ScheduleBlockRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = $this->blockRules('required');
        $rules['end_minute'][] = 'gt:start_minute';

        return $rules;
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateNoOverlap(
                $validator,
                (int) $this->validated('day_of_week'),
                (int) $this->validated('start_minute'),
                (int) $this->validated('end_minute'),
            );
        });
    }
}
