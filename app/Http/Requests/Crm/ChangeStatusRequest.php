<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by leads and customers. Ownership is checked in the controller with
 * the record's Policy; whether the move is allowed is checked by
 * App\Services\StatusTransitions.
 */
class ChangeStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'max:50'],
            'disqualification_reason' => ['nullable', 'string', 'max:100'],
            'qualification_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
