<?php

namespace App\Http\Requests\Finance;

use App\Enums\Finance\AccountType;
use App\Models\FinanceAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceAccountRequest extends FormRequest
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
        /** @var FinanceAccount|null $account */
        $account = $this->route('account');

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('finance_accounts', 'code')->ignore($account?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', Rule::enum(AccountType::class)],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('finance_accounts', 'id')->whereNull('deleted_at'),
            ],
            'currency' => ['nullable', 'string', 'size:3'],
            'is_cash_account' => ['nullable', 'boolean'],
            // Optional report-role tag: lets a user-created account join
            // tax-summary aggregation (see config finance.tax_summary_roles).
            'system_role' => [
                'nullable',
                'string',
                'max:64',
                Rule::in(config('finance.tax_summary_roles', [])),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
