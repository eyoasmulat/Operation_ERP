<?php

namespace App\Http\Requests\Crm;

use App\Models\Lookup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->can('crm_settings.manage') || $user->can('system_settings.update'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->route('product');

        $typeRule = ['nullable', 'string', 'max:64'];
        if (Schema::hasTable('lookups') && ($codes = Lookup::valuesFor('product_types')) !== []) {
            if ($product?->type && ! in_array($product->type, $codes, true)) {
                $codes[] = $product->type;
            }
            $typeRule = ['nullable', 'string', Rule::in($codes)];
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('products', 'sku')->ignore($product),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => $typeRule,
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
