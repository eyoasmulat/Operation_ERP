<?php

namespace App\Http\Requests\Access;

use App\Authorization\DataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (RolePolicy@update)
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')
                ->where('guard_name', config('auth.defaults.guard', 'web'))
                ->ignore($this->route('role'))],
            'description' => ['nullable', 'string', 'max:1000'],
            'data_scope' => ['required', Rule::enum(DataScope::class)],
        ];
    }
}
