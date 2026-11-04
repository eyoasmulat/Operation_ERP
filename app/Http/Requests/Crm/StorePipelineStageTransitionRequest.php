<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePipelineStageTransitionRequest extends FormRequest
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
            'from_stage_id' => ['required', 'integer', Rule::exists('pipeline_stages', 'id')],
            'to_stage_id' => [
                'required',
                'integer',
                Rule::exists('pipeline_stages', 'id'),
                Rule::notIn([(string) $this->input('from_stage_id')]),
            ],
            'allowed' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_stage_id.not_in' => 'A stage cannot transition to itself.',
        ];
    }
}
