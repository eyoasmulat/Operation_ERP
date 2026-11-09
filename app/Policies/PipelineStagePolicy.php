<?php

namespace App\Policies;

use App\Models\PipelineStage;
use App\Models\User;

class PipelineStagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.view') || $user->can('crm_settings.manage');
    }

    public function view(User $user, PipelineStage $stage): bool
    {
        return $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.view') || $user->can('crm_settings.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.manage');
    }

    public function update(User $user, PipelineStage $stage): bool
    {
        return $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.manage');
    }

    public function delete(User $user, PipelineStage $stage): bool
    {
        return $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.manage');
    }

    public function manage(User $user): bool
    {
        return $user->can('crm_opportunities.manage_settings') || $user->can('crm_settings.manage');
    }
}
