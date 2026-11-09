<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class OrganizationTableFilterRequest extends FormRequest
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
            'industry' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     industry?: ?string,
     *     city?: ?string,
     *     created_from?: ?string,
     *     created_to?: ?string
     * }
     */
    public function filters(): array
    {
        return [
            'industry' => filled($this->query('industry')) ? (string) $this->query('industry') : null,
            'city' => filled($this->query('city')) ? (string) $this->query('city') : null,
            'created_from' => filled($this->query('created_from')) ? (string) $this->query('created_from') : null,
            'created_to' => filled($this->query('created_to')) ? (string) $this->query('created_to') : null,
        ];
    }
}

