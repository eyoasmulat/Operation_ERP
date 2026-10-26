<?php

namespace App\Http\Requests\Performance;

use App\Models\PerformanceCycle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Authorization is on the route (PerformanceCyclePolicy::manage, performance.configure). */
class PerformanceCycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'self_assessment_due' => ['nullable', 'date', 'after_or_equal:period_start', 'required_if:requires_self_assessment,1', 'required_if:requires_self_assessment,true'],
            'manager_due' => ['required', 'date', 'after_or_equal:'.($this->filled('self_assessment_due') ? 'self_assessment_due' : 'period_start')],
            'approval_due' => ['required', 'date', 'after_or_equal:manager_due'],
            'requires_self_assessment' => ['required', 'boolean'],
            'scope_type' => ['required', Rule::in(PerformanceCycle::SCOPES)],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer', 'exists:organizational_units,id'],
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => ['integer', 'exists:employee_profiles,id'],
            'criteria_ids' => ['nullable', 'array'],
            'criteria_ids.*' => ['integer', 'exists:performance_criteria,id'],
        ];
    }
}
