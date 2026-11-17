<?php

namespace App\Authorization;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitAccessGrant;
use App\Models\OrganizationalUnitRole;
use App\Models\Permission;
use App\Models\ResourceShare;
use App\Models\User;
use App\Models\UserPermissionGrant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AccessResolver
{
    private const TTL = 5;

    /** @var array<string, list<string>> */
    private const IMPLIES = [
        'leave.manage_types' => ['leave.manage_settings'],
        'attendance.manage_schedules' => ['attendance.manage_settings'],
        'tickets.manage_types' => ['tickets.manage_settings'],
    ];

    /** @var array<int|string, array<string, mixed>> */
    private array $profiles = [];

    /** @var array<int|string, list<int>> */
    private array $memberUnits = [];

    /** @var list<MandatoryRestriction> */
    private array $restrictions = [];

    /** @var array<string, int>|null */
    private ?array $permissionIds = null;

    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly ScopeRegistry $scopes,
    ) {}

    public function addRestriction(MandatoryRestriction $restriction): void
    {
        $this->restrictions[] = $restriction;
    }

    public function flush(): void
    {
        $this->profiles = [];
        $this->memberUnits = [];
        $this->permissionIds = null;
    }

    public function allows(User $user, string $permission, ?Model $record = null): bool
    {
        if ($record === null) {
            return $this->capable($user, $permission);
        }

        return $this->reach($user, $permission)->covers($record);
    }

    public function capable(User $user, string $permission, bool $includeImplied = true): bool
    {
        if ($this->restrictionReason($user, $permission) !== null) {
            return false;
        }

        $profile = $this->profile($user);

        foreach ($profile['deny'][$permission] ?? [] as $denial) {
            if ($denial['type'] === null) {
                return false;
            }
        }

        if (
            isset($profile['roleScopes'][$permission])
            || isset($profile['allow'][$permission])
            || ($includeImplied && isset($profile['implied'][$permission]))
        ) {
            return true;
        }

        if (isset(self::IMPLIES[$permission])) {
            foreach (self::IMPLIES[$permission] as $parentPermission) {
                if ($this->capable($user, $parentPermission, $includeImplied)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function reach(User $user, string $permission): Reach
    {
        if (($reason = $this->restrictionReason($user, $permission)) !== null) {
            return Reach::denied($reason);
        }

        $profile = $this->profile($user);

        // 2. Explicit denials
        $excludedUnits = [];
        $excludedScopes = [];

        foreach ($profile['deny'][$permission] ?? [] as $denial) {
            if ($denial['type'] === null) {
                return Reach::denied('explicit denial');
            }

            if ($denial['type'] === ScopeRegistry::ORGANIZATIONAL_UNIT) {
                $excludedUnits = [...$excludedUnits, ...OrganizationalUnit::expandWithDescendants([(int) $denial['id']])];
            } else {
                $excludedScopes[$denial['type']][] = (int) $denial['id'];
            }
        }

        // 3. Allows
        $capable = false;
        $unrestricted = false;
        $own = false;
        $unitIds = [];
        $scopeIds = [];

        foreach ($profile['roleScopes'][$permission] ?? [] as $dataScope) {
            $capable = true;

            switch ($dataScope) {
                case DataScope::All:
                    $unrestricted = true;
                    break;
                case DataScope::Own:
                    $own = true;
                    break;
                case DataScope::Unit:
                    $unitIds = [...$unitIds, ...$this->memberUnitIds($user)];
                    break;
                case DataScope::UnitTree:
                    $unitIds = [...$unitIds, ...OrganizationalUnit::expandWithDescendants($this->memberUnitIds($user))];
                    break;
            }
        }

        foreach ($profile['allow'][$permission] ?? [] as $grant) {
            $capable = true;

            if ($grant['type'] === null) {
                $unrestricted = true;
            } elseif ($grant['type'] === ScopeRegistry::ORGANIZATIONAL_UNIT) {
                $unitIds = [...$unitIds, ...OrganizationalUnit::expandWithDescendants([(int) $grant['id']])];
            } else {
                $scopeIds[$grant['type']][] = (int) $grant['id'];
            }
        }

        foreach ($profile['implied'][$permission] ?? [] as $type) {
            $capable = true;
            $scopeIds[$type] = [...($scopeIds[$type] ?? []), ...($profile['scopeIds'][$type] ?? [])];
        }

        // Baseline rights (config/authorization.php): every active account reaches its OWN
        // record. This is record-level only: it does not make the user "capable" of the
        // permission, so lists, menus and routes that need the permission stay closed.
        // It sits after the explicit denials above, so a denial still removes it.
        if ($this->isBaseline($permission)) {
            $own = true;
        }

        if (! $capable && isset(self::IMPLIES[$permission])) {
            foreach (self::IMPLIES[$permission] as $parentPermission) {
                $parentReach = $this->reach($user, $parentPermission);
                if ($parentReach->capable && ! $parentReach->isDenied()) {
                    return $parentReach;
                }
            }
        }

        $definition = $this->registry->get($permission);
        $boundary = $definition !== null && ($definition->critical || $definition->sensitive);
        $shared = [];

        if (! $boundary) {
            if ($capable) {
                $unitIds = [...$unitIds, ...$this->crossUnitTargets($user, $permission)];
            }

            $shared = $this->sharedKeys($user, $permission);
        }

        return new Reach(
            capable: $capable,
            unrestricted: $unrestricted,
            ownerUserId: $own ? (int) $user->getKey() : null,
            unitIds: array_values(array_unique($unitIds)),
            scopeIds: array_map(fn (array $ids) => array_values(array_unique($ids)), $scopeIds),
            excludedUnitIds: array_values(array_unique($excludedUnits)),
            excludedScopeIds: array_map(fn (array $ids) => array_values(array_unique($ids)), $excludedScopes),
            sharedKeys: $shared,
        );
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        return $this->reach($user, $permission)->constrain($query);
    }

    /**
     * Names of every registered permission the user holds. For hiding menu items
     * in the UI only; the server always re-checks.
     *
     * @return list<string>
     */
    public function grantedPermissionNames(User $user): array
    {
        return array_values(array_filter(
            $this->registry->names(),
            fn (string $name) => $this->capable($user, $name, includeImplied: true),
        ));
    }

    private function restrictionReason(User $user, string $permission): ?string
    {
        foreach ($this->restrictions as $restriction) {
            if (($reason = $restriction->denialReason($user, $permission)) !== null) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(User $user): array
    {
        $id = spl_object_id($user);
        $now = now()->getTimestamp();
        $existing = $this->profiles[$id] ?? null;

        if ($existing === null || $now < $existing['built_at'] || $now - $existing['built_at'] >= self::TTL) {
            unset($this->memberUnits[$id]);
            $this->profiles[$id] = $this->buildProfile($user) + ['built_at' => $now];
        }

        return $this->profiles[$id];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildProfile(User $user): array
    {
        $tables = [
            'roles' => 'roles',
            'permissions' => 'permissions',
            'model_has_roles' => 'model_has_roles',
            'role_has_permissions' => 'role_has_permissions',
            ...(array) config('permission.table_names', []),
        ];
        $morphKey = config('permission.column_names.model_morph_key', 'model_id');

        $rows = DB::table("{$tables['role_has_permissions']} as rhp")
            ->join("{$tables['roles']} as r", 'r.id', '=', 'rhp.role_id')
            ->join("{$tables['permissions']} as p", 'p.id', '=', 'rhp.permission_id')
            ->join("{$tables['model_has_roles']} as mhr", 'mhr.role_id', '=', 'r.id')
            ->leftJoin('role_permission_scopes as rps', function ($join): void {
                $join->on('rps.role_id', '=', 'r.id')->on('rps.permission_id', '=', 'p.id');
            })
            ->where('mhr.model_type', $user->getMorphClass())
            ->where("mhr.{$morphKey}", $user->getKey())
            ->where('r.is_active', true)
            ->get(['p.name as permission', DB::raw('COALESCE(rps.data_scope, r.data_scope) as data_scope')]);

        // Roles that came with the user's organizational unit(s) work exactly like roles
        // assigned to the user directly.
        $rows = $rows->concat($this->unitRoleRows($user, $tables));

        $roleScopes = [];

        foreach ($rows as $row) {
            $roleScopes[$row->permission][] = DataScope::from($row->data_scope);
        }

        $allow = [];
        $deny = [];

        UserPermissionGrant::query()
            ->active()
            ->where('user_id', $user->getKey())
            ->with('permission:id,name')
            ->get()
            ->each(function (UserPermissionGrant $grant) use (&$allow, &$deny): void {
                $entry = [
                    'type' => $grant->scope_type,
                    'id' => $grant->scope_id === null ? null : (int) $grant->scope_id,
                ];

                if ($grant->effect === UserPermissionGrant::DENY) {
                    $deny[$grant->permission->name][] = $entry;
                } else {
                    $allow[$grant->permission->name][] = $entry;
                }
            });

        $implied = [];
        $scopeIds = [];

        foreach ($this->scopes->all() as $type => $resolver) {
            $ids = array_map('intval', $resolver->userScopeIds($user));
            $scopeIds[$type] = $ids;

            if ($ids === []) {
                continue;
            }

            foreach ($resolver->impliedPermissions() as $permission) {
                $implied[$permission][] = $type;
            }
        }

        return compact('roleScopes', 'allow', 'deny', 'implied', 'scopeIds');
    }

    /**
     * Operating units the user belongs to (home unit plus active memberships). Used by modules
     * that grant access through a unit relationship, such as projects shared with other organizations.
     *
     * @return list<int>
     */
    public function unitIdsOf(User $user): array
    {
        return $this->memberUnitIds($user);
    }

    /**
     * Units the user belongs to: home unit of their employee record plus every
     * active membership.
     *
     * @return list<int>
     */
    private function memberUnitIds(User $user): array
    {
        $id = $user->getKey();

        if (isset($this->memberUnits[$id])) {
            return $this->memberUnits[$id];
        }

        $profile = EmployeeProfile::query()
            ->where('user_id', $id)
            ->first(['id', 'organizational_unit_id']);

        if ($profile === null) {
            return $this->memberUnits[$id] = [];
        }

        $units = OrganizationalMembership::query()
            ->where('employee_profile_id', $profile->id)
            ->whereNull('ended_at')
            ->pluck('organizational_unit_id')
            ->map(fn ($unit) => (int) $unit)
            ->all();

        if ($profile->organizational_unit_id !== null) {
            $units[] = (int) $profile->organizational_unit_id;
        }

        $units = array_values(array_unique($units));

        // A deactivated, archived, not-yet-started or already-ended unit no longer grants
        // anything to its members.
        if ($units !== []) {
            $units = OrganizationalUnit::query()
                ->whereIn('id', $units)
                ->operating()
                ->pluck('id')
                ->map(fn ($unit) => (int) $unit)
                ->all();
        }

        return $this->memberUnits[$id] = $units;
    }

    /**
     * Permission rows of every active role given to a unit the user belongs to (or,
     * when the grant says so, to a unit above one of them).
     *
     * @param  array<string, string>  $tables
     * @return Collection<int, object>
     */
    private function unitRoleRows(User $user, array $tables): Collection
    {
        $units = $this->memberUnitIds($user);

        if ($units === []) {
            return collect();
        }

        // 1. Roles assigned specifically to the user's active unit memberships
        $membershipRoleIds = DB::table('organizational_membership_roles as omr')
            ->join('organizational_memberships as om', 'om.id', '=', 'omr.organizational_membership_id')
            ->join('employee_profiles as ep', 'ep.id', '=', 'om.employee_profile_id')
            ->where('ep.user_id', $user->getKey())
            ->whereNull('om.ended_at')
            ->whereIn('om.organizational_unit_id', $units)
            ->pluck('omr.role_id')
            ->unique()
            ->values()
            ->all();

        if (! empty($membershipRoleIds)) {
            $roleIds = $membershipRoleIds;
        } else {
            // Fallback for legacy memberships without explicit membership roles
            $roleIds = OrganizationalUnitRole::query()
                ->active()
                ->whereIn('organizational_unit_id', OrganizationalUnit::expandWithAncestors($units))
                ->whereHas('organizationalUnit', fn (Builder $q) => $q->operating())
                ->get(['role_id', 'organizational_unit_id', 'include_descendants'])
                ->filter(fn (OrganizationalUnitRole $grant) => $grant->include_descendants
                    || in_array((int) $grant->organizational_unit_id, $units, true))
                ->pluck('role_id')
                ->unique()
                ->values()
                ->all();
        }

        if ($roleIds === []) {
            return collect();
        }

        // A permission's own scope (role_permission_scopes) wins over the role's default scope,
        // exactly as it does for roles given to the user directly.
        return DB::table("{$tables['role_has_permissions']} as rhp")
            ->join("{$tables['roles']} as r", 'r.id', '=', 'rhp.role_id')
            ->join("{$tables['permissions']} as p", 'p.id', '=', 'rhp.permission_id')
            ->leftJoin('role_permission_scopes as rps', function ($join): void {
                $join->on('rps.role_id', '=', 'r.id')->on('rps.permission_id', '=', 'p.id');
            })
            ->whereIn('r.id', $roleIds)
            ->where('r.is_active', true)
            ->get(['p.name as permission', DB::raw('COALESCE(rps.data_scope, r.data_scope) as data_scope')]);
    }

    private function isBaseline(string $permission): bool
    {
        if (! in_array($permission, (array) config('authorization.baseline', []), true)) {
            return false;
        }

        $definition = $this->registry->get($permission);

        // Never for permissions that guard access management or sensitive data.
        return $definition !== null && ! $definition->critical && ! $definition->sensitive;
    }

    /**
     * @return list<int>
     */
    private function crossUnitTargets(User $user, string $permission): array
    {
        $permissionId = $this->permissionId($permission);
        $units = $this->memberUnitIds($user);

        if ($permissionId === null || $units === []) {
            return [];
        }

        $targets = [];

        OrganizationalUnitAccessGrant::query()
            ->active()
            ->where('permission_id', $permissionId)
            ->whereIn('grantee_unit_id', $units)
            ->get()
            ->each(function (OrganizationalUnitAccessGrant $grant) use (&$targets): void {
                $ids = $grant->include_descendants
                    ? OrganizationalUnit::expandWithDescendants([(int) $grant->target_unit_id])
                    : [(int) $grant->target_unit_id];

                $targets = [...$targets, ...$ids];
            });

        return $targets;
    }

    /**
     * @return array<string, list<int>>
     */
    private function sharedKeys(User $user, string $permission): array
    {
        $permissionId = $this->permissionId($permission);

        if ($permissionId === null) {
            return [];
        }

        $units = $this->memberUnitIds($user);

        $shares = ResourceShare::query()
            ->active()
            ->where('permission_id', $permissionId)
            ->where(function (Builder $q) use ($user, $units): void {
                $q->where(fn (Builder $w) => $w
                    ->where('grantee_type', ResourceShare::GRANTEE_USER)
                    ->where('grantee_id', $user->getKey()));

                if ($units !== []) {
                    $q->orWhere(fn (Builder $w) => $w
                        ->where('grantee_type', ResourceShare::GRANTEE_UNIT)
                        ->whereIn('grantee_id', $units));
                }
            })
            ->get(['shareable_type', 'shareable_id']);

        $keys = [];

        foreach ($shares as $share) {
            $keys[$share->shareable_type][] = (int) $share->shareable_id;
        }

        return $keys;
    }

    private function permissionId(string $name): ?int
    {
        $this->permissionIds ??= Permission::query()
            ->pluck('id', 'name')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->permissionIds[$name] ?? null;
    }
}
