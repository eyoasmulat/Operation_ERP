<?php

namespace App\Services\Access;

use App\Authorization\LastAdministratorGuard;
use App\Authorization\PermissionRegistry;
use App\Authorization\ScopeRegistry;
use App\Authorization\UnitLeadScope;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitAccessGrant;
use App\Models\Permission;
use App\Models\ResourceShare;
use App\Models\User;
use App\Models\UserPermissionGrant;
use App\Services\Notifications\OperationalNotifier;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Direct grants, explicit denials and temporary grants for users; cross-department
 * access between organizational units; and per-record shares.
 *
 * Grants are never deleted, only revoked, so history is preserved.
 * Callers are responsible for authorizing the acting user.
 */
final class AccessGrantService
{
    use RecordsAccessChanges;

    public function __construct(
        private readonly LastAdministratorGuard $guard,
        private readonly PermissionRegistry $registry,
        private readonly ScopeRegistry $scopes,
        private readonly OperationalNotifier $notifier,
        private readonly UnitLeadScope $leadScope,
    ) {}

    /**
     * @param  array{type: string, id: int}|null  $scope  null = applies everywhere
     */
    public function grant(
        User $user,
        string $permission,
        string $reason,
        ?CarbonInterface $expiresAt = null,
        ?array $scope = null,
        ?CarbonInterface $startsAt = null,
        ?User $actor = null,
    ): UserPermissionGrant {
        return $this->create(UserPermissionGrant::ALLOW, $user, $permission, $reason, $expiresAt, $scope, $startsAt, $actor);
    }

    /**
     * An explicit denial. Beats every allow (see AccessResolver).
     *
     * @param  array{type: string, id: int}|null  $scope
     */
    public function deny(
        User $user,
        string $permission,
        string $reason,
        ?CarbonInterface $expiresAt = null,
        ?array $scope = null,
        ?CarbonInterface $startsAt = null,
        ?User $actor = null,
    ): UserPermissionGrant {
        return $this->create(UserPermissionGrant::DENY, $user, $permission, $reason, $expiresAt, $scope, $startsAt, $actor);
    }

    public function revoke(UserPermissionGrant $grant, ?User $actor = null): UserPermissionGrant
    {
        $this->assertNotUnitLead($actor);

        return $this->guard->protect(function () use ($grant, $actor): UserPermissionGrant {
            $grant->loadMissing(['user', 'permission']);
            $grant->forceFill(['revoked_at' => now(), 'revoked_by' => $actor?->getKey()])->save();

            $this->record('grant.revoked', $actor, $grant, ['effect' => $grant->effect]);

            if ($grant->user !== null) {
                $permission = $grant->permission?->name ?? 'a permission';
                $this->notifier->accessRevoked(
                    $grant->user,
                    "Your direct access for “{$permission}” was revoked.",
                    $actor,
                );
            }

            return $grant;
        });
    }

    /**
     * Let members of one unit reach another unit's records for ONE permission
     * they already hold. Critical and sensitive permissions are refused.
     */
    public function allowCrossUnitAccess(
        OrganizationalUnit $grantee,
        OrganizationalUnit $target,
        string $permission,
        string $reason,
        bool $includeDescendants = true,
        ?CarbonInterface $expiresAt = null,
        ?User $actor = null,
    ): OrganizationalUnitAccessGrant {
        $this->assertNotUnitLead($actor);
        $permissionModel = $this->shareablePermission($permission);
        $this->assertFuture($expiresAt);

        $grant = OrganizationalUnitAccessGrant::create([
            'grantee_unit_id' => $grantee->getKey(),
            'target_unit_id' => $target->getKey(),
            'permission_id' => $permissionModel->getKey(),
            'include_descendants' => $includeDescendants,
            'expires_at' => $expiresAt,
            'reason' => $reason,
            'created_by' => $actor?->getKey(),
        ]);

        $this->record('cross_unit_access.created', $actor, $grant, ['permission' => $permission]);

        return $grant;
    }

    public function revokeCrossUnitAccess(OrganizationalUnitAccessGrant $grant, ?User $actor = null): void
    {
        $this->assertNotUnitLead($actor);

        $grant->forceFill(['revoked_at' => now()])->save();

        $this->record('cross_unit_access.revoked', $actor, $grant);
    }

