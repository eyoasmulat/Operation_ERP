<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

class DocumentTableFilterRequest extends FormRequest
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
            'type' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'unit' => ['nullable', 'integer'],
            'owner' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'awaiting' => ['nullable', 'boolean'],
            'expiring' => ['nullable', 'boolean'],
            'review_due' => ['nullable', 'boolean'],
            'archived_only' => ['nullable', 'boolean'],
            'project' => ['nullable', 'integer'],
            'task' => ['nullable', 'integer'],
            'ticket' => ['nullable', 'integer'],
            'employee' => ['nullable', 'integer'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     type?: ?string,
     *     category?: ?string,
     *     status?: ?string,
     *     unit?: ?int,
     *     owner?: ?int,
     *     mine?: bool,
     *     awaiting?: bool,
     *     expiring?: bool,
     *     review_due?: bool,
     *     archived_only?: bool,
     *     project?: ?int,
     *     task?: ?int,
     *     ticket?: ?int,
     *     employee?: ?int
     * }
     */
    public function filters(): array
    {
        return [
            'type' => filled($this->query('type')) && $this->query('type') !== 'all' ? (string) $this->query('type') : null,
            'category' => filled($this->query('category')) && $this->query('category') !== 'all' ? (string) $this->query('category') : null,
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'unit' => $this->filled('unit') ? (int) $this->query('unit') : null,
            'owner' => $this->filled('owner') ? (int) $this->query('owner') : null,
            'mine' => $this->boolean('mine'),
            'awaiting' => $this->boolean('awaiting'),
            'expiring' => $this->boolean('expiring'),
            'review_due' => $this->boolean('review_due'),
            'archived_only' => $this->boolean('archived_only'),
            'project' => $this->filled('project') ? (int) $this->query('project') : null,
            'task' => $this->filled('task') ? (int) $this->query('task') : null,
            'ticket' => $this->filled('ticket') ? (int) $this->query('ticket') : null,
            'employee' => $this->filled('employee') ? (int) $this->query('employee') : null,
        ];
    }
}

