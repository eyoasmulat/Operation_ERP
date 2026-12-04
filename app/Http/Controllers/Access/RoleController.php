<?php

namespace App\Http\Controllers\Access;

use App\Authorization\AccessResolver;
use App\Authorization\DataScope;
use App\Authorization\PermissionDefinition;
use App\Authorization\PermissionRegistry;
use App\Authorization\ScopeCeiling;
use App\Authorization\UnitLeadScope;
use App\Http\Requests\Access\StoreRoleRequest;
use App\Http\Requests\Access\SyncRolePermissionsRequest;
use App\Http\Requests\Access\UpdateRoleRequest;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\RoleService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class RoleController extends AccessController
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly PermissionRegistry $registry,
        private readonly UnitLeadScope $leadScope,
        private readonly AccessResolver $access,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        // The table loads its rows from data() (Yajra, server-side).
        return Inertia::render('access/roles/index', [
            'can' => [
                'create' => $actor->can('create', Role::class),
                'update' => $actor->can('roles.update'),
            ],
        ]);
    }

    /** Server-side rows for the roles table. Authorized by the same route rule as index(). */
    public function data(Request $request): JsonResponse
    {
        $actor = $request->user();
        $canCreate = $actor->can('create', Role::class);
        $assignments = config('permission.table_names.model_has_roles', 'model_has_roles');
        $rolesTable = (new Role)->getTable();

        // withCount() first: it adds roles.* itself only while nothing else is selected.
        $roles = Role::query()
            ->with('organizationalUnit:id,name')
            ->withCount('permissions')
            ->addSelect(['users_count' => DB::table($assignments)
                ->selectRaw('count(*)')
                ->whereColumn("{$assignments}.role_id", "{$rolesTable}.id")
                ->where("{$assignments}.model_type", (new User)->getMorphClass())]);
        $visibleUnitIds = $actor->can('roles.view')
            ? null
            : $this->leadScope->visibleUnitIds($actor);

        if ($visibleUnitIds !== null) {
            $roles->whereIn('organizational_unit_id', $visibleUnitIds);
        }

        return DataTables::eloquent($roles)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $like = '%'.Str::lower($keyword).'%';
                    $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(description) LIKE ?', [$like]));
                }
            }, true)
            ->editColumn('name', fn (Role $role) => '<div class="font-semibold text-foreground">'.e($role->name).'</div>'
                .($role->description ? '<div class="text-xs text-muted-foreground">'.e($role->description).'</div>' : ''))
            ->addColumn('data_scope_label', fn (Role $role) => $role->data_scope->label())
            ->addColumn('owner_unit_label', fn (Role $role) => $role->organizationalUnit?->name ?? 'Global role')
            ->addColumn('status', fn (Role $role) => DataTableHtml::badge($role->is_active ? 'active' : 'inactive', $role->is_active ? 'green' : 'slate'))
            ->addColumn('actions', function (Role $role) use ($actor, $canCreate): string {
                $buttons = [];
                $canUpdate = $actor->can('update', $role);
                $canDuplicate = $canCreate && $actor->can('view', $role);

                if ($canUpdate) {
                    $buttons[] = DataTableHtml::editLink('/access/roles/'.$role->id.'/edit', 'Edit role');
                }

                if ($canDuplicate) {
                    $buttons[] = DataTableHtml::duplicateAction([
                        'id' => $role->id,
                        'name' => $role->name,
                    ], 'Duplicate role');
                }

                if ($canUpdate) {
                    if ($role->is_active) {
                        $buttons[] = DataTableHtml::deactivateAction([
                            'id' => $role->id,
                            'name' => $role->name,
                        ], 'Deactivate role');
                    } else {
                        $buttons[] = DataTableHtml::activateAction([
                            'id' => $role->id,
                            'name' => $role->name,
                        ], 'Activate role');
                    }
                }

                return DataTableHtml::actions($buttons);
            })
            // The name cell shows name + description, so search both (case-insensitive on any database).
            ->filterColumn('name', fn ($query, string $keyword) => $query->where(function ($q) use ($keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $q->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(description) LIKE ?', [$like]);
            }))
            ->orderColumn('data_scope_label', 'data_scope $1')
            ->orderColumn('permissions_count', 'permissions_count $1')
            ->orderColumn('users_count', 'users_count $1')
            ->orderColumn('status', 'is_active $1')
            ->rawColumns(['name', 'status', 'actions']) // only these are HTML; everything else is escaped by Yajra
            // Explicit allow-list of fields: never the whole model.
            ->only(['name', 'owner_unit_label', 'data_scope_label', 'permissions_count', 'users_count', 'status', 'actions'])
            ->toJson();
    }

    public function create(Request $request): Response
    {
        return $this->form(null, $request->integer('unit_id') ?: null);
    }

    public function edit(Role $role): Response
    {
        return $this->form($role);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        try {
            $role = $this->roles->create($request->validated(), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('access.roles.edit', $role)->with('status', 'Role created. Now choose its permissions.');
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $data = $request->validated();

        // Widening a role's reach is a privilege escalation, so it needs the same
        // permission as changing what the role can do.
        if ($data['data_scope'] !== $role->data_scope->value) {
            abort_unless($request->user()->can('managePermissions', $role), 403);
        }

        try {
            $this->roles->update($role, $data, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Role saved.');
    }

    public function permissions(SyncRolePermissionsRequest $request, Role $role): RedirectResponse
    {
        try {
            $this->roles->syncPermissions(
                $role,
                $request->validated('permissions') ?? [],
                $request->scopes(),
                $request->user(),
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Permissions saved.');
    }

    public function duplicate(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()->can('view', $role), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->where('guard_name', config('auth.defaults.guard', 'web'))],
        ]);

        try {
            $copy = $this->roles->duplicate($role, $data['name'], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return redirect()->route('access.roles.edit', $copy)->with('status', 'Role duplicated.');
    }

    public function activate(Request $request, Role $role): RedirectResponse
    {
        $this->roles->activate($role, $request->user());

        return back()->with('status', "Role \"{$role->name}\" is active again.");
    }

    public function deactivate(Request $request, Role $role): RedirectResponse
    {
        try {
            $this->roles->deactivate($role, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', "Role \"{$role->name}\" was deactivated. Its permissions no longer apply to anyone.");
    }

    private function form(?Role $role, ?int $unitId = null): Response
    {
        $actor = request()->user();
        $modules = $role === null ? [] : $this->modules($actor);
        $availablePermissionNames = collect($modules)
            ->flatMap(fn (array $module) => collect($module['permissions'])->pluck('name'))
            ->all();
        $allGranted = $role === null ? [] : array_values(array_intersect(
            $role->permissions()->pluck('name')->all(),
            $this->registry->names(),
        ));
        $granted = $actor !== null
            && $this->leadScope->hasLeadScope($actor)
            && ! $actor->can('roles.manage_permissions')
            && ! $actor->can('roles.create')
            ? array_values(array_intersect($allGranted, $availablePermissionNames))
            : $allGranted;
        $visibleUnitIds = $actor?->can('roles.create')
            ? null
            : $this->leadScope->visibleUnitIds($actor);
        $ownerUnits = $visibleUnitIds === null
            ? []
            : OrganizationalUnit::query()
                ->whereIn('id', $visibleUnitIds)
                ->operating()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (OrganizationalUnit $unit) => ['id' => $unit->id, 'name' => $unit->name])
                ->all();
        $selectedUnitId = $role?->organizational_unit_id ?? $unitId;

        if (
            $selectedUnitId !== null
            && $visibleUnitIds !== null
            && ! in_array((int) $selectedUnitId, $visibleUnitIds, true)
        ) {
            $selectedUnitId = null;
        }

        return Inertia::render('access/roles/form', [
            'role' => $role === null ? null : [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'data_scope' => $role->data_scope->value,
                'is_active' => $role->is_active,
                'organizational_unit_id' => $role->organizational_unit_id,
            ],
            'owner_units' => $ownerUnits,
            'role_scope_required' => $actor !== null && $this->leadScope->hasLeadScope($actor),
            'selected_unit_id' => $selectedUnitId,
            'scopes' => array_map(
                fn (DataScope $scope) => [
                    'value' => $scope->value,
                    'label' => $scope->label(),
                    'phrase' => $scope->organizationPhrase(),
                    'rank' => ScopeCeiling::rank($scope),
                ],
                DataScope::cases(),
            ),
            'modules' => $modules,
            'granted' => $granted,
            'restricted_permissions' => array_values(array_diff($allGranted, $granted)),
            'permission_scopes' => $role === null ? (object) [] : (object) array_map(
                fn (DataScope $scope) => $scope->value,
                $this->roles->currentScopes($role),
            ),
            'can' => [
                'update' => $role === null ? $actor->can('create', Role::class) : $actor->can('update', $role),
                'managePermissions' => $role !== null && $actor->can('managePermissions', $role),
            ],
        ]);
    }

    /**
     * The permission matrix, grouped by module, built from the code registry.
     *
     * @return list<array<string, mixed>>
     */
    private function modules(User $actor): array
    {
        return collect($this->registry->all())
            ->groupBy('module')
            ->map(function ($definitions, string $module) use ($actor): array {
                $ceiling = ScopeCeiling::forModule($module);
                $scoped = in_array($module, ScopeCeiling::scopedModules(), true);
                $hasLeadScope = $this->leadScope->hasLeadScope($actor)
                    && ! $actor->can('roles.create')
                    && ! $actor->can('roles.manage_permissions');

                return [
                    'module' => $module,
                    'label' => Str::headline($module),
                    'scoped' => $scoped,
                    'view_permission' => $ceiling['view'] ?? null,
                    'permissions' => $definitions
                        ->map(function (PermissionDefinition $definition) use ($actor, $hasLeadScope, $module, $ceiling): ?array {
                            $maxScope = $hasLeadScope
                                ? (
                                    ScopeCeiling::isScoped($definition->name)
                                        ? $this->access->effectiveScope($actor, $definition->name)
                                        : null
                                )
                                : DataScope::All;

                            if ($maxScope === null) {
                                return null;
                            }

                            return [
                                'name' => $definition->name,
                                'label' => $definition->label !== ''
                                    ? $definition->label
                                    : Str::headline($definition->action).' '.Str::lower(Str::headline($module)),
                                'description' => $definition->description,
                                'critical' => $definition->critical,
                                'sensitive' => $definition->sensitive,
                                'strict' => $ceiling !== null && in_array($definition->name, $ceiling['strict'], true),
                                'max_scope' => $maxScope->value,
                                'max_scope_rank' => ScopeCeiling::rank($maxScope),
                            ];
                        })
                        ->filter()
                        ->values()
                        ->all(),
                ];
            })
            ->filter(fn (array $module) => $module['permissions'] !== [])
            ->values()
            ->all();
    }
}
