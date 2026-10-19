<?php

namespace App\Authorization;

use App\Models\User;


interface MandatoryRestriction
{
    public function denialReason(User $user, string $permission): ?string;
}
