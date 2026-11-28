<?php

namespace App\Http\Requests\Attendance;

use App\Models\Lookup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'status' => [
                'required',
                'string',
                Rule::in(Lookup::valuesFor('attendance_statuses')),
            ],
            'check_in_at' => ['nullable', 'date'],
            'check_out_at' => ['nullable', 'date'],
            'open_break_ended_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:500'],
        ];

        if ($this->isMethod('POST')) {
            $rules['employee_profile_id'] = [
                'required',
                'integer',
                Rule::exists('employee_profiles', 'id')
                    ->whereNull('deleted_at'),
            ];

            $rules['work_date'] = [
                'required',
                'date_format:Y-m-d',
            ];
        }

        return $rules;
    }
}
