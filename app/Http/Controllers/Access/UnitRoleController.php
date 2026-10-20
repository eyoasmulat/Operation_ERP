<?php

namespace App\Http\Controllers\Access;

use App\Http\Requests\Access\StoreUnitRoleRequest;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\Role;
use App\Services\Access\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Roles given to everyone in an organizational unit. Both routes require roles.assign.
 */
class UnitRoleController extends AccessController
{
    public function __construct(private readonly RoleService $roles) {}

    public function store(StoreUnitRoleRequest $request, OrganizationalUnit $unit): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->roles->assignRoleToUnit(
                $unit,
                Role::query()->findOrFail($data['role_id']),
                $data['reason'],
                (bool) ($data['include_descendants'] ?? false),
                $this->toCarbon($data['expires_at'] ?? null),
                $this->toCarbon($data['starts_at'] ?? null),
                $request->user(),
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Role given to the unit.');
    }

    public function revoke(Request $request, OrganizationalUnit $unit, OrganizationalUnitRole $grant): RedirectResponse
    {
        abort_unless((int) $grant->organizational_unit_id === (int) $unit->getKey(), 404);

        if ($grant->revoked_at !== null) {
            return back()->with('status', 'That entry was already revoked.');
        }

        try {
            $this->roles->revokeUnitRole($grant, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Role taken away from the unit.');
    }
}
