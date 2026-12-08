<?php

namespace App\Http\Controllers\Access;

use App\Authorization\UnitLeadScope;
use App\Http\Requests\Access\StoreUnitRoleRequest;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\Role;
use App\Services\Access\RoleService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class UnitRoleController extends AccessController
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly UnitLeadScope $leadScope,
    ) {}

    /** Server-side rows for the "Roles given to this unit" table. */
    public function data(Request $request, OrganizationalUnit $unit): JsonResponse
    {
        $actor = $request->user();
        $canViewOwnedRoles = $actor->can('own_roles.view')
            && $this->leadScope->isInLedSubtree($actor, $unit);

        abort_unless(
            $actor->can('roles.view')
            || $canViewOwnedRoles
            || $this->leadScope->canAssignRoles($actor, $unit),
            403,
        );

        $canRevoke = $this->leadScope->canAssignRoles($actor, $unit);
        $tone = fn (string $status): string => match ($status) {
            'active' => 'green',
            'scheduled' => 'amber',
            default => 'slate',
        };

        $grants = OrganizationalUnitRole::query()
            ->where('organizational_unit_id', $unit->getKey())
            ->whereNull('revoked_at')
            ->with('role:id,name');

        return DataTables::eloquent($grants)
            ->addColumn('role', fn (OrganizationalUnitRole $g) => '<span class="font-semibold text-foreground">'.e($g->role?->name ?? '—').'</span>')
            ->addColumn('reaches', fn (OrganizationalUnitRole $g) => $g->include_descendants ? 'This unit and the units below' : 'This unit only')
            ->editColumn('expires_at', fn (OrganizationalUnitRole $g) => $g->expires_at?->format('Y-m-d H:i') ?? 'No expiry')
            ->addColumn('status', fn (OrganizationalUnitRole $g) => DataTableHtml::badge(ucfirst($g->activityStatus()), $tone($g->activityStatus())))
            ->editColumn('reason', fn (OrganizationalUnitRole $g) => $g->reason ?? '—')
            ->addColumn('actions', fn (OrganizationalUnitRole $g) => $canRevoke && in_array($g->activityStatus(), ['active', 'scheduled'], true)
                ? DataTableHtml::actions([DataTableHtml::action('revoke-role', 'Revoke', ['id' => $g->id, 'role' => $g->role?->name ?? ''], 'danger')])
                : '')
            ->orderColumn('role', fn ($query, string $direction) => $query->orderBy(
                Role::query()->select('name')->whereColumn('roles.id', 'organizational_unit_roles.role_id'),
                $direction,
            ))
            ->orderColumn('reaches', 'include_descendants $1')
            ->filterColumn('role', fn ($query, string $keyword) => $query->whereHas('role', fn ($q) => $q->where('name', 'like', "%{$keyword}%")))
            ->rawColumns(['role', 'status', 'actions'])
            ->only(['role', 'reaches', 'expires_at', 'status', 'reason', 'actions'])
            ->toJson();
    }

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
