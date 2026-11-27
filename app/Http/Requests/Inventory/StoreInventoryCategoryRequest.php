<?php

namespace App\Http\Requests\Inventory;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreInventoryCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        return $user?->can('inventory.categories_manage') ?? true;
    }

    public function rules(): array
    {
        $categoryId = $this->route('category')?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'unique:inventory_categories,code'.($categoryId ? ",{$categoryId}" : '')],
            'parent_id' => ['nullable', 'integer', 'exists:inventory_categories,id'],
            'item_type_id' => ['nullable', 'integer', 'exists:inventory_item_types,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
