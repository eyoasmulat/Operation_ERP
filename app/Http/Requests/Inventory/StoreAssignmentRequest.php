<?php

namespace App\Http\Requests\Inventory;

use App\Enums\ItemCondition;
use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'inventory_serial_id' => ['nullable', 'integer', 'exists:inventory_serials,id'],
            'quantity_assigned' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'employee_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            'assigned_at' => ['nullable', 'date'],
            'expected_return_at' => ['nullable', 'date', 'after_or_equal:today'],
            'condition_before' => ['nullable', Rule::enum(ItemCondition::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('item_id')) {
                return;
            }

            $itemId = $this->integer('item_id');
            $item = InventoryItem::query()->find($itemId);

            if ($item?->isQuantityBased() && ! $this->filled('quantity_assigned')) {
                $validator->errors()->add('quantity_assigned', 'Enter the quantity you want to assign.');
            }
        }];
    }
}
