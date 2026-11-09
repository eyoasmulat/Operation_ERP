<?php

namespace App\Http\Requests\Leave;

use App\Models\LeaveRequest;
use Illuminate\Foundation\Http\FormRequest;

class LeaveTableFilterRequest extends FormRequest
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
            'status' => ['nullable', 'string', 'in:pending,approved,rejected,cancelled,all'],
            'leave_type' => ['nullable', 'integer'],
            'employee' => ['nullable', 'integer'],
            'unit' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'calendar' => ['nullable', 'boolean'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     leave_type?: ?int,
     *     employee?: ?int,
     *     unit?: ?int,
     *     year?: ?int,
     *     mine?: bool,
     *     date?: ?string,
     *     month?: ?string,
     *     calendar?: bool
     * }
     */
    public function filters(): array
    {
        $status = in_array($this->query('status'), [LeaveRequest::PENDING, LeaveRequest::APPROVED, LeaveRequest::REJECTED, LeaveRequest::CANCELLED], true)
            ? (string) $this->query('status')
            : null;

        return [
            'status' => $status,
            'leave_type' => $this->filled('leave_type') ? (int) $this->query('leave_type') : null,
            'employee' => $this->filled('employee') ? (int) $this->query('employee') : null,
            'unit' => $this->filled('unit') ? (int) $this->query('unit') : null,
            'year' => $this->filled('year') ? (int) $this->query('year') : null,
            'mine' => $this->boolean('mine'),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->query('date')) ? (string) $this->query('date') : null,
            'month' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $this->query('month')) ? (string) $this->query('month') : null,
            'calendar' => $this->boolean('calendar'),
        ];
    }
}
