<?php

namespace App\Http\Requests\WeeklyPlans;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WeeklyCommitmentRequest extends FormRequest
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
            'expected_output' => ['nullable', 'string', 'max:5000'],
            'assignee_user_id' => ['nullable', 'integer', $activeUser],
            'priority' => ['required', Rule::in((array) config('weekly_plans.priorities'))],
            'due_date' => ['nullable', 'date'],
            'task_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')],
            'project_deliverable_id' => ['nullable', 'integer', Rule::exists('project_deliverables', 'id')],
            'requires_evidence' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
