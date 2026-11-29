<?php

namespace App\Http\Requests\Inventory;

use App\Enums\ItemCondition;
use App\Enums\ItemStatus;
use App\Models\InventoryItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        return [
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', Rule::in(config('inventory.units'))],
            'reorder_level' => ['nullable', 'numeric', 'gte:0'],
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
}
