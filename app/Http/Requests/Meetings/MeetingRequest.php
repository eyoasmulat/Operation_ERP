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
            'crm_context_type' => ['nullable', 'string', Rule::in(['customer', 'lead', 'organization'])],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'lead_id' => ['nullable', 'integer', Rule::exists('leads', 'id')],
            'organization_id' => ['nullable', 'integer', Rule::exists('organizations', 'id')],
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
            $crm = $this->filled('crm_context_type') || $this->filled('customer_id') || $this->filled('lead_id') || $this->filled('organization_id');

            $count = ($unit ? 1 : 0) + ($project ? 1 : 0) + ($crm ? 1 : 0);

            if ($count !== 1) {
                $v->errors()->add('organizational_unit_id', 'Choose exactly one context: Department, Project, or CRM.');
                $v->errors()->add('project_id', 'Choose exactly one context: Department, Project, or CRM.');
            }

            if ($crm) {
                $type = $this->input('crm_context_type');
                if (empty($type)) {
                    $v->errors()->add('crm_context_type', 'Choose the CRM record type (Customer, Lead, or Organization).');
                } elseif ($type === 'customer' && ! $this->filled('customer_id')) {
                    $v->errors()->add('customer_id', 'Choose a customer.');
                } elseif ($type === 'lead' && ! $this->filled('lead_id')) {
                    $v->errors()->add('lead_id', 'Choose a lead.');
                } elseif ($type === 'organization' && ! $this->filled('organization_id')) {
                    $v->errors()->add('organization_id', 'Choose an organization.');
                }
            }
        });
    }
}
