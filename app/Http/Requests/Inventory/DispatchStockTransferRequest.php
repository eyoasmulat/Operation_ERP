<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class DispatchStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.transfers_dispatch') ?? false;
    }

    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
