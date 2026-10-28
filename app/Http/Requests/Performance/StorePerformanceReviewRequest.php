<?php

namespace App\Http\Requests\Performance;

use Illuminate\Foundation\Http\FormRequest;

/** Authorization is on the route (PerformanceReviewPolicy::create) and in the controller (per employee). */
class StorePerformanceReviewRequest extends FormRequest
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
        if ($this->filled('performance_cycle_id')) {
            return [
                'performance_cycle_id' => ['required', 'integer', 'exists:performance_cycles,id'],
                'employee_profile_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            ];
        }

        return [
            'employee_profile_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            'title' => ['required', 'string', 'max:150'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'due_date' => ['required', 'date'],
        ];
    }
}
