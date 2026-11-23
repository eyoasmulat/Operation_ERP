<?php

namespace App\Http\Requests\Finance;

use App\Models\FinanceTaxType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceTaxTypeRequest extends FormRequest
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
        /** @var FinanceTaxType|null $taxType */
        $taxType = $this->route('taxType');

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('finance_tax_types', 'code')->ignore($taxType?->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
