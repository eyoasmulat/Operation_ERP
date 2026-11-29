<?php

namespace App\Http\Requests\Inventory;

use App\Enums\ItemCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.assignments_manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'condition_after' => ['required', Rule::enum(ItemCondition::class)],
            'returned_at' => ['nullable', 'date'],
            'return_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
