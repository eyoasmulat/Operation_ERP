<?php

namespace App\Http\Requests\Crm;

use App\Models\Opportunity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Opportunity::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'customer_id' => [
                'required',
                'integer',
                // Only customers the user owns can be linked.
                Rule::exists('customers', 'id')->where('owner_id', $this->user()?->id),
            ],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'expected_close_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
