<?php

namespace App\Http\Requests\Crm;

class UpdateContactRequest extends StoreContactRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('contact')) ?? false;
    }
}
