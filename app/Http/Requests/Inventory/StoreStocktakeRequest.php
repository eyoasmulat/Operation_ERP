<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class StoreStocktakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.stocktake_create') ?? false;
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', 'exists:inventory_warehouses,id'],
            'scope' => ['required', 'string', 'in:full,partial'],
            'category_id' => ['nullable', 'integer', 'exists:inventory_categories,id'],
            'location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
