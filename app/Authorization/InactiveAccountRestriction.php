<?php

namespace App\Authorization;

use App\Models\User;

final class InactiveAccountRestriction implements MandatoryRestriction
{
    public function denialReason(User $user, string $permission): ?string
    {
        return $user->isDeactivated() ? 'account is deactivated' : null;
    }
}
