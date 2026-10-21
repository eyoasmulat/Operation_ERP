<?php

namespace App\Http\Requests\Employees;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('work_email'))) {
            $this->merge(['work_email' => Str::lower(trim($this->input('work_email')))]);
        }

        // On create, the path chooses the starting employment status (no free-typed status).
        if ($this->isMethod('POST') && $this->filled('employment_path')) {
            $this->merge([
                'employment_status' => $this->input('employment_path') === 'onboarding' ? 'onboarding' : 'active',
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $endDate = ['nullable', 'date'];

        if ($this->filled('start_date')) {
            $endDate[] = 'after_or_equal:start_date';
        }

        return [
            // Blank on create: EmployeeService fills it from the shared ID sequence.
            'employee_number' => ['nullable', 'string', 'max:50', Rule::unique('employee_profiles', 'employee_number')->ignore($this->route('employee'))],
            'full_name' => ['required', 'string', 'max:255'],
            'work_email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            // Required for every employee (SRS directory + onboarding completion gate).
            'job_title' => ['required', 'string', 'max:255'],
            // Create: employment_path sets status (active now vs needs onboarding). Edit: free status.
            'employment_path' => [$this->isMethod('POST') ? 'required' : 'prohibited', Rule::in(['active', 'onboarding'])],
            'employment_status' => [$this->isMethod('POST') ? 'nullable' : 'required', 'string', 'max:50'],
            'organizational_unit_id' => [
                'required',
                'integer',
                Rule::exists('organizational_units', 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'reporting_manager_id' => ['nullable', 'integer', Rule::exists('employee_profiles', 'id')->whereNull('deleted_at')],
            'start_date' => ['nullable', 'date'],
            'end_date' => $endDate,
            'skills' => ['nullable', 'string', 'max:2000'],
            // Sensitive: the controller refuses these unless the person holds employees.update_sensitive.
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'home_address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'job_title.required' => 'Enter a job title.',
            'organizational_unit_id.required' => 'Assign the person to an organizational unit.',
        ];
    }
}
