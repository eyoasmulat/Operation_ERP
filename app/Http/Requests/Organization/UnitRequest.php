<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used for both create and update; on update the route's `unit` is ignored for uniqueness.
 */
class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (OrganizationalUnitPolicy)
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('organizational_units', 'code')->ignore($this->route('unit'))],
            'type' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', Rule::exists('organizational_units', 'id')->whereNull('deleted_at')],
        ];
    }
}
