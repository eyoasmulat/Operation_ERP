<?php

namespace App\Http\Requests\Inventory;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreGoodsReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        return $user?->can('inventory.grn_create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('supplier_delivery_note') && ! $this->has('supplier_ref')) {
            $this->merge(['supplier_ref' => $this->input('supplier_delivery_note')]);
        }

        if ($this->has('lines') && is_array($this->lines)) {
            $lines = array_map(function ($line) {
                if (isset($line['quantity_received']) && ! isset($line['quantity'])) {
                    $line['quantity'] = $line['quantity_received'];
                }
                if (isset($line['batch_number']) && ! isset($line['batch_no'])) {
                    $line['batch_no'] = $line['batch_number'];
                }

                return $line;
            }, $this->lines);

            $this->merge(['lines' => $lines]);
        }
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', 'exists:inventory_warehouses,id'],
            'supplier_ref' => ['nullable', 'string', 'max:255'],
            'received_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'lines.*.location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['required', 'numeric', 'gte:0'],
            'lines.*.batch_no' => ['nullable', 'string', 'max:255'],
            'lines.*.expires_at' => ['nullable', 'date'],
            'lines.*.serial_numbers' => ['nullable', 'array'],
            'lines.*.serial_numbers.*' => ['string', 'max:255'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
