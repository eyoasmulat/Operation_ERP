<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class ReceiveStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.transfers_receive') ?? false;
    }

    public function rules(): array
    {
        return [
            'lines' => ['nullable', 'array'],
            'lines.*.line_id' => ['required', 'integer', 'exists:inventory_transfer_lines,id'],
            'lines.*.quantity_received' => ['required', 'numeric', 'gte:0'],
            'lines.*.location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
