<?php

namespace App\Services\ExecutiveDigest;

use App\Models\ExecutiveDigestSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

class ExecutiveDigestRecipientResolver
{
    /**
     * @return Collection<int, User>
     */
    public function resolve(?ExecutiveDigestSetting $setting = null): Collection
    {
        $setting ??= app(ExecutiveDigestSettingsService::class)->current();
        $roleIds = collect($setting->recipient_role_ids ?? [])->map(fn ($id): int => (int) $id)->all();
        $userIds = collect($setting->recipient_user_ids ?? [])->map(fn ($id): int => (int) $id)->all();

        if ($roleIds === [] && $userIds === []) {
            return collect();
        }

        $eligibleRoleIds = Role::query()
            ->whereIn('id', $roleIds)
            ->where('is_active', true)
            ->whereHas('permissions', fn ($query) => $query->where('name', 'executive_digest.receive'))
            ->pluck('id')
            ->all();

        if ($eligibleRoleIds === [] && $userIds === []) {
            return collect();
        }

        return User::query()
            ->whereNull('deactivated_at')
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where(function ($query) use ($eligibleRoleIds, $userIds): void {
                if ($eligibleRoleIds !== []) {
                    $query->whereHas('roles', fn ($roles) => $roles->whereIn('roles.id', $eligibleRoleIds));
                }

                if ($userIds !== []) {
                    $query->orWhereIn('users.id', $userIds);
                }
            })
            ->orderBy('users.id')
            ->get()
            ->filter(fn (User $user): bool => $user->can('executive_digest.receive'))
            ->unique(fn (User $user): string => mb_strtolower($user->email))
            ->values();
    }
}
