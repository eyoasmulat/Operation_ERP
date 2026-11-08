<?php

namespace App\Http\Requests\Crm;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LeadAssignmentAgentTableFilterRequest extends FormRequest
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
            'status' => ['nullable', 'string', 'in:all,available,unavailable,at_capacity'],
            'search' => ['nullable'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string
     * }
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return array_filter([
            'status' => $validated['status'] ?? null,
        ], fn ($val) => $val !== null && $val !== '' && $val !== 'all');
    }
}
