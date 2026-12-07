<?php

namespace App\Http\Requests\Procurement;

use App\Enums\Procurement\RequisitionPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcurementRequisitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
            'cost_center_id' => ['nullable', 'integer', 'exists:finance_cost_centers,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'preferred_vendor_id' => ['nullable', 'integer', 'exists:finance_vendors,id'],
            'needed_by_date' => ['nullable', 'date'],
            'priority' => ['required', Rule::in(array_column(RequisitionPriority::cases(), 'value'))],
            'currency' => ['required', 'string', 'size:3'],
            'justification' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_of_measure' => ['nullable', 'string', 'max:40'],
            'items.*.estimated_unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.expense_account_id' => ['nullable', 'integer', 'exists:finance_accounts,id'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
