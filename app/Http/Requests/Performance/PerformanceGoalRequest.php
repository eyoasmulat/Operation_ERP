<?php

namespace App\Http\Requests\Performance;

use App\Models\PerformanceGoal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Authorization is in the controller (PerformanceGoalPolicy::createFor) and on the update route. */
class PerformanceGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'goal_type' => [$creating ? 'required' : 'prohibited', Rule::in(PerformanceGoal::TYPES)],
            'employee_profile_id' => ['nullable', 'integer', 'exists:employee_profiles,id', 'required_if:goal_type,employee', 'prohibited_if:goal_type,team'],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id', 'required_if:goal_type,team', 'prohibited_if:goal_type,employee'],
            'performance_cycle_id' => ['nullable', 'integer', 'exists:performance_cycles,id'],
            'performance_review_id' => ['nullable', 'integer', 'exists:performance_reviews,id'],
            'parent_goal_id' => ['nullable', 'integer', 'exists:performance_goals,id'],
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'target' => ['nullable', 'string', 'max:2000'],
            'measure_type' => [$creating ? 'required' : 'sometimes', Rule::in(PerformanceGoal::MEASURES)],
            'unit' => ['nullable', 'string', 'max:30'],
            'baseline' => ['nullable', 'numeric'],
            'target_value' => ['nullable', 'numeric'],
            'weight' => ['nullable', 'integer', 'between:0,100'],
            'start_date' => ['nullable', 'date'],
            'deadline' => [$creating ? 'required' : 'sometimes', 'date', 'after_or_equal:start_date'],
        ];
    }
}
