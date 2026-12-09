<?php

namespace App\Http\Controllers;

use App\Authorization\UnitLeadScope;
use App\Http\Controllers\Access\AccessController;
use App\Http\Requests\Organization\UnitRequest;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\OrganizationalUnitType;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\RoleService;
use App\Services\Organization\OrganizationalUnitService;
use App\Services\Organization\OrgUnitTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class OrganizationalUnitController extends AccessController
{
    public function __construct(
        private readonly OrganizationalUnitService $units,
        private readonly RoleService $roles,
        private readonly UnitLeadScope $leadScope,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        return Inertia::render('organization/units/index', [
            'is_unit_lead' => $this->leadScope->hasLeadScope($actor),
            'types' => OrganizationalUnitType::query()
                ->orderBy('label')
                ->get(['key', 'label'])
                ->map(fn ($type) => [
                    'key' => $type->key,
                    'label' => $type->label,
                ])
                ->values()
                ->all(),

            'can' => [
                'create' => $actor->can('create', OrganizationalUnit::class),
                'createRole' => $actor->can('create', Role::class),
                'update' => $actor->can('organizational_units.update')
                    || $actor->can('own_organizational_units.update'),
                'deactivate' => $actor->can('organizational_units.deactivate'),
                'manageTypes' => $actor->can('organizational_units.update'),
            ],
        ]);
    }

    /**
     * Server-side rows for the units table.
     * Hierarchy order until the user sorts.
     */
    public function data(
        Request $request,
        OrgUnitTableQuery $queryService
    ): JsonResponse {
        $actor = $request->user();

        $canDeactivate = $actor->can('organizational_units.deactivate');
        $canEdit = $actor->can('organizational_units.update')
            || $actor->can('own_organizational_units.update');
        $visibleUnitIds = $actor->can('organizational_units.view')
            ? null
            : $this->leadScope->visibleUnitIds($actor);
        $ledUnitIds = $this->leadScope->ledUnitIds($actor);

        $units = $queryService->getUnitsCollection($actor, [
            'type' => (string) $request->query('type', ''),
            'status' => (string) $request->query('status', ''),
        ]);

        $tone = fn (string $status): string => match ($status) {
            'active' => 'green',
            'scheduled' => 'amber',
            default => 'slate',
        };

        return DataTables::collection($units)

            ->editColumn(
                'name',
                fn ($unit) => '<span class="flex items-center gap-2 font-semibold text-foreground" style="padding-left: '
                    .($unit->depth * 1.5).'rem">'
                    .($unit->depth > 0
                        ? '<span aria-hidden="true" class="text-muted-foreground/70">↳</span>'
                        : '')
                    .'<span>'.e($unit->name).'</span></span>'
            )

            ->editColumn(
                'code',
                fn ($unit) => '<span class="font-mono text-xs text-muted-foreground">'
                    .e($unit->code ?? '—')
                    .'</span>'
            )

            ->editColumn(
                'type_label',
                fn ($unit) => '<span class="inline-flex h-6 items-center rounded-md bg-muted px-2 text-xs font-semibold text-[#33466b]">'
                    .e($unit->type_label)
                    .'</span>'
            )

            ->editColumn('lead', fn ($unit) => $unit->lead ?? '—')

            ->editColumn('runs', fn ($unit) => $unit->runs ?? '—')

            ->editColumn('parent', fn ($unit) => $unit->parent ?? '—')
            ->editColumn('status', fn ($unit) => DataTableHtml::badge(ucfirst($unit->status), $tone($unit->status)))
            ->addColumn('actions', function ($unit) use ($actor, $canEdit, $canDeactivate, $visibleUnitIds, $ledUnitIds): string {
                $buttons = [];

                $buttons[] = DataTableHtml::eyeLink('/organization/units/'.$unit->id.'/edit', 'View unit details');

                $isInEditableScope = $visibleUnitIds === null
                    || in_array((int) $unit->id, $visibleUnitIds, true);
                $isOwnLedUnit = $actor->can('own_organizational_units.update')
                    && in_array((int) $unit->id, $ledUnitIds, true);

                if ($canEdit && $isInEditableScope && ! $isOwnLedUnit) {
                    $buttons[] = DataTableHtml::editAction('edit', 'Edit unit', [
                        'id' => $unit->id,
                        'name' => $unit->name,
                    ]);
                }

                if ($canDeactivate && $isInEditableScope && ! $isOwnLedUnit) {
                    if ($unit->is_active) {
                        $buttons[] = DataTableHtml::archiveAction('deactivate', 'Deactivate unit', [
                            'id' => $unit->id,
                            'name' => $unit->name,
                        ]);
                    } else {
                        $buttons[] = DataTableHtml::restoreAction('activate', 'Reactivate unit', [
                            'id' => $unit->id,
                            'name' => $unit->name,
                        ]);
                    }
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['name', 'code', 'type_label', 'status', 'actions']) // only these are HTML; everything else is escaped by Yajra
            // Explicit allow-list of fields.
            ->only([
                'name',
                'code',
                'type_label',
                'lead',
                'runs',
                'parent',
                'members_count',
                'status',
                'actions',
            ])

            ->toJson();
    }

    /**
     * Server-side rows for the People tab of a unit.
     * Only people the viewer may see.
     */
    public function membersData(
        Request $request,
        OrganizationalUnit $unit
    ): JsonResponse {
        $actor = $request->user();

        $isUnitLead = $this->leadScope->hasLeadScope($actor);
        $memberships = $this->activeMembershipsInVisibleHierarchy($actor, $unit);
        $visibleIds = EmployeeProfile::query()
            ->accessibleBy($actor, 'employees.view')
            ->whereIn('id', $memberships->pluck('employee_profile_id'))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $rows = $memberships
            ->filter(fn (OrganizationalMembership $m) => in_array(
                (int) $m->employee_profile_id,
                $visibleIds,
                true
            ))
            ->map(fn (OrganizationalMembership $m) => (object) [
                'id' => $m->id,
                'full_name' => $m->employeeProfile->full_name,
                'employee_number' => $m->employeeProfile->employee_number,
                'organizational_unit_id' => (int) $m->organizational_unit_id,
                'organizational_unit_name' => $m->organizationalUnit->name,
                'organizational_unit' => $m->organizationalUnit,
                'is_primary' => (bool) $m->is_primary,
                'roles' => $m->roles->pluck('name')->all(),
                'role_ids' => $m->roles->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ])->values();

        return DataTables::collection($rows)
            ->editColumn('full_name', fn ($row) => DataTableHtml::person($row->full_name))
            ->editColumn('employee_number', fn ($row) => '<span class="font-mono text-xs text-muted-foreground">'.e($row->employee_number).'</span>')
            ->addColumn('unit', fn ($row) => $row->organizational_unit_name)
            ->addColumn('roles', function ($row) {
                if (empty($row->roles)) {
                    return '<span class="text-xs text-muted-foreground">—</span>';
                }

                return collect($row->roles)
                    ->map(fn (string $role) => DataTableHtml::badge($role, 'muted'))
                    ->implode(' ');
            })
            ->addColumn('primary', fn ($row) => $row->is_primary ? DataTableHtml::badge('Primary', 'green') : '<span class="text-muted-foreground">No</span>')
            ->addColumn('actions', function ($row) use ($actor, $isUnitLead): string {
                $buttons = [];
                $membershipUnit = $row->organizational_unit;
                $canAssignRoles = $this->leadScope->canAssignRoles($actor, $membershipUnit)
                    && $membershipUnit->isOperating();
                $canEnd = $actor->can('update', $membershipUnit) && ! $isUnitLead;

                if ($canAssignRoles) {
                    $buttons[] = DataTableHtml::editAction('edit-member-roles', 'Edit roles', [
                        'id' => $row->id,
                        'name' => $row->full_name,
                        'unit-id' => $row->organizational_unit_id,
                        'unit-name' => $row->organizational_unit_name,
                        'role-ids' => implode(',', $row->role_ids),
                    ]);
                }

                if ($canEnd) {
                    $endMembershipIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                        .'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>'
                        .'<circle cx="9" cy="7" r="4"/>'
                        .'<line x1="22" x2="16" y1="11" y2="11"/>'
                        .'</svg>';

                    $buttons[] = DataTableHtml::iconAction(
                        'end-membership',
                        $endMembershipIcon,
                        'End membership',
                        [
                            'id' => $row->id,
                            'name' => $row->full_name,
                            'unit-id' => $row->organizational_unit_id,
                        ],
                        'danger'
                    );
                }

                return $buttons === [] ? '' : DataTableHtml::actions($buttons);
            })
            ->rawColumns(['full_name', 'employee_number', 'roles', 'primary', 'actions'])
            ->only(['full_name', 'employee_number', 'unit', 'roles', 'primary', 'actions'])
            ->toJson();
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(
        Request $request,
        OrganizationalUnit $unit
    ): Response {
        return $this->form($request, $unit);
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        try {
            $unit = $this->units->create(
                $request->validated(),
                $request->user()
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()
            ->route('organization.units.edit', $unit)
            ->with('status', 'Unit created.');
    }

    public function update(
        UnitRequest $request,
        OrganizationalUnit $unit
    ): RedirectResponse {
        try {
            $this->units->update(
                $unit,
                $request->validated(),
                $request->user()
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Unit saved.');
    }

    public function deactivate(
        Request $request,
        OrganizationalUnit $unit
    ): RedirectResponse {
        try {
            $this->units->deactivate($unit, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with(
            'status',
            "\"{$unit->name}\" was deactivated. It no longer gives its members access to anything."
        );
    }

    public function activate(
        Request $request,
        OrganizationalUnit $unit
    ): RedirectResponse {
        try {
            $this->units->activate($unit, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with(
            'status',
            "\"{$unit->name}\" is active again."
        );
    }

    /**
     * Add an employee to a unit and optionally assign individual roles
     * to the employee's linked user account.
     *
     * Individual roles must be active roles granted to this unit.
     * Existing user roles are preserved.
     * Unit-wide role grants remain separate.
     */
    public function addMember(
        Request $request,
        OrganizationalUnit $unit
    ): RedirectResponse {
        abort_unless(! $this->leadScope->hasLeadScope($request->user()), 403);

        $data = $request->validate([
            'employee_profile_id' => [
                'required',
                'integer',
                'exists:employee_profiles,id',
            ],
            'primary' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
        ]);

        $actor = $request->user();

        $employee = EmployeeProfile::query()
            ->with('user')
            ->findOrFail($data['employee_profile_id']);

        // You can only manage people you are allowed to see.
        abort_unless(
            $actor->can('employees.view', $employee),
            403
        );

        $roleIds = array_map('intval', $data['role_ids'] ?? []);

        // Only users with role assignment permission may assign roles
        if (! empty($roleIds)) {
            abort_unless($this->leadScope->canAssignRoles($actor, $unit), 403);
        }

        try {
            $this->units->addMember($unit, $employee, (bool) ($data['primary'] ?? false), $roleIds, $actor);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with(
            'status',
            "{$employee->full_name} was added to \"{$unit->name}\"."
        );
    }

    public function transferMember(
        Request $request,
        OrganizationalUnit $unit,
        OrganizationalMembership $membership,
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($this->leadScope->hasLeadScope($actor), 403);

        $data = $request->validate([
            'role_ids' => ['present', 'array'],
            'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
        ]);
        if ($data['role_ids'] !== []) {
            abort_unless($this->leadScope->canAssignRoles($actor, $unit), 403);
        }

        $employee = $membership->employeeProfile()
            ->with('user')
            ->firstOrFail();

        abort_unless($actor->can('employees.view', $employee), 403);

        try {
            $this->units->moveMemberToChild(
                $unit,
                $membership,
                array_map('intval', $data['role_ids']),
                $actor,
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with(
            'status',
            "{$employee->full_name} was moved from the parent unit to \"{$unit->name}\"."
        );
    }

    public function endMember(
        Request $request,
        OrganizationalUnit $unit,
        OrganizationalMembership $membership
    ): RedirectResponse {
        abort_unless($membership->ended_at === null, 404);

        // Archived employees can still have an open membership that needs ending.
        $employee = $membership->employeeProfile()
            ->withTrashed()
            ->firstOrFail();

        abort_unless(
            $request->user()->can('employees.view', $employee),
            403
        );

        $this->units->endMembership(
            $membership,
            $request->user()
        );

        return back()->with(
            'status',
            'Membership ended. The history is kept.'
        );
    }

    public function updateMemberRoles(
        Request $request,
        OrganizationalUnit $unit,
        OrganizationalMembership $membership
    ): RedirectResponse {
        abort_unless($membership->ended_at === null, 404);
        abort_unless($this->leadScope->canAssignRoles($request->user(), $unit), 403);

        $employee = $membership->employeeProfile()
            ->withTrashed()
            ->with('user')
            ->firstOrFail();

        abort_unless(
            $request->user()->can('employees.view', $employee),
            403
        );

        $data = $request->validate([
            'role_ids' => ['present', 'array'],
            'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
        ]);

        $roleIds = array_map('intval', $data['role_ids']);

        try {
            $this->units->updateMemberRoles($membership, $roleIds, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with(
            'status',
            "Updated roles for {$employee->full_name}."
        );
    }

    private function form(
        Request $request,
        ?OrganizationalUnit $unit
    ): Response {
        $actor = $request->user();
        $isUnitLead = $this->leadScope->hasLeadScope($actor);

        $excluded = $unit === null
            ? []
            : OrganizationalUnit::expandWithDescendants([
                $unit->getKey(),
            ]);
        $visibleUnitIds = $actor->can('organizational_units.update')
            ? null
            : $this->leadScope->visibleUnitIds($actor);
        $parents = collect($this->flatTree())
            ->when(
                $visibleUnitIds !== null,
                fn ($rows) => $rows->whereIn('id', $visibleUnitIds),
            )
            ->reject(fn (array $row) => in_array(
                $row['id'],
                $excluded,
                true
            ) || (
                ! $row['is_active']
                && $row['id'] !== $unit?->parent_id
            ))
            ->map(fn (array $row) => [
                'id' => $row['id'],
                'label' => str_repeat('— ', $row['depth']).$row['name'],
            ])
            ->values()
            ->all();
        $defaultParentId = $unit?->parent_id;

        if ($unit === null && $isUnitLead) {
            $ledUnitIds = $this->leadScope->ledUnitIds($actor);
            $defaultParent = collect($parents)
                ->first(fn (array $parent): bool => in_array($parent['id'], $ledUnitIds, true));
            $defaultParentId = $defaultParent['id'] ?? null;
        }

        $props = [
            'unit' => $unit === null ? null : [
                'id' => $unit->id,
                'name' => $unit->name,
                'code' => $unit->code,
                'type' => $unit->type,
                'parent_id' => $unit->parent_id,
                'is_active' => $unit->is_active,
                'status' => $unit->lifecycleStatus(),
                'starts_on' => $unit->plainDateValue('starts_on'),
                'ends_on' => $unit->plainDateValue('ends_on'),
                'lead_employee_profile_id' => $unit->lead_employee_profile_id,
            ],

            // A unit can never be placed under itself or one of its own sub-units.
            'parents' => $parents,
            'default_parent_id' => $defaultParentId === null ? null : (int) $defaultParentId,

            // Active types, plus the unit's own type even if it was switched off since.
            'types' => OrganizationalUnitType::query()
                ->where(fn ($q) => $q
                    ->where('is_active', true)
                    ->when(
                        $unit !== null,
                        fn ($w) => $w->orWhere('key', $unit->type)
                    ))
                ->orderBy('label')
                ->get()
                ->map(fn (OrganizationalUnitType $type) => [
                    'key' => $type->key,
                    'label' => $type->label,
                ])
                ->all(),

            'lead_options' => $this->leadOptions($actor, $unit),

            'unit_roles' => [],
            'unit_assigned_roles' => [],
            'role_options' => [],

            'members' => [],
            'hidden_members_count' => 0,
            'candidates' => [],
            'parent_members' => [],
            'is_unit_lead' => $isUnitLead,

            'can' => [
                'update' => $unit === null
                    ? $actor->can('create', OrganizationalUnit::class)
                    : $actor->can('update', $unit),

                'deactivate' => $unit !== null
                    && $actor->can('deactivate', $unit),

                'viewRoles' => $unit !== null
                    && (
                        $actor->can('roles.view')
                        || $actor->can('own_roles.view')
                        || $this->leadScope->canAssignRoles($actor, $unit)
                    ),

                'assignRoles' => $unit !== null
                    && $this->leadScope->canAssignRoles($actor, $unit),
                'addMembers' => $unit !== null
                    && $actor->can('update', $unit)
                    && ! $isUnitLead,
                'moveMembers' => $unit !== null
                    && $unit->parent_id !== null
                    && $unit->isOperating()
                    && $actor->can('update', $unit)
                    && $isUnitLead,
            ],
        ];

        if ($unit !== null) {
            $unitMemberships = $unit->memberships()
                ->whereNull('ended_at')
                ->with(['employeeProfile', 'roles:id,name'])
                ->get();
            $memberships = $this->activeMembershipsInVisibleHierarchy($actor, $unit);
            $visibleIds = EmployeeProfile::query()
                ->accessibleBy($actor, 'employees.view')
                ->whereIn(
                    'id',
                    $memberships->pluck('employee_profile_id')
                )
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $visible = $memberships->filter(
                fn (OrganizationalMembership $m) => in_array(
                    (int) $m->employee_profile_id,
                    $visibleIds,
                    true
                )
            );

            $props['members'] = $visible->map(fn (OrganizationalMembership $m) => [
                'id' => $m->id,
                'employee_number' => $m->employeeProfile->employee_number,
                'full_name' => $m->employeeProfile->full_name,
                'unit_name' => $m->organizationalUnit->name,
                'is_primary' => $m->is_primary,
                'roles' => $m->roles->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->all(),
            ])->values()->all();
            $props['hidden_members_count'] = $memberships->count() - $visible->count();
            $props['unit_assigned_roles_by_unit'] = $this->assignableRolesByMembershipUnit($actor, $visible);

            $assignedRoles = $unit->unitRoles()
                ->active()
                ->with('role:id,name,description,organizational_unit_id,data_scope')
                ->get();

            if ($isUnitLead) {
                $assignedRoles = $assignedRoles->filter(fn (OrganizationalUnitRole $grant) => $this->leadScope->canAssignRoles($actor, $unit)
                    && $grant->role !== null
                    && $this->roles->isAssignableToUnit($actor, $grant->role, $unit));
            }

            $props['unit_assigned_roles'] = $assignedRoles
                ->map(fn (OrganizationalUnitRole $grant) => [
                    'id' => $grant->role_id,
                    'name' => $grant->role?->name ?? "Role #{$grant->role_id}",
                    'description' => $grant->role?->description,
                ])
                ->unique('id')
                ->values()
                ->all();

            if ($props['can']['viewRoles']) {
                $props['unit_roles'] = OrganizationalUnitRole::query()
                    ->where('organizational_unit_id', $unit->getKey())
                    ->whereNull('revoked_at')
                    ->with('role:id,name')
                    ->latest('id')
                    ->limit(100)
                    ->get()
                    ->map(fn (OrganizationalUnitRole $grant) => [
                        'id' => $grant->id,
                        'role' => $grant->role?->name,
                        'include_descendants' => $grant->include_descendants,
                        'reason' => $grant->reason,
                        'starts_at' => $grant->starts_at?->toIso8601String(),
                        'expires_at' => $grant->expires_at?->toIso8601String(),
                        'status' => $grant->activityStatus(),
                    ])
                    ->all();
            }

            if ($props['can']['assignRoles'] && $unit->isOperating()) {
                $props['role_options'] = Role::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'description', 'organizational_unit_id', 'data_scope'])
                    ->filter(fn (Role $role) => $this->roles->isAssignableToUnit($actor, $role, $unit))
                    ->map(fn (Role $role) => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'description' => $role->description,
                    ])
                    ->values()
                    ->all();

                /*
                 * Individual Roles list:
                 * only active role grants belonging to this unit,
                 * and only when the related role itself is active.
                 */
                $props['individual_role_options'] = OrganizationalUnitRole::query()
                    ->active()
                    ->where('organizational_unit_id', $unit->getKey())
                    ->whereHas(
                        'role',
                        fn ($query) => $query->where('is_active', true)
                    )
                    ->with('role:id,name,description,organizational_unit_id,data_scope')
                    ->get()
                    ->map(fn (OrganizationalUnitRole $grant) => $grant->role)
                    ->filter()
                    ->filter(fn (Role $role) => $this->roles->isAssignableToUnit($actor, $role, $unit))
                    ->unique('id')
                    ->sortBy('name')
                    ->values()
                    ->map(fn (Role $role) => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'description' => $role->description,
                    ])
                    ->all();
            }

            if ($props['can']['moveMembers'] && $unit->parent_id !== null) {
                $parentMemberships = OrganizationalMembership::query()
                    ->where('organizational_unit_id', $unit->parent_id)
                    ->whereNull('ended_at')
                    ->whereNotIn(
                        'employee_profile_id',
                        $unitMemberships->pluck('employee_profile_id')
                    )
                    ->with('employeeProfile:id,employee_number,full_name,organizational_unit_id')
                    ->orderBy('id')
                    ->limit(500)
                    ->get();
                $visibleParentIds = EmployeeProfile::query()
                    ->accessibleBy($actor, 'employees.view')
                    ->whereIn('id', $parentMemberships->pluck('employee_profile_id'))
                    ->pluck('id')
                    ->all();

                $props['parent_members'] = $parentMemberships
                    ->filter(fn (OrganizationalMembership $membership) => in_array(
                        $membership->employee_profile_id,
                        $visibleParentIds,
                        true
                    ))
                    ->map(fn (OrganizationalMembership $membership) => [
                        'id' => $membership->id,
                        'employee_profile_id' => $membership->employee_profile_id,
                        'full_name' => $membership->employeeProfile->full_name,
                        'employee_number' => $membership->employeeProfile->employee_number,
                        'is_primary' => $membership->is_primary,
                    ])
                    ->values()
                    ->all();
            }

            if ($props['can']['addMembers'] && $unit->is_active) {
                $props['candidates'] = EmployeeProfile::query()
                    ->accessibleBy($actor, 'employees.view')
                    ->whereNotIn(
                        'id',
                        $unitMemberships->pluck('employee_profile_id')
                    )
                    ->orderBy('full_name')
                    ->limit(500)
                    ->get([
                        'id',
                        'employee_number',
                        'full_name',
                        'user_id',
                    ])
                    ->map(fn (EmployeeProfile $e) => [
                        'id' => $e->id,
                        'label' => "{$e->full_name} ({$e->employee_number})",
                        'has_user_account' => $e->user_id !== null,
                    ])
                    ->all();
            }
        }

        return Inertia::render('organization/units/form', $props);
    }

    /**
     * People the actor may pick as lead.
     * The current lead is always included so that saving the form
     * never clears a lead the actor simply cannot see.
     *
     * @return list<array{id: int, label: string, unit_id?: int, is_current?: bool}>
     */
    private function leadOptions(
        User $actor,
        ?OrganizationalUnit $unit
    ): array {
        if ($this->leadScope->hasLeadScope($actor)) {
            $visibleUnitIds = $this->leadScope->visibleUnitIds($actor) ?? [];
            $memberships = OrganizationalMembership::query()
                ->whereIn('organizational_unit_id', $visibleUnitIds)
                ->whereNull('ended_at')
                ->orderBy('organizational_unit_id')
                ->orderBy('employee_profile_id')
                ->limit(500)
                ->get();
            $visibleEmployeeIds = EmployeeProfile::query()
                ->accessibleBy($actor, 'employees.view')
                ->whereIn('id', $memberships->pluck('employee_profile_id'))
                ->pluck('id')
                ->all();
            $memberships->load([
                'employeeProfile:id,employee_number,full_name',
                'organizationalUnit:id,name',
            ]);

            $options = $memberships
                ->filter(fn (OrganizationalMembership $membership) => $membership->employeeProfile !== null
                    && in_array($membership->employee_profile_id, $visibleEmployeeIds, true))
                ->map(fn (OrganizationalMembership $membership) => [
                    'id' => (int) $membership->employee_profile_id,
                    'label' => "{$membership->employeeProfile->full_name} ({$membership->employeeProfile->employee_number}) · {$membership->organizationalUnit->name}",
                    'unit_id' => (int) $membership->organizational_unit_id,
                ])
                ->all();
        } else {
            $options = EmployeeProfile::query()
                ->accessibleBy($actor, 'employees.view')
                ->orderBy('full_name')
                ->limit(500)
                ->get(['id', 'employee_number', 'full_name'])
                ->map(fn (EmployeeProfile $e) => [
                    'id' => $e->id,
                    'label' => "{$e->full_name} ({$e->employee_number})",
                ])
                ->all();
        }

        $currentId = $unit?->lead_employee_profile_id;

        if (
            $currentId !== null
            && ! in_array(
                (int) $currentId,
                array_column($options, 'id'),
                true
            )
        ) {
            $options[] = [
                'id' => (int) $currentId,
                'label' => 'Current lead (not visible to you)',
                'is_current' => true,
            ];
        }

        return $options;
    }

    /**
     * @return EloquentCollection<int, OrganizationalMembership>
     */
    private function activeMembershipsInVisibleHierarchy(
        User $actor,
        OrganizationalUnit $unit
    ): EloquentCollection {
        $unitIds = OrganizationalUnit::expandWithDescendants([(int) $unit->getKey()]);
        $viewableUnitIds = $this->leadScope->viewableUnitIds($actor);

        if ($viewableUnitIds !== null) {
            $unitIds = array_values(array_intersect($unitIds, $viewableUnitIds));
        }

        return OrganizationalMembership::query()
            ->whereIn('organizational_unit_id', $unitIds)
            ->whereNull('ended_at')
            ->with(['employeeProfile', 'organizationalUnit', 'roles:id,name'])
            ->orderBy('organizational_unit_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  EloquentCollection<int, OrganizationalMembership>  $memberships
     * @return array<int, list<array{id: int, name: string, description: ?string}>>
     */
    private function assignableRolesByMembershipUnit(
        User $actor,
        EloquentCollection $memberships
    ): array {
        $units = $memberships
            ->map(fn (OrganizationalMembership $membership) => $membership->organizationalUnit)
            ->filter(fn ($membershipUnit): bool => $membershipUnit instanceof OrganizationalUnit)
            ->keyBy(fn (OrganizationalUnit $membershipUnit): int => (int) $membershipUnit->getKey());

        $assignableUnitIds = $units
            ->filter(fn (OrganizationalUnit $membershipUnit): bool => $membershipUnit->isOperating()
                && $this->leadScope->canAssignRoles($actor, $membershipUnit))
            ->keys()
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($assignableUnitIds === []) {
            return [];
        }

        $rolesByUnit = [];
        $grants = OrganizationalUnitRole::query()
            ->active()
            ->whereIn('organizational_unit_id', $assignableUnitIds)
            ->with('role:id,name,description,organizational_unit_id,data_scope')
            ->get();

        foreach ($grants as $grant) {
            $membershipUnit = $units->get((int) $grant->organizational_unit_id);
            $role = $grant->role;

            if (
                $membershipUnit === null
                || $role === null
                || ! $this->roles->isAssignableToUnit($actor, $role, $membershipUnit)
            ) {
                continue;
            }

            $rolesByUnit[(int) $membershipUnit->getKey()][] = [
                'id' => (int) $role->getKey(),
                'name' => $role->name,
                'description' => $role->description,
            ];
        }

        return $rolesByUnit;
    }

    /**
     * Every unit as a depth-annotated,
     * alphabetically ordered tree (cycle-safe).
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     code: ?string,
     *     type: string,
     *     parent: ?string,
     *     is_active: bool,
     *     status: string,
     *     starts_on: ?string,
     *     ends_on: ?string,
     *     lead_id: ?int,
     *     depth: int
     * }>
     */
    private function flatTree(): array
    {
        $units = OrganizationalUnit::query()
            ->orderBy('name')
            ->get();

        $names = $units->pluck('name', 'id');
        $byParent = $units->groupBy(fn ($u) => $u->parent_id ?? 0);

        $rows = [];
        $seen = [];

        $row = fn ($u, int $depth) => [
            'id' => $u->id,
            'name' => $u->name,
            'code' => $u->code,
            'type' => $u->type,
            'parent' => $u->parent_id === null
                ? null
                : ($names[$u->parent_id] ?? null),
            'is_active' => $u->is_active,
            'status' => $u->lifecycleStatus(),
            'starts_on' => $u->plainDateValue('starts_on'),
            'ends_on' => $u->plainDateValue('ends_on'),
            'lead_id' => $u->lead_employee_profile_id === null
                ? null
                : (int) $u->lead_employee_profile_id,
            'depth' => $depth,
        ];

        $walk = function (
            int $parentId,
            int $depth
        ) use (&$walk, &$rows, &$seen, $byParent, $row): void {
            foreach ($byParent->get($parentId, collect()) as $u) {
                if (isset($seen[$u->id])) {
                    continue;
                }

                $seen[$u->id] = true;
                $rows[] = $row($u, $depth);

                $walk($u->id, $depth + 1);
            }
        };

        $walk(0, 0);

        // Anything whose parent is archived would otherwise vanish from the list.
        foreach ($units as $u) {
            if (! isset($seen[$u->id])) {
                $seen[$u->id] = true;
                $rows[] = $row($u, 0);

                $walk($u->id, 1);
            }
        }

        return $rows;
    }
}
