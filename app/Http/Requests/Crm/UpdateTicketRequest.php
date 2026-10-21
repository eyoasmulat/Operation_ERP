<?php

namespace App\Http\Requests\Crm;

use App\Enums\TicketStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
