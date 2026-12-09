<?php

namespace App\Providers;

use App\Authorization\AccessResolver;
use App\Authorization\CorePermissions;
use App\Authorization\InactiveAccountRestriction;
use App\Authorization\PermissionRegistry;
use App\Authorization\ScopeRegistry;
use App\Authorization\UnitLeadScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitAccessGrant;
use App\Models\OrganizationalUnitRole;
use App\Models\Permission;
use App\Models\ResourceShare;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermissionGrant;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthorizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(ScopeRegistry::class);

        $this->app->singleton(AccessResolver::class, function ($app) {
            $resolver = new AccessResolver(
                $app->make(PermissionRegistry::class),
                $app->make(ScopeRegistry::class),
                $app->make(UnitLeadScope::class),
            );

            $resolver->addRestriction(new InactiveAccountRestriction);

            return $resolver;
        });
    }

    public function boot(PermissionRegistry $registry, AccessResolver $resolver): void
    {
        // Other modules call $registry->module(...) from their own providers.
        CorePermissions::register($registry);

        /*
         * Every registered permission name is a Gate ability, so $user->can(),
         * Gate::authorize(), the `can:` route middleware and @can all share ONE
         * decision path. Names that are not registered permissions (policy
         * methods such as "view") fall through to normal policy handling.
         */
        Gate::before(function (?Authenticatable $user, string $ability, array $arguments = []) use ($registry, $resolver) {
            if (! $registry->has($ability)) {
                return null;
            }

            if (! $user instanceof User) {
                return false;
            }

            $record = $arguments[0] ?? null;

            return $resolver->allows($user, $ability, $record instanceof Model ? $record : null);
        });

        // Any change to access data invalidates the resolver's short-lived cache.
        foreach ([
            Role::class, Permission::class, User::class, UserPermissionGrant::class,
            OrganizationalUnitAccessGrant::class, ResourceShare::class,
            OrganizationalMembership::class, OrganizationalUnit::class, EmployeeProfile::class,
            OrganizationalUnitRole::class,
        ] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
