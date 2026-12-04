<?php

namespace App\Http\Requests\Access;

use App\Authorization\DataScope;
use App\Authorization\UnitLeadScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (RolePolicy@create)
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->where('guard_name', config('auth.defaults.guard', 'web'))],
            'description' => ['nullable', 'string', 'max:1000'],
            'data_scope' => ['required', Rule::enum(DataScope::class)],
            'is_active' => ['sometimes', 'boolean'],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $actor = $this->user();
            $leadScope = app(UnitLeadScope::class);

            if (
                $actor !== null
                && $leadScope->hasLeadScope($actor)
                && ! $leadScope->canCreateUnder($actor, $this->input('organizational_unit_id'))
            ) {
                $validator->errors()->add(
                    'organizational_unit_id',
                    'Choose a unit in your led hierarchy for this role.',
                );
            }
        }];
    }
}
