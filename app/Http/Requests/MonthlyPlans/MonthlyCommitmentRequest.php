<?php

namespace App\Http\Requests\MonthlyPlans;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MonthlyCommitmentRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            // Optional on quick-add: MonthlyPlanService defaults expected_output to title and assignee to the plan owner.
            'expected_output' => ['nullable', 'string', 'max:5000'],
            'actual_output' => ['nullable', 'string', 'max:5000'],
            'actual_completed_date' => ['nullable', 'date'],
            'assignee_user_id' => ['nullable', 'integer', $activeUser],
            'responsible_employee_ids' => ['nullable', 'array'],
            'responsible_employee_ids.*' => ['integer', $activeUser],
            'priority' => ['required', Rule::in((array) config('monthly_plans.priorities'))],
            'due_date' => ['required', 'date'],
            'estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'task_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')],
            'project_deliverable_id' => ['nullable', 'integer', Rule::exists('project_deliverables', 'id')],
            'meeting_id' => ['nullable', 'integer', Rule::exists('meetings', 'id')],
            'requires_evidence' => ['nullable', 'boolean'],
            'amendment_note' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
