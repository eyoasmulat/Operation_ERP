<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueMaterialRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.requests_issue') ?? false;
    }

    public function rules(): array
    {
        $requestId = $this->route('materialRequest')?->getKey();

        return [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => [
                'required',
                'integer',
                Rule::exists('inventory_material_request_lines', 'id')->where('request_id', $requestId),
            ],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
