<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class ReceiveStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.transfers_receive') ?? false;
    }

    public function rules(): array
    {
        return [
            'quantity_received' => ['nullable', 'numeric', 'gte:0'],
        ];
    }
}
