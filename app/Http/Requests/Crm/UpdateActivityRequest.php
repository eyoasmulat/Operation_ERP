<?php

namespace App\Http\Requests\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CrmEntityType;
use App\Models\Lookup;
use App\Services\Crm\ActivityService;
use App\Services\Settings\SettingsService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateActivityRequest extends FormRequest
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
            'status' => ['required', Rule::enum(ActivityStatus::class)],
            'due_at' => ['nullable', 'date'],
            'outcome' => ['nullable', Rule::in(['connected', 'no_answer', 'left_voicemail', 'busy', 'wrong_number', 'completed', 'cancelled', 'rescheduled', 'no_show'])],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'location' => ['nullable', 'string', 'max:255'],
            'related_type' => ['required', Rule::enum(CrmEntityType::class)],
            'related_id' => ['required', 'integer'],
            'owner_id' => ['required', 'integer', 'exists:users,id'],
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
            'cancellation_reason' => ['nullable', 'string', 'max:1000', Rule::requiredIf($this->input('status') === 'cancelled' || $this->input('status') === ActivityStatus::Cancelled->value)],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,ppt,pptx,txt,csv'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($this->input('type') === 'meeting' && $this->filled('starts_at')) {
                $minHours = (int) app(SettingsService::class)->get('crm.meeting_min_advance_hours', config('crm.meeting_min_advance_hours', 2));
                if ($minHours > 0) {
                    $minAllowedTime = now()->addHours($minHours);
                    $startsAt = Carbon::parse($this->input('starts_at'));
                    if ($startsAt->lt($minAllowedTime)) {
                        $v->errors()->add('starts_at', "CRM meetings must be scheduled at least {$minHours} hour(s) in advance.");
                    }
                }
            }

            if ($this->filled('starts_at')) {
                $conflict = app(ActivityService::class)->findSchedulingConflict(
                    $this->all(),
                    $this->route('activity')?->id,
                    $this->input('participant_ids', [])
                );
                if ($conflict) {
                    $startTime = $conflict->starts_at?->format('M j, Y g:i A') ?? 'scheduled time';
                    $v->errors()->add('starts_at', "This time slot is locked by activity {$conflict->number} ('{$conflict->subject}') scheduled at {$startTime}. Please select an open time slot.");
                }
            }
        });
    }
}
