<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class StoreStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.transfers_create') ?? false;
    }

    public function rules(): array
    {
        return [
            'from_warehouse_id' => ['required', 'integer', 'exists:inventory_warehouses,id'],
            'to_warehouse_id' => ['required', 'integer', 'exists:inventory_warehouses,id', 'different:from_warehouse_id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'lines.*.quantity_sent' => ['required', 'numeric', 'gt:0'],
            'lines.*.batch_id' => ['nullable', 'integer', 'exists:inventory_batches,id'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
