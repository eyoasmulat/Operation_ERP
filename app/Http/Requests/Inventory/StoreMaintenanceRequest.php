<?php

namespace App\Http\Requests\Inventory;

use App\Enums\MaintenanceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMaintenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.maintenance_manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'issue' => ['required', 'string', 'max:1000'],
            'type' => ['nullable', Rule::enum(MaintenanceType::class)],
            'reported_at' => ['nullable', 'date'],
            'technician' => ['nullable', 'string', 'max:150'],
            'technician_email' => ['nullable', 'email', 'max:150'],
            'estimated_cost' => ['nullable', 'numeric', 'gte:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
