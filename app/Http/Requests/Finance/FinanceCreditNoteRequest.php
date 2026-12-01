<?php

namespace App\Http\Requests\Finance;

use App\Rules\OpenFiscalPeriodDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceCreditNoteRequest extends FormRequest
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
            'issue_date' => ['required', 'date_format:Y-m-d', new OpenFiscalPeriodDate],
            'subtotal' => ['required', 'numeric', 'gt:0'],
            'tax_total' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:2000'],
            'revenue_account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->whereNull('deleted_at')],
            'tax_account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->whereNull('deleted_at')],
        ];
    }
}
