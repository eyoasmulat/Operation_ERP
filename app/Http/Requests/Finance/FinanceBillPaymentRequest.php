<?php

namespace App\Http\Requests\Finance;

use App\Enums\Finance\PaymentMethod;
use App\Rules\OpenFiscalPeriodDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceBillPaymentRequest extends FormRequest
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
            'payment_date' => ['required', 'date_format:Y-m-d', new OpenFiscalPeriodDate],
            'amount' => ['required', 'numeric', 'min:0'],
            'withholding_amount' => ['nullable', 'numeric', 'min:0'],
            'withholding_reference' => ['nullable', 'string', 'max:120'],
            'payment_method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'payment_account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->whereNull('deleted_at')],
            'reference' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
