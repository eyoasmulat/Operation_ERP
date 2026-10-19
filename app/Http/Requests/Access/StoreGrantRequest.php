<?php

namespace App\Http\Requests\Access;

use App\Authorization\PermissionRegistry;
use App\Authorization\ScopeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGrantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (UserPolicy@manageGrants)
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $expiry = ['nullable', 'date', 'after:now'];

        if ($this->filled('starts_at')) {
            $expiry[] = 'after:starts_at';
        }

        return [
            'permission' => ['required', 'string', Rule::in(app(PermissionRegistry::class)->names())],
            'effect' => ['required', Rule::in(['allow', 'deny'])],
            'reason' => ['required', 'string', 'max:500'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => $expiry,
            'scope_type' => ['nullable', 'required_with:scope_id', Rule::in([ScopeRegistry::ORGANIZATIONAL_UNIT])],
            'scope_id' => ['nullable', 'required_with:scope_type', 'integer', 'exists:organizational_units,id'],
        ];
    }
}
