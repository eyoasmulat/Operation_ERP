<?php

namespace App\Http\Requests\Finance;

use App\Models\FinanceTaxRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceTaxRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var FinanceTaxRate|null $taxRate */
        $taxRate = $this->route('taxRate');

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('finance_tax_rates', 'code')->ignore($taxRate?->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_type_id' => [
                'required',
                'integer',
                Rule::exists('finance_tax_types', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'is_inclusive' => ['sometimes', 'boolean'],
            'tax_account_id' => [
                'nullable',
                'integer',
                Rule::exists('finance_accounts', 'id')->whereNull('deleted_at'),
            ],
            'is_default' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
