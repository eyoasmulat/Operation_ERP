<?php

namespace App\Http\Requests\WeeklyPlans;

use App\Models\WeeklyPlan;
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
    protected function prepareForValidation(): void
    {
        $commitments = $this->input('commitments');
        if (is_array($commitments)) {
            $ownerId = $this->input('owner_user_id') ?: $this->user()?->id;
            foreach ($commitments as $i => $c) {
                if (is_array($c)) {
                    if (empty($c['assignee_user_id']) && $ownerId) {
                        $commitments[$i]['assignee_user_id'] = $ownerId;
                    }
                    if (empty($c['expected_output']) && ! empty($c['title'])) {
                        $commitments[$i]['expected_output'] = $c['title'];
                    }
                    if (empty($c['priority'])) {
                        $commitments[$i]['priority'] = 'medium';
                    }
                    if (empty($c['due_date'])) {
                        if (! empty($c['planned_end_date'])) {
                            $commitments[$i]['due_date'] = $c['planned_end_date'];
                        } elseif (! empty($c['planned_start_date'])) {
                            $commitments[$i]['due_date'] = $c['planned_start_date'];
                        }
                    }
                    if (empty($c['source'])) {
                        $commitments[$i]['source'] = (! empty($c['task_id']) && (! empty($c['planned_start_date']) || ! empty($c['part_number'])))
                            ? 'task_pull'
                            : 'manual';
                    }
                }
            }
            $this->merge(['commitments' => $commitments]);
        }
    }

    public function rules(): array
    {
        $activeUser = Rule::exists('users', 'id')->whereNull('deactivated_at');

        return [
            'title' => ['nullable', 'string', 'max:255'],
            'plan_scope' => ['nullable', Rule::in(['employee', 'project', 'unit'])],
            'notes' => ['nullable', 'string', 'max:5000'],
            'expected_weekly_deliverables' => ['nullable', 'string', 'max:5000'],
            'include_saturday' => ['nullable', 'boolean'],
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
            'commitments.*.expected_output' => ['nullable', 'string', 'max:5000'],
            'commitments.*.actual_output' => ['nullable', 'string', 'max:5000'],
            'commitments.*.actual_completed_date' => ['nullable', 'date'],
            'commitments.*.assignee_user_id' => ['nullable', 'integer', $activeUser],
            'commitments.*.responsible_employee_ids' => ['nullable', 'array'],
            'commitments.*.responsible_employee_ids.*' => ['integer', $activeUser],
            'commitments.*.priority' => ['nullable', Rule::in((array) config('weekly_plans.priorities'))],
            'commitments.*.due_date' => ['required', 'date'],
            'commitments.*.source' => ['nullable', Rule::in(['manual', 'task_pull'])],
            'commitments.*.planned_start_date' => ['nullable', 'date'],
            'commitments.*.planned_end_date' => ['nullable', 'date'],
            'commitments.*.part_number' => ['nullable', 'integer', 'min:1'],
            'commitments.*.part_label' => ['nullable', 'string', 'max:255'],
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
            $actor = $this->user();
            $scope = $this->input('plan_scope');
            $unit = $this->filled('organizational_unit_id');
            $project = $this->filled('project_id');

            if ($scope === 'employee') {
                if ($project) {
                    $v->errors()->add('project_id', 'An employee weekly plan cannot be linked to a project directly.');
                }

                return;
            }

            $existingPlan = $this->route('weeklyPlan') ?: $this->route('weekly_plan');
            if (! $existingPlan instanceof WeeklyPlan && is_numeric($existingPlan)) {
                $existingPlan = WeeklyPlan::query()->find($existingPlan);
            }

            if ($scope === 'project') {
                if ($actor && ! $actor->can('planProject', [WeeklyPlan::class, $existingPlan])) {
                    $v->errors()->add('plan_scope', 'You are not authorized to create or manage project weekly plans.');
                }

                if (! $project) {
                    $v->errors()->add('project_id', 'A project is required for project weekly plans.');
                }
                if ($unit) {
                    $v->errors()->add('organizational_unit_id', 'A project weekly plan cannot also be assigned to an organizational unit.');
                    $v->errors()->add('project_id', 'A project weekly plan cannot also be assigned to an organizational unit.');
                }

                return;
            }

            if ($scope === 'unit') {
                if ($actor && ! $actor->can('planDepartment', [WeeklyPlan::class, $existingPlan])) {
                    $v->errors()->add('plan_scope', 'You are not authorized to create or manage department weekly plans.');
                }

                if (! $unit) {
                    $v->errors()->add('organizational_unit_id', 'An organizational unit is required for department weekly plans.');
                }
                if ($project) {
                    $v->errors()->add('project_id', 'A department weekly plan cannot also be assigned to a project.');
                    $v->errors()->add('organizational_unit_id', 'A department weekly plan cannot also be assigned to a project.');
                }

                return;
            }

            // Legacy / unspecified scope checks
            if ($project && $actor && ! $actor->can('planProject', [WeeklyPlan::class, $existingPlan])) {
                $v->errors()->add('plan_scope', 'You are not authorized to create or manage project weekly plans.');
            }
            if ($unit && ! $project && $actor && ! $actor->can('planDepartment', [WeeklyPlan::class, $existingPlan])) {
                $v->errors()->add('plan_scope', 'You are not authorized to create or manage department weekly plans.');
            }

            // Default / unit scope: exactly one of unit or project
            if ($unit === $project) {
                $v->errors()->add('organizational_unit_id', 'Choose either an organizational unit or a project, not both or neither.');
                $v->errors()->add('project_id', 'Choose either an organizational unit or a project, not both or neither.');
            }
        });
    }
}
