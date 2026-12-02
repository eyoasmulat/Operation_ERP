<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Services\Projects\ProjectAccess;

class ProjectPolicy
{
    public function __construct(private readonly ProjectAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('projects.view') || $actor->can('projects.view_all');
    }

    public function view(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.view', $project);
    }

    public function create(User $actor): bool
    {
        return $actor->can('projects.create');
    }

    public function update(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.update', $project);
    }

    public function manageMembers(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.manage_members', $project);
    }

    public function manageAccess(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.manage_access', $project);
    }

    public function changeStatus(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.change_status', $project);
    }

    /** Final say on status changes the workflow marks as needing approval, such as completion. */
    public function approveStatus(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.approve_status', $project);
    }

    public function archive(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.archive', $project);
    }

    public function viewDocuments(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.view_documents', $project);
    }

    public function manageDocuments(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.manage_documents', $project);
    }

    public function manageRisks(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.manage_risks', $project);
    }

    public function manageScope(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.manage_scope', $project);
    }

    /** Approving or rejecting a scope change somebody else requested. */
    public function approveScope(User $actor, Project $project): bool
    {
        return $this->access->allows($actor, 'projects.approve_scope', $project);
    }

    /** Project Owners and Leads selectively curating and escalating project tasks to Operations Management. */
    public function escalateTasks(User $actor, Project $project): bool
    {
        if (! $this->access->canView($actor, $project)) {
            return false;
        }

        if ((int) $project->owner_user_id === (int) $actor->getKey()
            || (int) $project->lead_user_id === (int) $actor->getKey()) {
            return true;
        }

        return $this->access->allows($actor, 'projects.escalate_tasks', $project);
    }
}
