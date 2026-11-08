<?php

namespace App\Http\Requests\Employees;

use Illuminate\Foundation\Http\FormRequest;

class EmployeeTableFilterRequest extends FormRequest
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
            'unit' => ['nullable', 'integer'],
            'archived' => ['nullable', 'boolean'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     unit?: ?int,
     *     archived?: bool
     * }
     */
    public function filters(): array
    {
        return [
            'status' => $this->filled('status') ? trim((string) $this->query('status')) : null,
            'unit' => $this->integer('unit') ?: null,
            'archived' => $this->boolean('archived'),
        ];
    }
}
