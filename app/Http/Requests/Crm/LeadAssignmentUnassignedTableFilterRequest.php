<?php

namespace App\Http\Requests\Crm;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LeadAssignmentUnassignedTableFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor && (
            $actor->can('crm_leads.manage') ||
            $actor->can('crm_settings.manage') ||
            $actor->can('crm_leads.edit') ||
            $actor->can('crm_leads.view')
        );
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'source_id' => ['nullable', 'integer', 'exists:lead_sources,id'],
            'search' => ['nullable'],
        ];
    }

    /**
     * @return array{
     *     source_id?: ?int
     * }
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return array_filter([
            'source_id' => isset($validated['source_id']) ? (int) $validated['source_id'] : null,
        ], fn ($val) => $val !== null && $val !== '');
    }
}
