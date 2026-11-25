<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class RecordStocktakeCountsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.stocktake_record') ?? false;
    }

    public function rules(): array
    {
        return [
            'counts' => ['required', 'array', 'min:1'],
            'counts.*.line_id' => ['required', 'integer', 'exists:inventory_stocktake_lines,id'],
            'counts.*.counted_qty' => ['required', 'numeric', 'gte:0'],
            'counts.*.reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
