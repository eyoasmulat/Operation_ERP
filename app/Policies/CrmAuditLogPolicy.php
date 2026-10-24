<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Audit logs are read-only. */
class CrmAuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('crm_audit.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can('crm_audit.view');
    }
}
