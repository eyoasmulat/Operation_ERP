<?php

namespace App\Http\Requests\Access;

use App\Authorization\PermissionRegistry;
use App\Authorization\DataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (RolePolicy@managePermissions)
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(app(PermissionRegistry::class)->names())],
            'permission_scopes' => ['sometimes', 'array'],
            'permission_scopes.*' => ['required', Rule::enum(DataScope::class)],
        ];
    }
}
