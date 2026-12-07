<?php

namespace App\Http\Requests\Employees;

use App\Models\EmployeeProfile;
use App\Models\JobTitle;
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
            $this->merge([
                'work_email' => Str::lower(trim($this->input('work_email'))),
            ]);
        }

        // On create, the employment path determines the starting status.
        if ($this->isMethod('POST') && $this->filled('employment_path')) {
            $this->merge([
                'employment_status' => $this->input('employment_path') === 'onboarding'
                    ? 'onboarding'
                    : 'active',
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

        // Only enforce the managed catalog when job titles have been configured.
        $hasConfiguredJobTitles = JobTitle::query()->exists();
        $jobTitleRules = ['required', 'string', 'max:255'];

        if ($hasConfiguredJobTitles) {
            $allowedJobTitles = JobTitle::query()
                ->where('is_active', true)
                ->pluck('name')
                ->all();

            // Allow the existing title when editing, even if it is inactive.
            $employee = $this->route('employee');

            if (
                $employee instanceof EmployeeProfile &&
                filled($employee->job_title)
            ) {
                $allowedJobTitles[] = $employee->job_title;
            }

            $jobTitleRules[] = Rule::in(array_values(array_unique($allowedJobTitles)));
        }

        return [
            'employee_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('employee_profiles', 'employee_number')
                    ->ignore($this->route('employee')),
            ],

            'full_name' => ['required', 'string', 'max:255'],

            'work_email' => array_values(array_filter([
                'required',
                'string',
                'email',
                'max:255',
                $this->isMethod('POST') && $this->user()?->can('accounts.create')
                    ? Rule::unique('users', 'email')
                    : null,
            ])),

            'phone' => ['nullable', 'string', 'max:50'],

            'job_title' => $jobTitleRules,

            'employment_path' => [
                $this->isMethod('POST') ? 'required' : 'prohibited',
                Rule::in(['active', 'onboarding']),
            ],

            'employment_status' => [
                $this->isMethod('POST') ? 'nullable' : 'required',
                'string',
                'max:50',
            ],

            'organizational_unit_id' => [
                'required',
                'integer',
                Rule::exists('organizational_units', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],

            // Optional: the EmployeeService assigns the Unit Lead
            // automatically when Automatic mode is enabled.
            'reporting_manager_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('employee_profiles', 'id')
                    ->whereNull('deleted_at'),
            ],

            'start_date' => ['nullable', 'date'],

            'end_date' => $endDate,

            'skills' => ['nullable', 'string', 'max:2000'],

            // Sensitive fields remain protected by the controller.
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
            'job_title.required' => 'Select a job title.',
            'job_title.in' => 'Please select a valid active job title.',
            'organizational_unit_id.required' => 'Assign the person to an organizational unit.',
        ];
    }
}
