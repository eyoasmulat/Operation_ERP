<?php

namespace App\Models;

use App\Authorization\AccessResolver;
use App\Models\Concerns\Audited;
use BackedEnum;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use LogicException;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    use Audited;

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'deactivated_at' => 'datetime',
            'invited_at' => 'datetime',
            'invitation_accepted_at' => 'datetime',
        ];
    }

    public function employeeProfile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function crmCapacity(): HasOne
    {
        return $this->hasOne(CrmUserCapacity::class);
    }

    public function permissionGrants(): HasMany
    {
        return $this->hasMany(UserPermissionGrant::class);
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /** @return 'active'|'pending'|'deactivated' */
    public function accountStatus(): string
    {
        if ($this->isDeactivated()) {
            return 'deactivated';
        }

        return $this->invited_at !== null && $this->invitation_accepted_at === null ? 'pending' : 'active';
    }

    /*
     * One authorization system only.
     *
     * Spatie's direct-permission methods would create a second, unmanaged way
     * to give or take permissions (no denials, no expiry, no history). They are
     * blocked here; direct grants go through AccessGrantService. Permission
     * checks always go through AccessResolver.
     */
    public function givePermissionTo(...$permissions): static
    {
        throw new LogicException('Direct permissions are managed with AccessGrantService.');
    }

    public function syncPermissions(...$permissions): static
    {
        throw new LogicException('Direct permissions are managed with AccessGrantService.');
    }

    public function revokePermissionTo($permission): static
    {
        throw new LogicException('Direct permissions are managed with AccessGrantService.');
    }

    public function hasPermissionTo($permission, $guardName = null): bool
    {
        $name = match (true) {
            $permission instanceof BackedEnum => (string) $permission->value,
            is_object($permission) => (string) $permission->name,
            default => (string) $permission,
        };

        return app(AccessResolver::class)->allows($this, $name);
    }

    public function checkPermissionTo($permission, $guardName = null): bool
    {
        return $this->hasPermissionTo($permission, $guardName);
    }

    /**
     * Scope to active (non-deactivated) users who hold at least one of the given
     * permissions via role, active allow grant, or active unit membership role
     * (excluding active deny grants), optionally preserving specific existing user IDs.
     *
     * @param  Builder<self>  $query
     * @param  list<string>  $permissions
     * @param  list<int>  $includeUserIds
     * @return Builder<self>
     */
    public function scopeActiveWithAnyPermission(Builder $query, array $permissions, array $includeUserIds = []): Builder
    {
        $filteredIds = array_values(array_unique(array_filter(array_map('intval', $includeUserIds))));

        return $query
            ->whereNull('users.deactivated_at')
            ->where(function (Builder $outer) use ($permissions, $filteredIds): void {
                $outer->where(function (Builder $allowed) use ($permissions): void {
                    $allowed->where(function (Builder $sub) use ($permissions): void {
                        $sub->whereHas('roles.permissions', fn (Builder $p) => $p->whereIn('name', $permissions))
                            ->orWhereHas('permissionGrants', fn (Builder $g) => $g->where('effect', 'allow')
                                ->whereNull('revoked_at')
                                ->where(fn (Builder $exp) => $exp->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                                ->whereHas('permission', fn (Builder $p) => $p->whereIn('name', $permissions)))
                            ->orWhereHas('employeeProfile.memberships', fn (Builder $m) => $m->whereNull('ended_at')
                                ->whereHas('roles.permissions', fn (Builder $p) => $p->whereIn('name', $permissions)));
                    })
                        ->whereDoesntHave('permissionGrants', fn (Builder $g) => $g->where('effect', 'deny')
                            ->whereNull('revoked_at')
                            ->where(fn (Builder $exp) => $exp->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                            ->whereHas('permission', fn (Builder $p) => $p->whereIn('name', $permissions)));
                });

                if ($filteredIds !== []) {
                    $outer->orWhereIn('users.id', $filteredIds);
                }
            });
    }
}
