<?php

namespace App\Http\Requests\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Lookup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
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
        $typeRule = ['required', Rule::enum(ActivityType::class)];
        if (Schema::hasTable('lookups') && ($codes = Lookup::valuesFor('activity_types')) !== []) {
            $enumCases = array_column(ActivityType::cases(), 'value');
            $allowed = array_unique(array_merge($enumCases, $codes));
            $typeRule = ['required', 'string', Rule::in($allowed)];
        }

        return [
            'type' => $typeRule,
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
            'performed_by_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'meeting_mode' => ['nullable', 'string', Rule::in(['in_person', 'video', 'phone'])],
            'meeting_url' => ['nullable', 'string', 'max:2000'],
            'agenda' => ['nullable', 'string'],
            'create_host_meeting' => ['nullable', 'boolean'],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'external_attendees' => ['nullable', 'array'],
            'external_attendees.*.contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'external_attendees.*.lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'external_attendees.*.attendee_name' => ['nullable', 'string', 'max:255'],
            'external_attendees.*.attendee_email' => ['nullable', 'email', 'max:255'],
            'external_attendees.*.attendee_phone' => ['nullable', 'string', 'max:50'],
            'external_attendees.*.attendance_status' => ['nullable', 'string', Rule::in(['invited', 'confirmed', 'attended', 'no_show', 'declined'])],
            'participant_ids' => ['nullable', 'array'],
            'participant_ids.*' => ['integer', 'exists:users,id'],
            'idempotency_key' => ['required', 'string', 'max:255'],
        ];
    }
}
