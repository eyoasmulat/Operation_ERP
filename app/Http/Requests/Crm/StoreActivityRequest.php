<?php

namespace App\Http\Requests\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActivityRequest extends FormRequest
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
            'type' => ['required', Rule::enum(ActivityType::class)],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'status' => ['nullable', Rule::enum(ActivityStatus::class)],
            'due_at' => ['nullable', 'date'],
            'outcome' => ['nullable', Rule::in(['connected', 'no_answer', 'left_voicemail', 'busy', 'wrong_number', 'completed', 'cancelled', 'rescheduled', 'no_show'])],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'location' => ['nullable', 'string', 'max:255'],
            'related_type' => ['required', Rule::enum(CrmEntityType::class)],
            'related_id' => ['required', 'integer'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'participant_ids' => ['nullable', 'array'],
            'participant_ids.*' => ['integer', 'exists:users,id'],
            'idempotency_key' => ['nullable', 'string', 'max:255'],
        ];
    }
}
