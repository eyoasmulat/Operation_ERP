<?php

namespace App\Http\Requests\Tasks;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $creating = $this->route('task') === null;
        $activeUser = Rule::exists('users', 'id')->whereNull('deactivated_at');

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            // The project and unit are fixed when the task is created.
            'project_id' => $creating ? ['nullable', 'integer', Rule::exists('projects', 'id')] : ['prohibited'],
            'parent_task_id' => ['sometimes', 'nullable', 'integer', Rule::exists('tasks', 'id')],
            'organizational_unit_id' => $creating ? ['nullable', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)->whereNull('deleted_at')] : ['prohibited'],
            'milestone_id' => ['nullable', 'integer'],
            'deliverable_id' => ['nullable', 'integer'],
            // When editing, only people with tasks.assign send these; the controller refuses a change otherwise.
            'owner_user_id' => [...($creating ? ['nullable'] : ['sometimes', 'required']), 'integer', $activeUser],
            'assignee_user_id' => ['nullable', 'integer', $activeUser],
            'reviewer_user_id' => ['nullable', 'integer', $activeUser],
            'collaborator_ids' => ['nullable', 'array', 'max:50'],
            'collaborator_ids.*' => ['integer', 'distinct', $activeUser],
            // Category snapshot & weight (1–100, leaf tasks only); 1 counts like any other task.
            'task_category_id' => ['nullable', 'integer', Rule::exists('task_categories', 'id')],
            'progress_weight' => ['nullable', 'integer', 'min:1', 'max:100'],
            'estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'expected_output' => [$creating ? 'required' : 'sometimes', 'string', 'max:2000'],
            'priority' => ['required', Rule::in((array) config('tasks.priorities'))],
            'start_date' => ['nullable', 'date'],
            'due_date' => $creating ? ['required', 'date', 'after_or_equal:start_date'] : ['prohibited'],
            'is_recurring' => ['sometimes', 'boolean'],
            'recurrence_pattern' => ['required_if:is_recurring,true', 'nullable', 'string', Rule::in(['daily', 'weekly', 'biweekly', 'monthly', 'quarterly', 'yearly'])],
            'recurrence_interval' => ['nullable', 'integer', 'min:1', 'max:365'],
            'recurrence_days_of_week' => ['nullable', 'array'],
            'recurrence_days_of_week.*' => ['integer', 'between:0,6'],
            'recurrence_ends_at' => ['nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $task = $this->route('task');
            $taskModel = $task instanceof Task ? $task : ($task ? Task::find($task) : null);

            $project = null;
            if ($this->filled('project_id')) {
                $project = Project::find($this->input('project_id'));
            } elseif ($taskModel?->project_id) {
                $project = $taskModel->project;
            }

            if ($project === null) {
                return;
            }

            $projectStart = $project->start_date?->toDateString();
            $projectEnd = $project->planned_end_date?->toDateString();

            $startDate = $this->input('start_date');
            $dueDate = $this->input('due_date');

            if ($projectStart !== null) {
                if (filled($startDate) && $startDate < $projectStart) {
                    $v->errors()->add('start_date', "The start date cannot be before the project's start date ({$projectStart}).");
                }

                if (filled($dueDate) && $dueDate < $projectStart) {
                    $v->errors()->add('due_date', "The completion deadline cannot be before the project's start date ({$projectStart}).");
                }
            }

            if ($projectEnd !== null) {
                if (filled($startDate) && $startDate > $projectEnd) {
                    $v->errors()->add('start_date', "The start date cannot be after the project's planned end date ({$projectEnd}).");
                }

                if (filled($dueDate) && $dueDate > $projectEnd) {
                    $v->errors()->add('due_date', "The completion deadline cannot be after the project's planned end date ({$projectEnd}).");
                }
            }
        });
    }
}
