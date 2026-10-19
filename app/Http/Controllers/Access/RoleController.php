<?php

namespace App\Http\Controllers\Access;

use App\Authorization\DataScope;
use App\Authorization\PermissionDefinition;
use App\Authorization\PermissionRegistry;
use App\Http\Requests\Access\StoreRoleRequest;
use App\Http\Requests\Access\SyncRolePermissionsRequest;
use App\Http\Requests\Access\UpdateRoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class RoleController extends AccessController
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly PermissionRegistry $registry,
    ) {}

    public function index(Request $request): Response
    {
        $userCounts = DB::table(config('permission.table_names.model_has_roles', 'model_has_roles'))
            ->where('model_type', (new User)->getMorphClass())
            ->selectRaw('role_id, count(*) as total')
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        $actor = $request->user();

        return Inertia::render('access/roles/index', [
            'roles' => Role::query()->withCount('permissions')->orderBy('name')->get()->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'data_scope_label' => $role->data_scope->label(),
                'is_active' => $role->is_active,
                'permissions_count' => $role->permissions_count,
                'users_count' => (int) ($userCounts[$role->id] ?? 0),
            ])->all(),
            'can' => [
                'create' => $actor->can('create', Role::class),
                'update' => $actor->can('roles.update'),
            ],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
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
            $this->roles->syncPermissions($role, $request->validated('permissions') ?? [], $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Permissions saved.');
    }

    public function duplicate(Request $request, Role $role): RedirectResponse
    {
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

    private function form(?Role $role): Response
    {
        $actor = request()->user();

        return Inertia::render('access/roles/form', [
            'role' => $role === null ? null : [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'data_scope' => $role->data_scope->value,
                'is_active' => $role->is_active,
            ],
            'scopes' => array_map(
                fn (DataScope $scope) => ['value' => $scope->value, 'label' => $scope->label()],
                DataScope::cases(),
            ),
            'modules' => $role === null ? [] : $this->modules(),
            'granted' => $role === null ? [] : $role->permissions()->pluck('name')->all(),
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
    private function modules(): array
    {
        return collect($this->registry->all())
            ->groupBy('module')
            ->map(fn ($definitions, string $module) => [
                'module' => $module,
                'label' => Str::headline($module),
                'permissions' => $definitions->map(fn (PermissionDefinition $d) => [
                    'name' => $d->name,
                    'label' => Str::headline($d->action),
                    'description' => $d->description,
                    'critical' => $d->critical,
                    'sensitive' => $d->sensitive,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
