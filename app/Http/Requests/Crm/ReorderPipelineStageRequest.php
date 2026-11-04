<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReorderPipelineStageRequest extends FormRequest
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
            'stage_ids' => ['required', 'array', 'min:1'],
            'stage_ids.*' => ['required', 'integer', 'distinct', Rule::exists('pipeline_stages', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stage_ids.*.distinct' => 'Each stage may appear only once in the order.',
        ];
    }
}
