<?php

namespace App\Http\Requests\Crm;

class UpdateCustomerRequest extends StoreCustomerRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('customer')) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = parent::rules();

        // The organization is fixed once the customer exists.
        unset($rules['organization_name']);

        return $rules;
    }
}
