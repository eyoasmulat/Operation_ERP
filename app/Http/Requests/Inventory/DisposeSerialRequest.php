<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class DisposeSerialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.serials_manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
