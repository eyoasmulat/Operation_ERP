<?php

namespace App\Policies;

use App\Models\CustomerDocument;
use App\Models\User;

class CustomerDocumentPolicy extends CrmPolicy
{
    public function download(User $user, CustomerDocument $document): bool
    {
        return $this->view($user, $document);
    }
}
