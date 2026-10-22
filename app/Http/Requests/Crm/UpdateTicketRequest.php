<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Status changes go through TicketController::updateStatus so the
     * transition rules always apply.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'priority' => ['sometimes', 'required', Rule::in(['low', 'medium', 'high'])],
            'assigned_to_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
        ];
    }
}
