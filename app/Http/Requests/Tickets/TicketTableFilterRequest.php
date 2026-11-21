<?php

namespace App\Http\Requests\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class TicketTableFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'max:50'],
            'workflow_area' => ['nullable', 'string', 'in:bpo,project,department'],
            'priority' => ['nullable', 'string', 'max:50'],
            'severity' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'integer'],
            'kind' => ['nullable', 'string', 'max:50'],
            'project' => ['nullable', 'integer'],
            'task' => ['nullable', 'integer'],
            'customer' => ['nullable', 'integer'],
            'unit' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'open' => ['nullable', 'boolean'],
            'deadline' => ['nullable', 'string', 'in:overdue'],
            'category' => ['nullable', 'integer'],
            'assignee' => ['nullable', 'integer'],
            'sla_status' => ['nullable', 'string', 'in:breached,near_breach,within_sla'],
            'field_filters' => ['nullable', 'array'],
            'field_filters.*' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     priority?: ?string,
     *     severity?: ?string,
     *     type?: ?int,
     *     kind?: ?string,
     *     project?: ?int,
     *     task?: ?int,
     *     customer?: ?int,
     *     unit?: ?int,
     *     mine?: bool,
     *     open?: bool,
     *     deadline?: ?string,
     *     category?: ?int,
     *     assignee?: ?int,
     *     sla_status?: ?string,
     *     field_filters?: array<int|string, mixed>
     * }
     */
    public function filters(): array
    {
        $rawFieldFilters = $this->query('field_filters');
        $fieldFilters = [];
        if (is_array($rawFieldFilters)) {
            foreach ($rawFieldFilters as $defId => $val) {
                $trimmed = is_string($val) ? trim($val) : '';
                if ($trimmed !== '' && is_numeric($defId)) {
                    $fieldFilters[(int) $defId] = $trimmed;
                }
            }
        }

        return [
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'workflow_area' => filled($this->query('workflow_area')) && $this->query('workflow_area') !== 'all' ? (string) $this->query('workflow_area') : null,
            'priority' => filled($this->query('priority')) && $this->query('priority') !== 'all' ? (string) $this->query('priority') : null,
            'severity' => filled($this->query('severity')) && $this->query('severity') !== 'all' ? (string) $this->query('severity') : null,
            'type' => $this->integer('type') ?: null,
            'kind' => filled($this->query('kind')) && $this->query('kind') !== 'all' ? (string) $this->query('kind') : null,
            'project' => $this->integer('project') ?: null,
            'task' => $this->integer('task') ?: null,
            'customer' => $this->integer('customer') ?: null,
            'unit' => $this->integer('unit') ?: null,
            'mine' => $this->boolean('mine'),
            'open' => $this->boolean('open'),
            'deadline' => filled($this->query('deadline')) ? (string) $this->query('deadline') : null,
            'category' => $this->integer('category') ?: null,
            'assignee' => $this->integer('assignee') ?: null,
            'sla_status' => filled($this->query('sla_status')) && $this->query('sla_status') !== 'all' ? (string) $this->query('sla_status') : null,
            'field_filters' => $fieldFilters,
        ];
    }
}
