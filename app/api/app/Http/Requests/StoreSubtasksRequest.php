<?php

namespace App\Http\Requests;

use App\Services\AiBreakdown\ClaudeBreakdownSuggester;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 子タスクをまとめて足す（AI の案から選んだもの。README 6.7節）。孫まで（2 階層）を一度に受け付ける。
 */
class StoreSubtasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('task'));
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.ClaudeBreakdownSuggester::MAX_STEPS],
            'items.*.title' => ['required', 'string', 'max:200'],
            'items.*.duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
            'items.*.children' => ['sometimes', 'array', 'max:'.ClaudeBreakdownSuggester::MAX_SUBSTEPS],
            'items.*.children.*.title' => ['required', 'string', 'max:200'],
            'items.*.children.*.duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
        ];
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $task = $this->route('task');
            $height = collect($this->input('items'))->contains(fn ($item) => ! empty($item['children'])) ? 2 : 1;

            if ($task->status !== 'active') {
                $validator->errors()->add('items', 'アーカイブしたタスクには追加できません。');
            } elseif ($task->depth() + $height > StoreTaskRequest::MAX_DEPTH) {
                $validator->errors()->add('items', 'ツリーは最大5階層までです。');
            }
        });
    }
}
