<?php

namespace App\Http\Requests\Finance;

use App\Models\Opportunity;
use App\Rules\OpenFiscalPeriodDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceInvoiceRequest extends FormRequest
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
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'opportunity_id' => [
                'nullable',
                'integer',
                Rule::exists('opportunities', 'id')->whereNull('deleted_at'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $opportunity = Opportunity::query()
                        ->with('stage:id,is_won')
                        ->find((int) $value);

                    $isWon = $opportunity !== null
                        && ($opportunity->opportunity_status === 'won' || (bool) $opportunity->stage?->is_won);

                    if (! $isWon) {
                        $fail('Only Closed Won opportunities can be invoiced. Move this opportunity to a Won stage first.');
                    }
                },
            ],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'cost_center_id' => ['nullable', 'integer', Rule::exists('finance_cost_centers', 'id')->whereNull('deleted_at')],
            'issue_date' => ['required', 'date_format:Y-m-d', new OpenFiscalPeriodDate],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', Rule::exists('products', 'id')],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_rate_id' => ['nullable', 'integer', Rule::exists('finance_tax_rates', 'id')->whereNull('deleted_at')],
            'items.*.account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->whereNull('deleted_at')],
        ];
    }
}
