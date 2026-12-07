<?php

namespace App\Http\Requests\Attendance;

use App\Models\Lookup;
use Illuminate\Foundation\Http\FormRequest;

class AttendanceTableFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'employee' => ['nullable', 'integer'],
            'unit' => ['nullable', 'integer'],
            'schedule' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     date?: ?string,
     *     month?: ?string,
     *     employee?: ?int,
     *     unit?: ?int,
     *     schedule?: ?int,
     *     status?: ?string
     * }
     */
    public function filters(): array
    {
        $requestedStatus = $this->query('status');

        $status = in_array(
            $requestedStatus,
            Lookup::valuesFor('attendance_statuses'),
            true
        )
            ? (string) $requestedStatus
            : null;

        return [
            'date' => preg_match(
                '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/',
                (string) $this->query('date')
            )
                ? (string) $this->query('date')
                : null,

            'month' => preg_match(
                '/^\d{4}-(0[1-9]|1[0-2])$/',
                (string) $this->query('month')
            )
                ? (string) $this->query('month')
                : null,

            'employee' => $this->filled('employee')
                ? (int) $this->query('employee')
                : null,

            'unit' => $this->filled('unit')
                ? (int) $this->query('unit')
                : null,

            'schedule' => $this->filled('schedule')
                ? (int) $this->query('schedule')
                : null,

            'status' => $status,
        ];
    }
}
