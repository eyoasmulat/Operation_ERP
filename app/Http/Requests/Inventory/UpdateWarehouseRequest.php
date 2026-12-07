<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.warehouses_manage') ?? false;
    }

    public function rules(): array
    {
        $warehouseId = $this->route('warehouse')?->getKey();

        return [
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[a-z0-9-]+$/i',
                Rule::unique('inventory_warehouses', 'code')->ignore($warehouseId),
            ],
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('inventory_warehouses', 'name')->ignore($warehouseId),
            ],
            'location' => ['required', 'string', 'max:255'],
            'manager_id' => ['nullable', 'integer', 'exists:users,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'allow_negative_stock' => ['nullable', 'boolean'],
        ];
    }
}
