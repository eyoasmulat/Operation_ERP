<?php

namespace App\Http\Requests\Crm;

class UpdateOpportunityRequest extends StoreOpportunityRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('opportunity')) ?? false;
    }
}
