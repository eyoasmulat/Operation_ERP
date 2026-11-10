<?php

namespace App\Http\Controllers\Access;

use App\Authorization\PermissionRegistry;
use App\Http\Requests\Access\AssignUserRolesRequest;
use App\Http\Requests\Access\StoreGrantRequest;
use App\Models\OrganizationalUnit;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermissionGrant;
use App\Services\Access\AccessGrantService;
use App\Services\Access\RoleService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class UserAccessController extends AccessController
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly AccessGrantService $grants,
        private readonly PermissionRegistry $registry,
    ) {}

    public function index(): Response
    {
        // The table loads its rows from data() (Yajra, server-side).
        return Inertia::render('access/users/index');
    }

    /** Server-side rows for the people table. Authorized by the same route rule as index(). */
    public function data(Request $request): JsonResponse
    {
        return DataTables::eloquent(User::query()->with('roles'))
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                // Full DataTables requests send columns and route search via filterColumn(). Simple requests omit columns; apply here to avoid double-searching.
                if ($keyword && ! $request->has('columns')) {
                    $like = '%'.mb_strtolower($keyword).'%';
                    $query->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like]));
                }
            }, true)
            ->editColumn('name', fn (User $user) => DataTableHtml::person($user->name))
            ->addColumn('status', fn (User $user) => DataTableHtml::badge($user->accountStatus(), $this->statusTone($user->accountStatus())))
            ->addColumn('roles', fn (User $user) => $this->roleBadges($user))
            ->addColumn('actions', fn (User $user) => DataTableHtml::actions([
                DataTableHtml::keyLink('/access/users/'.$user->id, 'Manage access'),
            ]))
            ->rawColumns(['name', 'status', 'roles', 'actions'])
            // Explicit allow-list of fields: never the whole model.
            ->only(['name', 'email', 'status', 'roles', 'actions'])
            ->toJson();
    }

    private function statusTone(string $status): string
    {
        return match ($status) {
            'active' => 'green',
            'scheduled', 'pending' => 'amber',
            default => 'slate',
        };
    }

    private function roleBadges(User $user): string
    {
        if ($user->roles->isEmpty()) {
            return '<span class="text-muted-foreground">none</span>';
        }

        $badges = $user->roles->map(fn (Role $role) => DataTableHtml::badge(
            $role->name.($role->is_active ? '' : ' (inactive)'),
            $role->is_active ? 'indigo' : 'slate',
        ))->implode('');

        return '<div class="flex flex-wrap gap-1">'.$badges.'</div>';
    }

    public function show(Request $request, User $user): Response
    {
        $actor = $request->user();
        $assigned = $user->roles()->pluck('roles.id')->all();
        $canViewGrants = $actor->can('access_grants.view') || $actor->can('access_grants.manage');
        $units = OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $unitNames = $units->pluck('name', 'id');

        return Inertia::render('access/users/show', [
            'subject' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->accountStatus(),
            ],
            // Active roles, plus any inactive role the person still holds (so it can be removed).
            'roles' => Role::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $assigned))
                ->orderBy('name')
                ->get()
                ->map(fn (Role $role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'description' => $role->description,
                    'data_scope_label' => $role->data_scope->label(),
                    'is_active' => $role->is_active,
                ])->all(),
            'assigned_role_ids' => array_map('intval', $assigned),
            'grants' => $canViewGrants
                ? UserPermissionGrant::query()
                    ->where('user_id', $user->getKey())
                    ->with('permission:id,name')
                    ->latest('id')
                    ->limit(100)
                    ->get()
                    ->map(fn (UserPermissionGrant $grant) => [
                        'id' => $grant->id,
                        'permission' => $grant->permission->name,
                        'effect' => $grant->effect,
                        'scope' => $grant->scope_type === null ? null : ($unitNames[$grant->scope_id] ?? "{$grant->scope_type} #{$grant->scope_id}"),
                        'reason' => $grant->reason,
                        'starts_at' => $grant->starts_at?->toIso8601String(),
                        'expires_at' => $grant->expires_at?->toIso8601String(),
                        'status' => $grant->activityStatus(),
                    ])->all()
                : [],
            'units' => $units->map(fn ($unit) => ['id' => $unit->id, 'name' => $unit->name])->all(),
            'permission_options' => collect($this->registry->all())->map(fn ($d) => [
                'name' => $d->name,
                'module' => Str::headline($d->module),
                'critical' => $d->critical,
                'sensitive' => $d->sensitive,
            ])->values()->all(),
            'can' => [
                'assignRoles' => $actor->can('assignRoles', $user),
                'viewGrants' => $canViewGrants,
                'manageGrants' => $actor->can('manageGrants', $user),
            ],
        ]);
    }

    public function updateRoles(AssignUserRolesRequest $request, User $user): RedirectResponse
    {
        $roles = Role::query()->whereIn('id', $request->validated('role_ids') ?? [])->get()->all();

        try {
            $this->roles->assignRoles($user, $roles, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Roles saved.');
    }

    public function storeGrant(StoreGrantRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $scope = isset($data['scope_type'], $data['scope_id'])
            ? ['type' => $data['scope_type'], 'id' => (int) $data['scope_id']]
            : null;

        $arguments = [
            $user,
            $data['permission'],
            $data['reason'],
            $this->toCarbon($data['expires_at'] ?? null),
            $scope,
            $this->toCarbon($data['starts_at'] ?? null),
            $request->user(),
        ];

        try {
            $data['effect'] === UserPermissionGrant::DENY
                ? $this->grants->deny(...$arguments)
                : $this->grants->grant(...$arguments);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', $data['effect'] === UserPermissionGrant::DENY ? 'Denial added.' : 'Permission granted.');
    }

    public function revokeGrant(Request $request, UserPermissionGrant $grant): RedirectResponse
    {
        if ($grant->revoked_at !== null) {
            return back()->with('status', 'That entry was already revoked.');
        }

        try {
            $this->grants->revoke($grant, $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Entry revoked.');
    }
}
