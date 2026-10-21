<?php

namespace App\Providers;

use App\Authorization\AccessResolver;
use App\Authorization\PermissionRegistry;
use App\Authorization\ProjectManagerScope;
use App\Authorization\ProjectMemberScope;
use App\Authorization\ScopeRegistry;
use App\Models\Project;
use App\Models\ProjectMember;
use Illuminate\Support\ServiceProvider;

class ProjectServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
    {
        $registry->module('projects', [
            'view' => 'View projects (within the role\'s data scope, and always the projects you own, lead or belong to)',
            'create' => 'Create projects',
            'update' => 'Edit project details, milestones, deliverables and dependencies',
            'manage_members' => 'Add and remove project members',
            'manage_access' => 'Change a project\'s owner, lead and visibility',
            'change_status' => 'Change a project\'s status',
            'archive' => 'Archive and restore finished projects',
            'view_documents' => ['description' => 'View and download project documents', 'sensitive' => true],
            'manage_documents' => 'Upload and remove project documents',
        ]);

        $scopes->register(new ProjectMemberScope);
        $scopes->register(new ProjectManagerScope);

        // Who owns, leads or belongs to a project changes what people can reach: drop the resolver's cache.
        foreach ([Project::class, ProjectMember::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
