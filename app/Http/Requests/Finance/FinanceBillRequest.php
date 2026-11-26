<?php

namespace App\Http\Requests\Finance;

use App\Models\FinanceBill;
use App\Rules\OpenFiscalPeriodDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceBillRequest extends FormRequest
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
        return [
            'vendor_id' => ['required', 'integer', Rule::exists('finance_vendors', 'id')->whereNull('deleted_at')],
            'vendor_reference' => ['nullable', 'string', 'max:120'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'cost_center_id' => ['nullable', 'integer', Rule::exists('finance_cost_centers', 'id')->whereNull('deleted_at')],
            'bill_date' => ['required', 'date_format:Y-m-d', new OpenFiscalPeriodDate],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:bill_date'],
            'billing_cycle' => ['nullable', 'string', Rule::in(FinanceBill::BILLING_CYCLES)],
            'next_bill_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:bill_date'],
            'recurring_ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:bill_date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.tax_rate_id' => ['nullable', 'integer', Rule::exists('finance_tax_rates', 'id')->whereNull('deleted_at')],
            'items.*.account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->whereNull('deleted_at')],
        ];
    }
}
