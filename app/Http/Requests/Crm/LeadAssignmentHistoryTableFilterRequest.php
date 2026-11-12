<?php

namespace App\Http\Requests\Crm;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LeadAssignmentHistoryTableFilterRequest extends FormRequest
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
            'strategy' => ['nullable', 'string', 'in:all,round_robin,load_balanced,manual,intake_auto'],
            'search' => ['nullable'],
        ];
    }

    /**
     * @return array{
     *     strategy?: ?string
     * }
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return array_filter([
            'strategy' => $validated['strategy'] ?? null,
        ], fn ($val) => $val !== null && $val !== '' && $val !== 'all');
    }
}
