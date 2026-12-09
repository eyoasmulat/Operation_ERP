<?php

namespace App\Authorization;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitAccessGrant;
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
        'employees.view' => ['own_employees.view'],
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

    /** @var array<string, true> */
    private array $effectiveScopeStack = [];

    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly ScopeRegistry $scopes,
        private readonly UnitLeadScope $leadScope,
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
        $this->effectiveScopeStack = [];
    }

    public function allows(User $user, string $permission, ?Model $record = null): bool
    {
        if ($record === null) {
            return $this->capable($user, $permission);
        }

        return $this->reach($user, $permission)->covers($record);
    }

    public function effectiveScope(User $user, string $permission): ?DataScope
    {
        $key = spl_object_id($user).':'.$permission;

        if (isset($this->effectiveScopeStack[$key])) {
            return null;
        }

        $this->effectiveScopeStack[$key] = true;

        try {
            if (! $this->capable($user, $permission)) {
                return null;
            }

            $profile = $this->profile($user);

            if (($profile['deny'][$permission] ?? []) !== []) {
                return null;
            }

            $effectiveScopes = $profile['roleScopes'][$permission] ?? [];
            foreach ($this->delegatedUnitRoleScopes($user, $permission) as $unitRoleScope) {
                $effectiveScopes[] = $unitRoleScope['scope'];
            }

            foreach ($profile['allow'][$permission] ?? [] as $grant) {
                if ($grant['type'] === null) {
                    $effectiveScopes[] = DataScope::All;
                } else {
                    return null;
                }
            }

            if ($effectiveScopes === [] && isset(self::IMPLIES[$permission])) {
                foreach (self::IMPLIES[$permission] as $parentPermission) {
                    $parentScope = $this->effectiveScope($user, $parentPermission);

                    if ($parentScope !== null) {
                        $effectiveScopes[] = $parentScope;
                    }
                }
            }

            if ($effectiveScopes === []) {
                return null;
            }

            return collect($effectiveScopes)->reduce(
                fn (?DataScope $widest, DataScope $scope): DataScope => $widest === null
                    || ScopeCeiling::rank($scope) > ScopeCeiling::rank($widest)
                        ? $scope
                        : $widest,
                null,
            );
        } finally {
            unset($this->effectiveScopeStack[$key]);
        }
    }

    public function capable(User $user, string $permission, bool $includeImplied = true): bool
    {
        if ($this->isLeadScopedPermission($permission) && ! $this->leadScope->hasLeadScope($user)) {
            return false;
        }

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
        ) {
            return true;
        }

        if ($this->delegatedUnitRoleScopes($user, $permission) !== []) {
            return true;
        }

        if ($includeImplied && isset(self::IMPLIES[$permission])) {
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

        foreach ($this->delegatedUnitRoleScopes($user, $permission) as $unitRoleScope) {
            $capable = true;

            switch ($unitRoleScope['scope']) {
                case DataScope::All:
                case DataScope::UnitTree:
                    $unitIds = [
                        ...$unitIds,
                        ...OrganizationalUnit::expandWithDescendants([$unitRoleScope['unit_id']]),
                    ];
                    break;
                case DataScope::Unit:
                    $unitIds[] = $unitRoleScope['unit_id'];
                    break;
                case DataScope::Own:
                    $own = true;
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

        if ($capable) {
            foreach ($profile['implied'][$permission] ?? [] as $type) {
                $scopeIds[$type] = [...($scopeIds[$type] ?? []), ...($profile['scopeIds'][$type] ?? [])];
            }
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

        $reach = new Reach(
            capable: $capable,
            unrestricted: $unrestricted,
            ownerUserId: $own ? (int) $user->getKey() : null,
            unitIds: array_values(array_unique($unitIds)),
            scopeIds: array_map(fn (array $ids) => array_values(array_unique($ids)), $scopeIds),
            excludedUnitIds: array_values(array_unique($excludedUnits)),
            excludedScopeIds: array_map(fn (array $ids) => array_values(array_unique($ids)), $excludedScopes),
            sharedKeys: $shared,
        );

        if ($permission === 'own_employees.view') {
            $ledUnitIds = $this->leadScope->ledUnitIds($user);
            $leadHierarchyIds = OrganizationalUnit::expandWithDescendants($ledUnitIds);
            $visibleUnitIds = match ($this->effectiveScope($user, $permission)) {
                DataScope::All, DataScope::UnitTree => $leadHierarchyIds,
                DataScope::Unit => $ledUnitIds,
                default => [],
            };
            $membershipEmployeeIds = $visibleUnitIds === []
                ? []
                : OrganizationalMembership::query()
                    ->whereIn('organizational_unit_id', $visibleUnitIds)
                    ->whereNull('ended_at')
                    ->pluck('employee_profile_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();
            $sharedKeys = $reach->sharedKeys;
            $employeeProfileMorph = (new EmployeeProfile)->getMorphClass();
            $sharedKeys[$employeeProfileMorph] = array_values(array_unique([
                ...($sharedKeys[$employeeProfileMorph] ?? []),
                ...$membershipEmployeeIds,
            ]));

            return new Reach(
                capable: $reach->capable,
                ownerUserId: $reach->ownerUserId,
                unitIds: $visibleUnitIds,
                excludedUnitIds: $reach->excludedUnitIds,
                excludedScopeIds: $reach->excludedScopeIds,
                sharedKeys: $sharedKeys,
            );
        }

        return $reach;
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
            ->whereNull('r.organizational_unit_id')
            ->where('r.is_active', true)
            ->get(['p.name as permission', DB::raw('COALESCE(rps.data_scope, r.data_scope) as data_scope')]);

        // Roles that came with the user's organizational unit(s) work exactly like roles
        // assigned to the user directly.
        $rows = $rows->concat($this->unitRoleRows($user, $tables));

        $roleScopes = [];
        $unitRoleScopes = [];

        foreach ($rows as $row) {
            $scope = DataScope::from($row->data_scope);

            if (isset($row->role_owner_unit_id)) {
                $unitRoleScopes[$row->permission][] = [
                    'scope' => $scope,
                    'unit_id' => (int) $row->membership_unit_id,
                    'owner_unit_id' => (int) $row->role_owner_unit_id,
                    'lead_user_id' => $row->lead_user_id === null ? null : (int) $row->lead_user_id,
                ];
            } else {
                $roleScopes[$row->permission][] = $scope;
            }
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

        return compact('roleScopes', 'unitRoleScopes', 'allow', 'deny', 'implied', 'scopeIds');
    }

    /**
     * Current unit-owned role access, narrowed to the owning unit lead's effective access.
     *
     * @return list<array{scope: DataScope, unit_id: int}>
     */
    private function delegatedUnitRoleScopes(User $user, string $permission): array
    {
        $unitRoleScopes = $this->profile($user)['unitRoleScopes'][$permission] ?? [];

        if ($unitRoleScopes === []) {
            return [];
        }

        $leadIds = array_values(array_unique(array_filter(array_column($unitRoleScopes, 'lead_user_id'))));
        $leads = User::query()
            ->whereIn('id', $leadIds)
            ->whereNull('deactivated_at')
            ->get()
            ->keyBy(fn (User $lead): int => (int) $lead->getKey());

        $ownerIds = array_values(array_unique(array_column($unitRoleScopes, 'owner_unit_id')));
        $owners = OrganizationalUnit::query()
            ->whereIn('id', $ownerIds)
            ->get()
            ->keyBy(fn (OrganizationalUnit $unit): int => (int) $unit->getKey());

        $delegatedScopes = [];

        foreach ($unitRoleScopes as $unitRoleScope) {
            $lead = $unitRoleScope['lead_user_id'] === null
                ? null
                : $leads->get($unitRoleScope['lead_user_id']);
            $owner = $owners->get($unitRoleScope['owner_unit_id']);

            if (
                $lead === null
                || $owner === null
                || ! $this->leadScope->isInLedSubtree($lead, $owner)
            ) {
                continue;
            }

            $leadScope = $this->effectiveScope($lead, $permission);

            if ($leadScope === null || $leadScope === DataScope::Own) {
                continue;
            }

            $leadUnits = $this->memberUnitIds($lead);
            $targetUnitId = $unitRoleScope['unit_id'];

            if (
                ($leadScope === DataScope::Unit && ! in_array($targetUnitId, $leadUnits, true))
                || ($leadScope === DataScope::UnitTree
                    && ! in_array($targetUnitId, OrganizationalUnit::expandWithDescendants($leadUnits), true))
            ) {
                continue;
            }

            $roleScope = $unitRoleScope['scope'] === DataScope::All
                ? DataScope::UnitTree
                : $unitRoleScope['scope'];
            $leadCeiling = $leadScope === DataScope::All
                ? DataScope::UnitTree
                : $leadScope;

            $delegatedScopes[] = [
                'scope' => ScopeCeiling::narrower($roleScope, $leadCeiling),
                'unit_id' => $targetUnitId,
            ];
        }

        return $delegatedScopes;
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
     * Permission rows of every active role explicitly assigned to the user's active unit memberships.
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

        // Only grant roles explicitly assigned to the user's active unit memberships.
        // A unit-owned role is effective only in its owning hierarchy, with its scope
        // anchored at the membership unit rather than every unit the user belongs to.
        $ownerAncestors = OrganizationalUnit::expandWithAncestors($units);

        return DB::table('organizational_membership_roles as omr')
            ->join('organizational_memberships as om', 'om.id', '=', 'omr.organizational_membership_id')
            ->join('employee_profiles as ep', 'ep.id', '=', 'om.employee_profile_id')
            ->join("{$tables['roles']} as r", 'r.id', '=', 'omr.role_id')
            ->join("{$tables['role_has_permissions']} as rhp", 'rhp.role_id', '=', 'r.id')
            ->join("{$tables['permissions']} as p", 'p.id', '=', 'rhp.permission_id')
            ->leftJoin('organizational_units as role_owner', 'role_owner.id', '=', 'r.organizational_unit_id')
            ->leftJoin('employee_profiles as owner_lead', function ($join): void {
                $join->on('owner_lead.id', '=', 'role_owner.lead_employee_profile_id')
                    ->whereNull('owner_lead.deleted_at');
            })
            ->leftJoin('role_permission_scopes as rps', function ($join): void {
                $join->on('rps.role_id', '=', 'r.id')->on('rps.permission_id', '=', 'p.id');
            })
            ->where('ep.user_id', $user->getKey())
            ->whereNull('om.ended_at')
            ->whereIn('om.organizational_unit_id', $units)
            ->where('r.is_active', true)
            ->where(function ($query) use ($ownerAncestors): void {
                $query->whereNull('r.organizational_unit_id')
                    ->orWhereIn('r.organizational_unit_id', $ownerAncestors);
            })
            ->get([
                'p.name as permission',
                'om.organizational_unit_id as membership_unit_id',
                'r.organizational_unit_id as role_owner_unit_id',
                'owner_lead.user_id as lead_user_id',
                DB::raw('COALESCE(rps.data_scope, r.data_scope) as data_scope'),
            ]);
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

    private function isLeadScopedPermission(string $permission): bool
    {
        return str_starts_with($permission, 'own_organizational_units.')
            || str_starts_with($permission, 'own_employees.')
            || str_starts_with($permission, 'own_roles.');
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
        $permissionNames = $permission === 'documents.view'
            ? ['documents.view', 'documents.download']
            : [$permission];

        $permissionIds = array_values(array_filter(array_map(
            fn (string $name): ?int => $this->permissionId($name),
            $permissionNames,
        )));

        if ($permissionIds === []) {
            return [];
        }

        $units = $this->memberUnitIds($user);

        $shares = ResourceShare::query()
            ->active()
            ->whereIn('permission_id', $permissionIds)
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
