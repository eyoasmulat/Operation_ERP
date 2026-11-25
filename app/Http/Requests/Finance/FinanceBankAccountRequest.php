<?php

namespace App\Http\Requests\Finance;

use App\Models\FinanceBankAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceBankAccountRequest extends FormRequest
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
        /** @var FinanceBankAccount|null $bankAccount */
        $bankAccount = $this->route('bankAccount');

        return [
            'account_code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('finance_bank_accounts', 'account_code')->ignore($bankAccount?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'bank_name' => ['required', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'max:64'],
            'branch' => ['nullable', 'string', 'max:120'],
            'gl_account_id' => ['required', 'integer', Rule::exists('finance_accounts', 'id')->whereNull('deleted_at')],
            'currency' => ['nullable', 'string', 'size:3'],
            'opening_balance' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
