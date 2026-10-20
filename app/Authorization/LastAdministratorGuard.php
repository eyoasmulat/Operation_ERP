<?php

namespace App\Authorization;

use App\Exceptions\LastAdministratorException;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Throwable;


final class LastAdministratorGuard
{
    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly AccessResolver $resolver,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function protect(Closure $change): mixed
    {
        try {
            return DB::transaction(function () use ($change) {
                $before = $this->administratorCount();
                $result = $change();

                if ($before > 0 && $this->administratorCount() === 0) {
                    throw LastAdministratorException::make();
                }

                return $result;
            });
        } catch (Throwable $e) {
            // Caches may hold uncommitted state from inside the rolled-back transaction.
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->resolver->flush();

            throw $e;
        } finally {
            $this->resolver->flush();
        }
    }

    public function administratorCount(): int
    {
        $critical = $this->registry->criticalNames();

        if ($critical === []) {
            return 0;
        }

        $this->resolver->flush();

        return User::query()
            ->whereNull('deactivated_at')
            ->where(fn ($q) => $q->has('roles')->orHas('permissionGrants')->orHas('employeeProfile'))
            ->get()
            ->filter(fn (User $user) => collect($critical)->every(fn (string $permission) => $this->resolver->capable($user, $permission)))
            ->count();
    }
}
