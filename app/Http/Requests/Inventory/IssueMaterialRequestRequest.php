<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class IssueMaterialRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? (app()->environment('local', 'testing') ? \App\Models\User::first() : null);

        return $user?->can('inventory.requests_issue') ?? false;
    }

    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer', 'exists:inventory_material_request_lines,id'],
            'lines.*.quantity_to_issue' => ['required', 'numeric', 'gt:0'],
            'lines.*.location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'],
            'lines.*.batch_id' => ['nullable', 'integer', 'exists:inventory_batches,id'],
            'lines.*.serial_ids' => ['nullable', 'array'],
            'lines.*.serial_ids.*' => ['integer', 'exists:inventory_serials,id'],
        ];
    }
}
