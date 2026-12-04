<?php

namespace App\Http\Requests\Inventory;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use App\Models\InventoryItem;
use App\Models\InventoryUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateInventoryItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof InventoryItem
            && ($this->user()?->can('update', $item) ?? false);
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
            'material_type_id' => [
                'nullable',
                'integer',
                Rule::exists('inventory_material_types', 'id')->where('is_active', true),
            ],
            'unit' => ['required', 'string', Rule::in($units)],
            'reorder_level' => ['nullable', 'numeric', 'gte:0'],
            'max_stock_level' => ['nullable', 'numeric', 'gte:0'],
            'expiry_date' => ['nullable', 'date'],
            'brand' => ['nullable', 'string', 'max:150'],
            'condition' => ['nullable', 'string', Rule::in(array_map(fn (ItemCondition $c): string => $c->value, ItemCondition::cases()))],
            'item_status' => ['nullable', 'string', Rule::in(array_map(fn (ItemStatus $s): string => $s->value, ItemStatus::cases()))],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:4096'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,txt,csv,zip', 'max:10240'],
            'remove_document' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<mixed> */
    public function after(): array
    {
        return [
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
