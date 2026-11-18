<?php

namespace App\Http\Controllers;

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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class OrganizationalUnitController extends AccessController
{
    public function __construct(
        private readonly OrganizationalUnitService $units,
        private readonly RoleService $roles
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        return Inertia::render('organization/units/index', [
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
                'update' => $actor->can('organizational_units.update'),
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
        $canEdit = $actor->can('organizational_units.update');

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

            ->editColumn(
                'status',
                fn ($unit) => DataTableHtml::badge(
                    ucfirst($unit->status),
                    $tone($unit->status)
                )
            )

            /*
             * Individual action icons instead of the three-dot menu.
             *
             * Each icon has its own tooltip.
             * Permissions determine which icons are visible.
             */
            ->addColumn('actions', function ($unit) use ($canEdit, $canDeactivate) {
                return DataTableHtml::unitActions(
                    [
                        'id' => $unit->id,
                        'name' => $unit->name,
                    ],
                    $canEdit,
                    $canDeactivate,
                    (bool) $unit->is_active
                );
            })

            ->rawColumns([
                'name',
                'code',
                'type_label',
                'status',
                'actions',
            ])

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

        $canEnd = $actor->can('update', $unit);

        $memberships = $unit->memberships()
            ->whereNull('ended_at')
            ->with('employeeProfile')
            ->get();

        $visibleIds = EmployeeProfile::query()
            ->accessibleBy($actor, 'employees.view')
            ->whereIn('id', $memberships->pluck('employee_profile_id'))
            ->pluck('id')
            ->all();

        $rows = $memberships
            ->filter(fn (OrganizationalMembership $m) => in_array(
                $m->employee_profile_id,
                $visibleIds,
                true
            ))
            ->map(fn (OrganizationalMembership $m) => (object) [
                'id' => $m->id,
                'full_name' => $m->employeeProfile->full_name,
                'employee_number' => $m->employeeProfile->employee_number,
                'is_primary' => (bool) $m->is_primary,
            ])
            ->values();

        return DataTables::collection($rows)

            ->editColumn(
                'full_name',
                fn ($row) => DataTableHtml::person($row->full_name)
            )

            ->editColumn(
                'employee_number',
                fn ($row) => '<span class="font-mono text-xs text-muted-foreground">'
                    .e($row->employee_number)
                    .'</span>'
            )

            ->addColumn(
                'primary',
                fn ($row) => $row->is_primary
                    ? DataTableHtml::badge('Primary', 'green')
                    : '<span class="text-muted-foreground">No</span>'
            )

            ->addColumn(
                'actions',
                fn ($row) => $canEnd
                    ? DataTableHtml::actions([
                        DataTableHtml::action(
                            'end-membership',
                            'End membership',
                            [
                                'id' => $row->id,
                                'name' => $row->full_name,
                            ],
                            'danger'
                        ),
                    ])
                    : ''
            )

            ->rawColumns([
                'full_name',
                'employee_number',
                'primary',
                'actions',
            ])

            ->only([
                'full_name',
                'employee_number',
                'primary',
                'actions',
            ])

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
        $data = $request->validate([
            'employee_profile_id' => [
                'required',
                'integer',
                'exists:employee_profiles,id',
            ],
            'primary' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => [
                'integer',
                'distinct',
                'exists:roles,id',
            ],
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

        $selectedRoleIds = array_map(
            'intval',
            $data['role_ids'] ?? []
        );

        $selectedRoles = collect();
        $targetUser = null;

        if ($selectedRoleIds !== []) {
            $targetUser = $employee->user;

            if ($targetUser === null) {
                throw ValidationException::withMessages([
                    'role_ids' => 'This employee does not have a linked user account, so individual roles cannot be assigned.',
                ]);
            }

            // Check permission to assign roles to this user.
            abort_unless(
                $actor->can('assignRoles', $targetUser),
                403
            );

            // Individual roles can only come from active grants
            // belonging to this organizational unit.
            if (! $unit->isOperating()) {
                throw ValidationException::withMessages([
                    'role_ids' => 'Individual roles can only be assigned from an active organizational unit.',
                ]);
            }

            $grantedRoleIds = OrganizationalUnitRole::query()
                ->active()
                ->where('organizational_unit_id', $unit->getKey())
                ->whereIn('role_id', $selectedRoleIds)
                ->whereHas(
                    'role',
                    fn ($query) => $query->where('is_active', true)
                )
                ->pluck('role_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            // Reject roles that are not actively granted to this unit.
            if (
                $grantedRoleIds->count()
                !== count(array_unique($selectedRoleIds))
            ) {
                throw ValidationException::withMessages([
                    'role_ids' => 'One or more selected roles are not currently granted to this organizational unit.',
                ]);
            }

            $selectedRolesById = Role::query()
                ->whereIn('id', $grantedRoleIds)
                ->where('is_active', true)
                ->get()
                ->keyBy(fn (Role $role) => (int) $role->getKey());

            if ($selectedRolesById->count() !== $grantedRoleIds->count()) {
                throw ValidationException::withMessages([
                    'role_ids' => 'One or more selected roles are no longer available.',
                ]);
            }

            $selectedRoles = collect($selectedRoleIds)
                ->map(fn (int $roleId) => $selectedRolesById->get($roleId))
                ->filter()
                ->values();
        }

        try {
            DB::transaction(function () use (
                $unit,
                $employee,
                $data,
                $actor,
                $targetUser,
                $selectedRoles
            ): void {
                // Add the employee to the organizational unit.
                $this->units->addMember(
                    $unit,
                    $employee,
                    (bool) ($data['primary'] ?? false),
                    $actor
                );

                if ($targetUser !== null && $selectedRoles->isNotEmpty()) {
                    // Load all existing roles so they are not removed.
                    $rolesToKeep = $targetUser->roles()
                        ->get()
                        ->keyBy(fn (Role $role) => (int) $role->getKey());

                    // Add the newly selected roles.
                    foreach ($selectedRoles as $role) {
                        $rolesToKeep->put(
                            (int) $role->getKey(),
                            $role
                        );
                    }

                    // Save the complete role list once.
                    $this->roles->assignRoles(
                        $targetUser,
                        $rolesToKeep->values()->all(),
                        $actor
                    );
                }
            });
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with(
            'status',
            "{$employee->full_name} was added to \"{$unit->name}\"."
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

    private function form(
        Request $request,
        ?OrganizationalUnit $unit
    ): Response {
        $actor = $request->user();

        $excluded = $unit === null
            ? []
            : OrganizationalUnit::expandWithDescendants([
                $unit->getKey(),
            ]);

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
            'parents' => collect($this->flatTree())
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
                ->all(),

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

            // All active roles. Kept for the separate unit-wide Give Role dialog.
            'role_options' => [],

            // Only roles actively granted to this unit.
            // Used by the Individual Roles picker in Add Person.
            'individual_role_options' => [],

            'members' => [],
            'hidden_members_count' => 0,
            'candidates' => [],

            'can' => [
                'update' => $unit === null
                    ? $actor->can('create', OrganizationalUnit::class)
                    : $actor->can('update', $unit),

                'deactivate' => $unit !== null
                    && $actor->can('deactivate', $unit),

                'viewRoles' => $unit !== null
                    && (
                        $actor->can('roles.view')
                        || $actor->can('roles.assign')
                    ),

                'assignRoles' => $unit !== null
                    && $actor->can('roles.assign'),
            ],
        ];

        if ($unit !== null) {
            $memberships = $unit->memberships()
                ->whereNull('ended_at')
                ->with('employeeProfile')
                ->get();

            $visibleIds = EmployeeProfile::query()
                ->accessibleBy($actor, 'employees.view')
                ->whereIn(
                    'id',
                    $memberships->pluck('employee_profile_id')
                )
                ->pluck('id')
                ->all();

            $visible = $memberships->filter(
                fn (OrganizationalMembership $m) => in_array(
                    $m->employee_profile_id,
                    $visibleIds,
                    true
                )
            );

            $props['members'] = $visible
                ->map(fn (OrganizationalMembership $m) => [
                    'id' => $m->id,
                    'employee_number' => $m->employeeProfile->employee_number,
                    'full_name' => $m->employeeProfile->full_name,
                    'is_primary' => $m->is_primary,
                ])
                ->values()
                ->all();

            $props['hidden_members_count'] =
                $memberships->count() - $visible->count();

            if ($props['can']['viewRoles']) {
                $props['unit_roles'] = OrganizationalUnitRole::query()
                    ->where('organizational_unit_id', $unit->getKey())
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
                /*
                 * Keep this global list unchanged.
                 * It is used by the separate unit-wide Give Role dialog.
                 */
                $props['role_options'] = Role::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'description'])
                    ->map(fn (Role $role) => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'description' => $role->description,
                    ])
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
                    ->with('role:id,name,description')
                    ->get()
                    ->map(fn (OrganizationalUnitRole $grant) => $grant->role)
                    ->filter()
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

            if ($props['can']['update'] && $unit->is_active) {
                $props['candidates'] = EmployeeProfile::query()
                    ->accessibleBy($actor, 'employees.view')
                    ->whereNotIn(
                        'id',
                        $memberships->pluck('employee_profile_id')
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
     * @return list<array{id: int, label: string}>
     */
    private function leadOptions(
        User $actor,
        ?OrganizationalUnit $unit
    ): array {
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
            ];
        }

        return $options;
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
