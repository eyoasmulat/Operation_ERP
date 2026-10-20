<?php

namespace App\Http\Requests\Access;

use App\Authorization\PermissionDefinition;
use App\Authorization\PermissionRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCrossUnitAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (access_sharing.manage)
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $shareable = array_keys(array_filter(
            app(PermissionRegistry::class)->all(),
            fn (PermissionDefinition $d) => ! $d->critical && ! $d->sensitive,
        ));

        return [
            'grantee_unit_id' => ['required', 'integer', 'exists:organizational_units,id'],
            'target_unit_id' => ['required', 'integer', 'exists:organizational_units,id', 'different:grantee_unit_id'],
            'permission' => ['required', 'string', Rule::in($shareable)],
            'reason' => ['required', 'string', 'max:500'],
            'include_descendants' => ['sometimes', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
