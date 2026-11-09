<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class ActivityTableFilterRequest extends FormRequest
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
            'type' => ['nullable', 'string', 'max:50'],
            'assigned_to_id' => ['nullable', 'integer'],
            'due_from' => ['nullable', 'date_format:Y-m-d'],
            'due_to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     type?: ?string,
     *     assigned_to_id?: ?int,
     *     due_from?: ?string,
     *     due_to?: ?string
     * }
     */
    public function filters(): array
    {
        return [
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'type' => filled($this->query('type')) && $this->query('type') !== 'all' ? (string) $this->query('type') : null,
            'assigned_to_id' => $this->integer('assigned_to_id') ?: null,
            'due_from' => filled($this->query('due_from')) ? (string) $this->query('due_from') : null,
            'due_to' => filled($this->query('due_to')) ? (string) $this->query('due_to') : null,
        ];
    }
}

