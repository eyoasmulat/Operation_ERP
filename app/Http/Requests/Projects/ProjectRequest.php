<?php

namespace App\Http\Requests\Projects;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // On update the owner and visibility are only sent by people allowed to change them.
        $presence = $this->route('project') === null ? ['required'] : ['sometimes', 'required'];
        $activeUser = Rule::exists('users', 'id')->whereNull('deactivated_at');

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'business_objective' => ['nullable', 'string', 'max:5000'],
            'organizational_unit_id' => ['required', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)->whereNull('deleted_at')],
            // When editing, only people with projects.manage_access send these; the controller refuses a change otherwise.
            'owner_user_id' => [...$presence, 'integer', $activeUser],
            'lead_user_id' => ['nullable', 'integer', $activeUser],
            'visibility' => [...$presence, Rule::in((array) config('projects.visibility'))],
            'start_date' => ['required', 'date'],
            'planned_end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'priority' => ['required', Rule::in((array) config('projects.priorities'))],
            'reporting_frequency' => ['required', Rule::in((array) config('projects.reporting_frequencies'))],
            'reporting_requirements' => ['nullable', 'string', 'max:5000'],
            'member_ids' => ['nullable', 'array', 'max:200'],
            'member_ids.*' => ['integer', 'distinct', $activeUser],
            'participating_unit_ids' => ['nullable', 'array', 'max:100'],
            'participating_unit_ids.*' => ['integer', 'distinct', Rule::exists('organizational_units', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }
}
