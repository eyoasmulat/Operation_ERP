<?php

namespace App\Http\Requests\Projects;

use Illuminate\Foundation\Http\FormRequest;

class ProjectTableFilterRequest extends FormRequest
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
            'unit' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'open' => ['nullable', 'boolean'],
            'risk' => ['nullable', 'boolean'],
            'archived' => ['nullable', 'boolean'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     priority?: ?string,
     *     unit?: ?int,
     *     mine?: bool,
     *     open?: bool,
     *     risk?: bool,
     *     archived?: bool
     * }
     */
    public function filters(): array
    {
        return [
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'priority' => filled($this->query('priority')) && $this->query('priority') !== 'all' ? (string) $this->query('priority') : null,
            'unit' => $this->integer('unit') ?: null,
            'mine' => $this->boolean('mine'),
            'open' => $this->boolean('open'),
            'risk' => $this->boolean('risk'),
            'archived' => $this->boolean('archived'),
        ];
    }
}
