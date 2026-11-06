<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePipelineStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('crm_settings.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'win_probability' => ['sometimes', 'required', 'integer', 'between:0,100'],
            'is_won' => ['sometimes', 'boolean'],
            'is_lost' => ['sometimes', 'boolean'],
            'color' => ['sometimes', 'nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $stage = $this->route('pipelineStage') ?? $this->route('pipeline_stage');
                $isWon = $this->has('is_won') ? $this->boolean('is_won') : ($stage?->is_won ?? false);
                $isLost = $this->has('is_lost') ? $this->boolean('is_lost') : ($stage?->is_lost ?? false);

                if ($isWon && $isLost) {
                    $validator->errors()->add('is_won', 'A stage cannot be both a won and a lost stage.');
                }
            },
        ];
    }
}
