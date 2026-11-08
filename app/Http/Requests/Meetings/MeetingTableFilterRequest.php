<?php

namespace App\Http\Requests\Meetings;

use Illuminate\Foundation\Http\FormRequest;

class MeetingTableFilterRequest extends FormRequest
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
            'project' => ['nullable', 'integer'],
            'unit' => ['nullable', 'integer'],
            'task' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     project?: ?int,
     *     unit?: ?int,
     *     task?: ?int,
     *     mine?: bool,
     *     month?: ?string
     * }
     */
    public function filters(): array
    {
        return [
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'project' => $this->filled('project') ? (int) $this->query('project') : null,
            'unit' => $this->filled('unit') ? (int) $this->query('unit') : null,
            'task' => $this->filled('task') ? (int) $this->query('task') : null,
            'mine' => $this->boolean('mine'),
            'month' => filled($this->query('month')) ? (string) $this->query('month') : null,
        ];
    }
}
