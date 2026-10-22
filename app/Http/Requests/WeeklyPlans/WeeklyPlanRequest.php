<?php

namespace App\Http\Requests\WeeklyPlans;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class WeeklyPlanRequest extends FormRequest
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
        $activeUser = Rule::exists('users', 'id')->whereNull('deactivated_at');

        return [
            'title' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'period_start' => ['required', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'organizational_unit_id' => [
                'nullable',
                'integer',
                Rule::exists('organizational_units', 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'owner_user_id' => ['required', 'integer', $activeUser],
            'reviewer_user_id' => ['required', 'integer', $activeUser],
            'capacity_hours_per_assignee' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'commitments' => ['nullable', 'array'],
            'commitments.*.title' => ['required', 'string', 'max:255'],
            'commitments.*.description' => ['nullable', 'string', 'max:5000'],
            'commitments.*.expected_output' => ['required', 'string', 'max:5000'],
            'commitments.*.actual_output' => ['nullable', 'string', 'max:5000'],
            'commitments.*.actual_completed_date' => ['nullable', 'date'],
            'commitments.*.assignee_user_id' => ['required', 'integer', $activeUser],
            'commitments.*.responsible_employee_ids' => ['nullable', 'array'],
            'commitments.*.responsible_employee_ids.*' => ['integer', $activeUser],
            'commitments.*.priority' => ['nullable', Rule::in((array) config('weekly_plans.priorities'))],
            'commitments.*.due_date' => ['required', 'date'],
            'commitments.*.estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'commitments.*.task_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')],
            'commitments.*.project_deliverable_id' => ['nullable', 'integer', Rule::exists('project_deliverables', 'id')],
            'commitments.*.meeting_id' => ['nullable', 'integer', Rule::exists('meetings', 'id')],
            'commitments.*.requires_evidence' => ['nullable', 'boolean'],
            'commitments.*.carried_from_commitment_id' => ['nullable', 'integer', Rule::exists('weekly_commitments', 'id')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $unit = $this->filled('organizational_unit_id');
            $project = $this->filled('project_id');

            if ($unit === $project) {
                $v->errors()->add('organizational_unit_id', 'Choose either an organizational unit or a project, not both or neither.');
                $v->errors()->add('project_id', 'Choose either an organizational unit or a project, not both or neither.');
            }
        });
    }
}
