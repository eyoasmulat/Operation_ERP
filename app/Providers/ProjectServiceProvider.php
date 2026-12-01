<?php

namespace App\Providers;

use App\Authorization\AccessResolver;
use App\Authorization\PermissionRegistry;
use App\Authorization\ProjectManagerScope;
use App\Authorization\ProjectMemberScope;
use App\Authorization\ScopeRegistry;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectOrganization;
use Illuminate\Support\ServiceProvider;

class ProjectServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
    {
        // The label is what administrators read; the organization scope is chosen next to it on the
        // role screen ("Create projects — own organization and child organizations"). Keys stay stable.
        $registry->module('projects', [
            'view' => ['label' => 'View projects', 'description' => 'See projects where the user is an assigned participant (owner, lead, or member).'],
            'view_all' => ['label' => 'View all projects', 'description' => 'View any project across the company without being an assigned member.', 'sensitive' => true],
            'create' => ['label' => 'Create projects', 'description' => 'Create a project. The owning organization must be within the chosen scope.'],
            'update' => ['label' => 'Edit projects', 'description' => 'Change project details, milestones and deliverables.'],
            'manage_members' => ['label' => 'Manage project members', 'description' => 'Add and remove members. Outside the widest scope, people must belong to the owning or a participating organization.'],
            'manage_access' => ['label' => 'Manage project access', 'description' => 'Change visibility, owner, lead and participating organizations. Needs matching view scope.', 'sensitive' => true],
            'change_status' => ['label' => 'Change project status', 'description' => 'Move a project through its workflow.'],
            'approve_status' => ['label' => 'Approve project status changes', 'description' => 'Make status changes the workflow marks as needing approval (for example completion). Needs matching view scope.', 'sensitive' => true],
            'archive' => ['label' => 'Archive and restore projects', 'description' => 'Archive a project or bring it back.'],
            'view_documents' => ['label' => 'View project documents', 'description' => 'View and download project documents.', 'sensitive' => true],
            'manage_documents' => ['label' => 'Manage project documents', 'description' => 'Upload and remove project documents.'],
            'manage_risks' => ['label' => 'Manage project risks', 'description' => 'Log, update, close and archive project risks.'],
            'manage_settings' => ['label' => 'Manage project settings', 'description' => 'Manage project risk categories and project configuration.'],
            'manage_scope' => ['label' => 'Request project scope changes', 'description' => 'Raise and withdraw scope-change requests.'],
            'approve_scope' => ['label' => 'Approve project scope changes', 'description' => 'Approve or reject scope-change requests raised by someone else. Needs matching view scope.', 'sensitive' => true],
            'escalate_tasks' => ['label' => 'Share projects & tasks with Operations', 'description' => 'Share projects or tasks to the Operations Monitoring board as-is or with a curated title and note without modifying the original record.'],
            'review_escalations' => ['label' => 'Monitor shared projects & tasks (Ops Oversight)', 'description' => 'Access the Operations Monitoring board across teams/departments, see live task/project status and assignees, acknowledge items, and ask Project Leads for info.'],
        ]);

        $scopes->register(new ProjectMemberScope);
        $scopes->register(new ProjectManagerScope);

        // Who owns, leads, belongs to or participates in a project changes what people can reach: drop the cache.
        foreach ([Project::class, ProjectMember::class, ProjectOrganization::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
