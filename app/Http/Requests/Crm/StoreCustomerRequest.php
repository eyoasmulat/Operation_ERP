<?php

namespace App\Http\Requests\Crm;

use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\Lookup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Customer::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $statusRule = Rule::enum(CustomerStatus::class);
        if (Schema::hasTable('lookups') && ($codes = Lookup::valuesFor('customer_account_statuses')) !== []) {
            $statusRule = Rule::in($codes);
        }

        return [
            'party_type' => ['required', Rule::enum(CustomerPartyType::class)],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'status' => ['nullable', $statusRule],
            'notes' => ['nullable', 'string', 'max:5000'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'custom_fields' => ['nullable', 'array'],
        ];
    }
}
