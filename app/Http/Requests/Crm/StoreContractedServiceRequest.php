<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContractedServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_plan_id' => [
                'nullable',
                'integer',
                Rule::exists('product_plans', 'id')->where(fn ($q) => $q->where('product_id', $this->input('product_id'))),
            ],
            'status' => ['required', Rule::in(['active', 'pending', 'suspended', 'expired', 'cancelled'])],
            'billing_cycle' => ['nullable', Rule::in(['one_time', 'monthly', 'quarterly', 'yearly'])],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'next_billing_date' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'contract_reference' => ['nullable', 'string', 'max:100'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['nullable', 'numeric', 'min:0.01', 'max:999999'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
