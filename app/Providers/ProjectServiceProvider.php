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
            'view' => 'View projects — role scope: all organizations, own organization and descendants, own organization only, or own records',
            'create' => 'Create projects — target organization must be within the role scope',
            'update' => 'Edit projects — limited by view access and the role scope',
            'manage_members' => 'Manage project members — limited by view access and the role scope',
            'manage_access' => 'Manage project access and participating organizations — requires matching visibility',
            'change_status' => 'Change project status — limited by view access and the role scope',
            'archive' => 'Archive and restore projects — limited by view access and the role scope',
            'view_documents' => ['description' => 'View and download project documents — limited by project visibility', 'sensitive' => true],
            'manage_documents' => 'Manage project documents — limited by view access and the role scope',
            'manage_risks' => 'Create, update and close project risks within the permitted project scope',
            'manage_scope' => 'Request and approve project scope changes within the permitted project scope',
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
