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
