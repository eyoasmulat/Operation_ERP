<?php

namespace App\Authorization;

use App\Models\Project;
use App\Models\User;

final class ProjectManagerScope implements ScopeResolver
{
    public function type(): string
    {
        return 'project_manager';
    }

    public function userScopeIds(User $user): array
    {
        return Project::query()
            ->where(fn ($q) => $q
                ->where('owner_user_id', $user->getKey())
                ->orWhere('lead_user_id', $user->getKey()))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function impliedPermissions(): array
    {
        return [
            'projects.view',
            'projects.view_documents',
            'projects.update',
            'projects.manage_members',
            'projects.change_status',
            'projects.manage_documents',
            // Leads and owners log risks and raise scope changes; approving a change stays an explicit permission.
            'projects.manage_risks',
            'projects.manage_scope',
            'projects.escalate_tasks',
        ];
    }
}
