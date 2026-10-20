<?php

namespace App\Http\Requests\Crm;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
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
        return [
            'organization_name' => ['required', 'string', 'max:255'],
            'primary_contact_id' => [
                'nullable',
                'integer',
                // Only contacts the user owns can be linked.
                Rule::exists('contacts', 'id')->where('owner_id', $this->user()?->id),
            ],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
