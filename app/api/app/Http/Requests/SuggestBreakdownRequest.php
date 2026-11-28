<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SuggestBreakdownRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('task'));
    }

    public function rules(): array
    {
        return [
            // 「週末に2時間ずつ」「初心者向けに」など、案に添えたい補足
            'hint' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }
}
