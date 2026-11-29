<?php

namespace App\Http\Requests\Inventory;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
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
        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => [
                'required',
                'integer',
                Rule::exists('inventory_categories', 'id')->where('is_active', true),
            ],
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('inventory_warehouses', 'id')->where('is_active', true),
            ],
            'unit' => ['required', 'string', Rule::in(config('inventory.units'))],
            'quantity' => ['required', 'numeric', 'gte:0'],
            'reorder_level' => ['nullable', 'numeric', 'gte:0'],
            'expiry_date' => ['nullable', 'date'],
            'brand' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:4096'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,txt,csv,zip', 'max:10240'],
        ];
    }

    /** @return array<mixed> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['category_id', 'quantity'])) {
                    return;
                }

                $category = InventoryCategory::query()->find($this->integer('category_id'));

                if (! $category?->track_individually) {
                    return;
                }

                $quantity = filter_var($this->input('quantity'), FILTER_VALIDATE_INT);

                if ($quantity === false || $quantity < 1) {
                    $validator->errors()->add(
                        'quantity',
                        'Individually managed categories require a whole-number quantity of at least 1.'
                    );
                }
            },
        ];
    }
}
