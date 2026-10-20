<?php

namespace App\Authorization;

use App\Models\Project;
use App\Models\User;

final class ProjectMemberScope implements ScopeResolver
{
    public function type(): string
    {
        return 'project';
    }

    public function userScopeIds(User $user): array
    {
        return Project::query()
            ->where(fn ($q) => $q
                ->where('owner_user_id', $user->getKey())
                ->orWhere('lead_user_id', $user->getKey())
                ->orWhereHas('members', fn ($m) => $m->where('user_id', $user->getKey())))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function impliedPermissions(): array
    {
        return ['projects.view', 'projects.view_documents'];
    }
}
