<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Give a schedule to one employee or one organizational unit. Authorization is on the route
 * (attendance.manage_schedules); the per-employee scope check is in the controller.
 */
class AssignScheduleRequest extends FormRequest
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
        return [
            'target' => ['required', Rule::in(['employee', 'unit'])],
            'employee_profile_id' => ['required_if:target,employee', 'nullable', 'integer', Rule::exists('employee_profiles', 'id')->whereNull('deleted_at')],
            'organizational_unit_id' => ['required_if:target,unit', 'nullable', 'integer', Rule::exists('organizational_units', 'id')],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
