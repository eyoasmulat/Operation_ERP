<?php

namespace App\Http\Requests\Crm;

use App\Enums\CustomerStatus;
use App\Models\Lookup;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends StoreCustomerRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('customer')) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $statusRule = Rule::enum(CustomerStatus::class);
        if (Schema::hasTable('lookups') && ($codes = Lookup::valuesFor('customer_account_statuses')) !== []) {
            $statusRule = Rule::in($codes);
        }

        return [
            'status' => ['required', $statusRule],
            'notes' => ['nullable', 'string', 'max:5000'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'custom_fields' => ['nullable', 'array'],
        ];
    }
}
