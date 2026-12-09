<?php

namespace App\Http\Requests\MonthlyPlans;

use Illuminate\Foundation\Http\FormRequest;

class PullMonthlyPlanTasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tasks' => ['required', 'array', 'min:1'],
            'tasks.*.task_id' => ['required', 'integer', 'exists:tasks,id'],
            'tasks.*.parts' => ['required', 'array', 'min:1'],
            'tasks.*.parts.*.start' => ['required', 'date'],
            'tasks.*.parts.*.end' => ['required', 'date'],
            'tasks.*.parts.*.label' => ['nullable', 'string', 'max:255'],
            'tasks.*.parts.*.hours' => ['nullable', 'numeric', 'min:0', 'max:168'],
            'tasks.*.parts.*.expected_output' => ['nullable', 'string', 'max:5000'],
            'tasks.*.parts.*.part_number' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
