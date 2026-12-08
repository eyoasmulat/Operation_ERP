<?php

namespace App\Providers;

use App\Authorization\AccessResolver;
use App\Authorization\PermissionRegistry;
use App\Authorization\ProjectManagerScope;
use App\Authorization\ProjectMemberScope;
use App\Authorization\ScopeRegistry;
use App\Authorization\TaskScope;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

/** Registers monthly plan permissions and scopes. Run `php artisan permissions:sync` after deploy. */
class MonthlyPlanServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
    {
        $registry->module('monthly_plans', [
            'view' => 'View monthly plans (within the role\'s data scope, and always plans you own, review, or are assigned on)',
            'create' => 'Create monthly plans and define commitments',
            'update' => 'Edit draft monthly plans and their commitments',
            'approve_plan' => 'Approve or return a monthly plan before execution',
            'submit_commitment' => 'Update and submit monthly commitments',
            'review_commitment' => 'Approve or return submitted monthly commitments',
            'close' => 'Close a monthly plan, record variance, and carry work forward',
            'manage_evidence' => 'Upload and remove commitment evidence files',
            'manage_dependencies' => 'Define and maintain commitment dependencies',
            'submit_report' => 'Submit monthly performance reports to management',
            'review_report' => 'Review and approve monthly performance reports',
            'manage_settings' => 'Manage monthly commitment statuses and planning configuration',
        ]);

        $scopes->register(new TaskScope(
            'monthly_plan',
            ['monthly_plans.view', 'monthly_plans.update', 'monthly_plans.submit_commitment', 'monthly_plans.manage_evidence', 'monthly_plans.manage_dependencies', 'monthly_plans.submit_report'],
            fn (User $u) => MonthlyPlan::query()->where('owner_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'monthly_plan_reviewer',
            ['monthly_plans.view', 'monthly_plans.approve_plan', 'monthly_plans.review_commitment', 'monthly_plans.close', 'monthly_plans.manage_dependencies', 'monthly_plans.review_report'],
            fn (User $u) => MonthlyPlan::query()->where('reviewer_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'monthly_plan_assignee',
            ['monthly_plans.view', 'monthly_plans.submit_commitment', 'monthly_plans.manage_evidence', 'monthly_plans.manage_dependencies'],
            fn (User $u) => MonthlyCommitment::query()->where('assignee_user_id', $u->getKey())->pluck('monthly_plan_id')->unique()->values()->all(),
        ));

        $scopes->register(new TaskScope(
            'monthly_plan_project',
            ['monthly_plans.view'],
            fn (User $u) => (new ProjectMemberScope)->userScopeIds($u),
        ));

        $scopes->register(new TaskScope(
            'monthly_plan_project_manager',
            ['monthly_plans.view', 'monthly_plans.create', 'monthly_plans.update', 'monthly_plans.approve_plan', 'monthly_plans.review_commitment', 'monthly_plans.close', 'monthly_plans.manage_dependencies', 'monthly_plans.review_report'],
            fn (User $u) => (new ProjectManagerScope)->userScopeIds($u),
        ));

        foreach ([MonthlyPlan::class, MonthlyCommitment::class, Project::class, ProjectMember::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
