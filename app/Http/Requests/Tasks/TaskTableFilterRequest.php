<?php

namespace App\Http\Requests\Tasks;

use Illuminate\Foundation\Http\FormRequest;

class TaskTableFilterRequest extends FormRequest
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
            'project' => ['nullable', 'integer'],
            'unit' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'awaiting' => ['nullable', 'boolean'],
            'open' => ['nullable', 'boolean'],
            'deadline' => ['nullable', 'string', 'in:overdue,soon'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     priority?: ?string,
     *     project?: ?int,
     *     unit?: ?int,
     *     mine?: bool,
     *     awaiting?: bool,
     *     open?: bool,
     *     deadline?: ?string
     * }
     */
    public function filters(): array
    {
        return [
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'priority' => filled($this->query('priority')) && $this->query('priority') !== 'all' ? (string) $this->query('priority') : null,
            'project' => $this->integer('project') ?: null,
            'unit' => $this->integer('unit') ?: null,
            'mine' => $this->boolean('mine'),
            'awaiting' => $this->boolean('awaiting'),
            'open' => $this->boolean('open'),
            'deadline' => filled($this->query('deadline')) ? (string) $this->query('deadline') : null,
        ];
    }
}
