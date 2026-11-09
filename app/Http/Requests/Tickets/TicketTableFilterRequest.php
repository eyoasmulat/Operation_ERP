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
     *     deadline?: ?string
     * }
     */
    public function filters(): array
    {
        return [
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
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
        ];
    }
}
