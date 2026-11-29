<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.categories_manage') ?? false;
    }

    public function rules(): array
    {
        $category = $this->route('category');
        $categoryId = $category?->getKey();

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('inventory_categories', 'name')->ignore($categoryId),
            ],
            'code' => [
                'required',
                'string',
                'max:4',
                'regex:/^[a-z0-9]+$/i',
                Rule::unique('inventory_categories', 'code')->ignore($categoryId),
            ],
            'track_individually' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