    /**
     * Give one user or one unit access to one specific record.
     */
    public function share(
        Model $resource,
        User|OrganizationalUnit $grantee,
        string $permission,
        ?CarbonInterface $expiresAt = null,
        ?User $actor = null,
    ): ResourceShare {
        $permissionModel = $this->shareablePermission($permission);
        $this->assertFuture($expiresAt);

        $share = ResourceShare::create([
            'shareable_type' => $resource->getMorphClass(),
            'shareable_id' => $resource->getKey(),
            'grantee_type' => $grantee instanceof User ? ResourceShare::GRANTEE_USER : ResourceShare::GRANTEE_UNIT,
            'grantee_id' => $grantee->getKey(),
            'permission_id' => $permissionModel->getKey(),
            'expires_at' => $expiresAt,
            'created_by' => $actor?->getKey(),
        ]);

        $this->record('resource_share.created', $actor, $share, ['permission' => $permission]);

        if ($grantee instanceof User) {
            $label = class_basename($resource);
            $this->notifier->accessGranted(
                $grantee,
                "A {$label} record was shared with you ({$permission}).",
                $actor,
            );
        }

        return $share;
    }

    public function revokeShare(ResourceShare $share, ?User $actor = null): void
    {
        $share->forceFill(['revoked_at' => now()])->save();

        $this->record('resource_share.revoked', $actor, $share);

        if ($share->grantee_type === ResourceShare::GRANTEE_USER) {
            $user = User::query()->find($share->grantee_id);

            if ($user !== null) {
                $this->notifier->accessRevoked(
                    $user,
                    'A shared record is no longer available to you.',
                    $actor,
                );
            }
        }
    }

    /**
     * @param  array{type: string, id: int}|null  $scope
     */
    private function create(
        string $effect,
        User $user,
        string $permission,
        string $reason,
        ?CarbonInterface $expiresAt,
        ?array $scope,
        ?CarbonInterface $startsAt,
        ?User $actor,
    ): UserPermissionGrant {
        $this->assertNotUnitLead($actor);
        $permissionModel = $this->knownPermission($permission);
        $this->assertFuture($expiresAt);

        if ($startsAt !== null && $expiresAt !== null && $expiresAt <= $startsAt) {
            throw new InvalidArgumentException('The expiry must be after the start.');
        }

        if ($scope !== null) {
            if (! isset($scope['type'], $scope['id']) || ! $this->scopes->isKnownType($scope['type'])) {
                throw new InvalidArgumentException('Unknown access scope type.');
            }

            if ($scope['type'] === ScopeRegistry::ORGANIZATIONAL_UNIT && ! OrganizationalUnit::query()->whereKey($scope['id'])->exists()) {
                throw new InvalidArgumentException('Unknown organizational unit.');
            }
        }

        return $this->guard->protect(function () use ($effect, $user, $permissionModel, $reason, $expiresAt, $scope, $startsAt, $actor): UserPermissionGrant {
            $grant = UserPermissionGrant::create([
                'user_id' => $user->getKey(),
                'permission_id' => $permissionModel->getKey(),
                'effect' => $effect,
                'scope_type' => $scope['type'] ?? null,
                'scope_id' => $scope['id'] ?? null,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'reason' => $reason,
                'created_by' => $actor?->getKey(),
            ]);

            $this->record("grant.{$effect}_created", $actor, $grant, [
                'permission' => $permissionModel->name,
                'user_id' => $user->getKey(),
                'scope' => $scope,
                'expires_at' => $expiresAt?->toIso8601String(),
            ]);

            $permissionName = $permissionModel->name;

            if ($effect === UserPermissionGrant::ALLOW) {
                $extra = $expiresAt ? ' (temporary)' : '';
                $this->notifier->accessGranted(
                    $user,
                    "You were granted “{$permissionName}”{$extra}.",
                    $actor,
                );
            } else {
                $this->notifier->accessRevoked(
                    $user,
                    "Access for “{$permissionName}” was explicitly denied on your account.",
                    $actor,
                );
            }

            return $grant;
        });
    }

    private function knownPermission(string $name): Permission
    {
        if (! $this->registry->has($name)) {
            throw new InvalidArgumentException("Unknown permission [{$name}].");
        }

        return Permission::query()->where('name', $name)->first()
            ?? throw new InvalidArgumentException('Permission is not in the database yet. Run: php artisan permissions:sync');
    }

    private function shareablePermission(string $name): Permission
    {
        $permission = $this->knownPermission($name);

        if ($permission->is_critical || $permission->is_sensitive) {
            throw new DomainException("Permission [{$name}] is critical or sensitive and cannot be shared or granted across departments.");
        }

        return $permission;
    }

    private function assertFuture(?CarbonInterface $expiresAt): void
    {
        if ($expiresAt !== null && $expiresAt <= now()) {
            throw new InvalidArgumentException('The expiry must be in the future.');
        }
    }

    private function assertNotUnitLead(?User $actor): void
    {
        if ($actor !== null && $this->leadScope->hasLeadScope($actor)) {
            throw new InvalidArgumentException('Unit leads must delegate scoped access through unit-owned roles.');
        }
    }
}
