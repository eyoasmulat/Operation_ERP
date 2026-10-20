<?php

namespace App\Http\Requests\Leave;

use App\Models\LeaveType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Create and update a leave type. Authorization is on the route (leave.manage_types).
 */
class LeaveTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => Str::upper(trim($this->input('code')))]);
        }

        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $current = $this->route('leaveType');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('leave_types', 'name')->ignore($current)],
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('leave_types', 'code')->ignore($current)],
            'description' => ['nullable', 'string', 'max:500'],
            'annual_days' => [
                'nullable', 'numeric', 'min:0', 'max:366',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && $value !== '' && fmod((float) $value * 2, 1.0) !== 0.0) {
                        $fail('Use whole or half days, for example 21 or 10.5.');
                    }
                },
            ],
            'requires_approval' => ['required', 'boolean'],
            'allows_half_day' => ['required', 'boolean'],
            'day_counting' => ['required', Rule::in([LeaveType::COUNT_WORKING, LeaveType::COUNT_CALENDAR])],
            'requires_document' => ['required', 'boolean'],
        ];
    }
}
