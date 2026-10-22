<?php

namespace App\Policies;

use App\Authorization\CrmAccess;
use App\Models\CustomerDocument;
use App\Models\User;

/** Documents follow the customer they belong to, plus their own sensitive permissions. */
class CustomerDocumentPolicy
{
    public function __construct(private readonly CrmAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('crm_customers.view_documents');
    }

    public function view(User $user, CustomerDocument $document): bool
    {
        return $document->customer !== null
            && $this->access->allows($user, 'crm_customers.view_documents', $document->customer);
    }

    public function download(User $user, CustomerDocument $document): bool
    {
        return $this->view($user, $document);
    }

    public function create(User $user): bool
    {
        return $user->can('crm_customers.manage_documents');
    }

    public function delete(User $user, CustomerDocument $document): bool
    {
        return $document->customer !== null
            && $this->access->allows($user, 'crm_customers.manage_documents', $document->customer);
    }
}
