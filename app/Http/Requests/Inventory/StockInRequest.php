<?php

namespace App\Http\Requests\Inventory;

use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StockInRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof InventoryItem
            && ($this->user()?->can('stockIn', $item) ?? false);
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('inventory_warehouses', 'id')],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'moved_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<mixed> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $item = $this->route('item');

                if (! $item instanceof InventoryItem || $validator->errors()->has('warehouse_id')) {
                    return;
                }

                if ((int) $this->input('warehouse_id') !== (int) $item->warehouse_id) {
                    $validator->errors()->add(
                        'warehouse_id',
                        'Stock must be received into the warehouse that currently holds this item.'
                    );
                }
            },
        ];
    }
}
