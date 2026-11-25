<?php

namespace App\Http\Requests\Finance;

use App\Models\FinanceExpenseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceExpenseCategoryRequest extends FormRequest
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
        /** @var FinanceExpenseCategory|null $category */
        $category = $this->route('expenseCategory');

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('finance_expense_categories', 'code')->ignore($category?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'default_account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
