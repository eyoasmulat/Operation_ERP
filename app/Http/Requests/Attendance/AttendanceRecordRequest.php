<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Manual entry (POST) and correction (PUT). Authorization is on the route
 * (AttendanceRecordPolicy) plus a per-employee check in the controller; the
 * time rules live in AttendanceService.
 */
class AttendanceRecordRequest extends FormRequest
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
        $rules = [
            'status' => ['required', 'string', Rule::in((array) config('hr.attendance.statuses'))],
            'check_in_at' => ['nullable', 'date'],
            'check_out_at' => ['nullable', 'date'],
            'open_break_ended_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:500'],
        ];

        if ($this->isMethod('POST')) {
            $rules['employee_profile_id'] = ['required', 'integer', Rule::exists('employee_profiles', 'id')->whereNull('deleted_at')];
            $rules['work_date'] = ['required', 'date_format:Y-m-d'];
        }

        return $rules;
    }
}
