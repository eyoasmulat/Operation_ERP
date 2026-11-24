<?php

namespace App\Http\Requests\Organization;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is handled by the route policy.
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var OrganizationalUnit|null $current */
        $current = $this->route('unit');

        return [
            'name' => ['required', 'string', 'max:255'],

            'code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('organizational_units', 'code')->ignore($current),
            ],

            'type' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($current): void {
                    if ($current !== null && $current->type === $value) {
                        return;
                    }

                    if (! OrganizationalUnitType::query()
                        ->where('key', $value)
                        ->where('is_active', true)
                        ->exists()) {
                        $fail('Choose one of the unit types set up for your organization.');
                    }
                },
            ],

            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('organizational_units', 'id')->whereNull('deleted_at'),
            ],

            'starts_on' => ['nullable', 'date_format:Y-m-d'],

            'ends_on' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:starts_on',
            ],

            'lead_employee_profile_id' => [
                'nullable',
                'integer',
                Rule::exists('employee_profiles', 'id')->whereNull('deleted_at'),
                function (string $attribute, mixed $value, Closure $fail) use ($current): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (
                        $current !== null &&
                        (int) $current->lead_employee_profile_id === (int) $value
                    ) {
                        return;
                    }

                    $employee = EmployeeProfile::query()->find($value);

                    if (
                        $employee === null ||
                        ! $this->user()->can('employees.view', $employee)
                    ) {
                        $fail('You can only choose a lead from the people you are allowed to see.');
                    }
                },
            ],
        ];
    }
}
