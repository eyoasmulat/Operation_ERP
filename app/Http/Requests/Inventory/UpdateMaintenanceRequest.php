<?php

namespace App\Http\Requests\Inventory;

use App\Enums\ItemCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMaintenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.maintenance_manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'in:start,complete,cancel'],
            'work_performed' => ['nullable', 'string', 'max:2000'],
            'condition' => ['nullable', Rule::enum(ItemCondition::class)],
            'retire' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
