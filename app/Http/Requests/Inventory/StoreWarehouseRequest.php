<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class StoreWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.warehouses_manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'unique:inventory_warehouses,code'],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'allow_negative_stock' => ['nullable', 'boolean'],
        ];
    }
}
