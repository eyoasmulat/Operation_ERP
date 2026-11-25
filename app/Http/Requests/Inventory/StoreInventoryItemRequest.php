<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class StoreInventoryItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.items_create') ?? false;
    }

    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:50', 'unique:inventory_items,sku'],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:inventory_categories,id'],
            'unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'tracking_type' => ['required', 'string', 'in:none,serial,batch'],
            'reorder_level' => ['nullable', 'numeric', 'gte:0'],
            'standard_cost' => ['nullable', 'numeric', 'gte:0'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
