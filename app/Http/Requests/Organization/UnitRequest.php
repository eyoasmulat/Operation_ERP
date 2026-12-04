<?php

namespace App\Http\Requests\Organization;

use App\Authorization\UnitLeadScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
                function (string $attribute, mixed $value, Closure $fail): void {
                    $actor = $this->user();

                    if (
                        $actor !== null
                        && app(UnitLeadScope::class)->hasLeadScope($actor)
                        && ! app(UnitLeadScope::class)->canCreateUnder(
                            $actor,
                            $this->exists('parent_id') ? $value : $current?->parent_id,
                        )
                    ) {
                        $fail('You can only create or move units under a unit in your led hierarchy.');
                    }
                },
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

                        return;
                    }

                    $leadScope = app(UnitLeadScope::class);

                    if ($leadScope->hasLeadScope($this->user())) {
                        $unitIds = array_values(array_filter([
                            $current?->getKey(),
                            $this->input('parent_id') ?: $current?->parent_id,
                        ]));
                        $isMemberOfRelevantUnit = $unitIds !== []
                            && OrganizationalMembership::query()
                                ->whereIn('organizational_unit_id', $unitIds)
                                ->where('employee_profile_id', $employee->getKey())
                                ->whereNull('ended_at')
                                ->exists();

                        if (! $isMemberOfRelevantUnit) {
                            $fail('Choose a lead who is already a member of the parent or child unit.');
                        }
                    }
                },
            ],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $actor = $this->user();

            if (
                $actor !== null
                && app(UnitLeadScope::class)->hasLeadScope($actor)
                && ! app(UnitLeadScope::class)->canCreateUnder(
                    $actor,
                    $this->exists('parent_id')
                        ? $this->input('parent_id')
                        : $this->route('unit')?->parent_id,
                )
                && ! $validator->errors()->has('parent_id')
            ) {
                $validator->errors()->add('parent_id', 'You can only create or move units under a unit in your led hierarchy.');
            }
        }];
    }
}
