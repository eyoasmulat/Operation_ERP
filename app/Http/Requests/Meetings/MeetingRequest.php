<?php

namespace App\Http\Requests\Meetings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class MeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $activeUser = Rule::exists('users', 'id')->whereNull('deactivated_at');
        $roles = (array) config('meetings.participant_roles');

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'organizational_unit_id' => [
                'nullable',
                'integer',
                Rule::exists('organizational_units', 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'organizer_user_id' => ['nullable', 'integer', $activeUser],
            'agenda' => ['nullable', 'string', 'max:20000'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'decisions' => ['nullable', 'string', 'max:20000'],
            'participants' => ['nullable', 'array'],
            'participants.*.user_id' => ['required', 'integer', $activeUser],
            'participants.*.role' => ['nullable', Rule::in($roles)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $unit = $this->filled('organizational_unit_id');
            $project = $this->filled('project_id');

            if ($unit === $project) {
                $v->errors()->add('organizational_unit_id', 'Choose either an organizational unit or a project, not both or neither.');
                $v->errors()->add('project_id', 'Choose either an organizational unit or a project, not both or neither.');
            }
        });
    }
}
