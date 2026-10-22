<?php

namespace App\Http\Requests\Access;

use App\Authorization\DataScope;
use App\Authorization\PermissionRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'permission_scopes' => ['sometimes', 'nullable', 'array'],
        ];
    }

    /**
     * Permission names contain dots ("projects.create"), which the validator would read as nesting
     * in a "permission_scopes.*" rule, so the map is checked here key by key.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $scopes = $this->input('permission_scopes');

            if (! is_array($scopes)) {
                return;
            }

            $known = app(PermissionRegistry::class)->names();
            $allowed = array_map(fn (DataScope $s) => $s->value, DataScope::cases());

            foreach ($scopes as $permission => $scope) {
                if (! in_array($permission, $known, true) || ! is_string($scope) || ! in_array($scope, $allowed, true)) {
                    $validator->errors()->add('permission_scopes', "Invalid scope for {$permission}.");
                }
            }
        }];
    }

    /** @return array<string, string>|null null when the form did not send scopes (keep what exists) */
    public function scopes(): ?array
    {
        return is_array($this->input('permission_scopes')) ? $this->input('permission_scopes') : null;
    }
}
