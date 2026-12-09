<?php

namespace App\Http\Requests\Inventory;

use App\Models\InventoryItem;
use App\Models\InventoryUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInventoryItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', InventoryItem::class) ?? false;
    }

    public function rules(): array
    {
        $units = config('inventory.units', []);
        if (Schema::hasTable('inventory_units')) {
            $units = array_values(array_unique(array_merge(
                $units,
                InventoryUnit::query()->where('is_active', true)->pluck('name')->all(),
            )));
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => [
                'required',
                'integer',
                Rule::exists('inventory_categories', 'id')->where('is_active', true),
            ],
            'material_type_id' => [
                'nullable',
                'integer',
                Rule::exists('inventory_material_types', 'id')->where('is_active', true),
            ],
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('inventory_warehouses', 'id')->where('is_active', true),
            ],
            'unit' => ['required', 'string', Rule::in($units)],
            'quantity' => ['required', 'numeric', 'gte:0'],
            'tracking_mode' => ['required', Rule::in(['quantity', 'serial_number'])],
            'reorder_level' => ['nullable', 'numeric', 'gte:0'],
            'max_stock_level' => ['nullable', 'numeric', 'gte:0'],
            'expiry_date' => ['nullable', 'date'],
            'brand' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:4096'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,txt,csv,zip', 'max:10240'],
            'return_to' => ['nullable', 'string', 'max:255'],
            'line_index' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<mixed> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['quantity', 'tracking_mode'])) {
                    return;
                }

                if ($this->input('tracking_mode') !== 'serial_number') {
                    return;
                }

                $quantity = filter_var($this->input('quantity'), FILTER_VALIDATE_INT);

                if ($quantity === false || $quantity < 0) {
                    $validator->errors()->add(
                        'quantity',
                        'Serial tracked items require a whole-number expected quantity of zero or more.'
                    );
                }
            },
            function (Validator $validator): void {
                $reorderLevel = $this->input('reorder_level');
                $maxStockLevel = $this->input('max_stock_level');

                if ($reorderLevel === null || $maxStockLevel === null) {
                    return;
                }

                $reorder = filter_var($reorderLevel, FILTER_VALIDATE_FLOAT);
                $max = filter_var($maxStockLevel, FILTER_VALIDATE_FLOAT);

                if ($reorder !== false && $max !== false && $reorder > $max) {
                    $validator->errors()->add(
                        'max_stock_level',
                        'Maximum stock level must be greater than or equal to reorder level.'
                    );
                }
            },
        ];
    }
}
