<?php

namespace App\Http\Requests\Inventory;

use App\Enums\ItemCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.assignments_manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('inventory_warehouses', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'employee_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            'assigned_at' => ['nullable', 'date'],
            'expected_return_at' => ['nullable', 'date', 'after_or_equal:today'],
            'condition_before' => ['nullable', Rule::enum(ItemCondition::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
