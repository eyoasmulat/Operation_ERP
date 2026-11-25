<?php

namespace App\Http\Requests\Finance;

use App\Models\FinanceCostCenter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceCostCenterRequest extends FormRequest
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
        /** @var FinanceCostCenter|null $costCenter */
        $costCenter = $this->route('costCenter');

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('finance_cost_centers', 'code')->ignore($costCenter?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'organizational_unit_id' => [
                'nullable',
                'integer',
                Rule::exists('organizational_units', 'id')->whereNull('deleted_at'),
            ],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'manager_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
            'annual_budget' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
