<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy extends CrmPolicy
{
    protected function module(): string
    {
        return 'crm_customers';
    }

    public function viewDocuments(User $user, Customer $customer): bool
    {
        return $this->access->allows($user, 'crm_customers.view_documents', $customer);
    }

    public function manageDocuments(User $user, Customer $customer): bool
    {
        return $this->access->allows($user, 'crm_customers.manage_documents', $customer);
    }
}
