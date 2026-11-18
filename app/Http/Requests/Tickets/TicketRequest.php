<?php

namespace App\Http\Requests\Tickets;

use App\Models\Lookup;
use App\Models\TicketAttachment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketRequest extends FormRequest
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
        $creating = $this->route('ticket') === null;
        $activeUser = Rule::exists('users', 'id')->whereNull('deactivated_at');

        return [
            // The create form's workflow area tells the server which areas require a type:
            // Project & Task Delivery and Internal Operations do, BPO & Service Desk does not.
            'workflow_area' => ['sometimes', 'nullable', Rule::in(['bpo', 'project', 'department'])],
            'ticket_type_id' => [
                Rule::requiredIf(fn (): bool => ($this->input('workflow_area') ?? 'project') !== 'bpo'),
                'nullable',
                'integer',
                Rule::exists('ticket_types', 'id')->where('is_active', true),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'severity' => ['required', Rule::in(Lookup::valuesFor('ticket_severities') ?: (array) config('tickets.severities'))],
            'priority' => ['required', Rule::in(Lookup::valuesFor('ticket_priorities') ?: (array) config('tickets.priorities'))],
            'organizational_unit_id' => [
                $creating ? 'nullable' : 'sometimes',
                'nullable',
                'integer',
                Rule::exists('organizational_units', 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'task_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'owner_user_id' => ['nullable', 'integer', $activeUser],
            'reviewer_user_id' => ['nullable', 'integer', $activeUser],
            'reported_on' => [$creating ? 'nullable' : 'prohibited', 'date'],
            'target_resolution_on' => [
                'nullable',
                'date',
                $creating
                    ? 'after_or_equal:reported_on'
                    : 'after_or_equal:'.($this->route('ticket')?->reported_on?->toDateString() ?? '1900-01-01'),
            ],
            'likelihood' => ['nullable', Rule::in((array) config('tickets.likelihood'))],
            'impact' => ['nullable', Rule::in((array) config('tickets.impact'))],
            'investigation_notes' => ['nullable', 'string', 'max:10000'],
            'root_cause' => ['nullable', 'string', 'max:5000'],
            'resolution' => ['nullable', 'string', 'max:5000'],
            'closure_notes' => ['nullable', 'string', 'max:5000'],
            'first_response_due_at' => ['nullable', 'date'],
            'resolution_due_at' => ['nullable', 'date'],
            'ticket_category_id' => ['nullable', 'integer', Rule::exists('ticket_categories', 'id')->where('is_active', true)],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['integer', $activeUser],
            'field_values' => ['nullable', 'array'],
            'field_values.*' => ['nullable', 'max:2000'],
            'attachments' => [$creating ? 'nullable' : 'prohibited', 'array', 'max:10'],
            'attachments.*' => $creating ? ['file', 'max:5120', TicketAttachment::mimesRule()] : [],
        ];
    }
}
