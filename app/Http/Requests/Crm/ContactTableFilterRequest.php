<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class ContactTableFilterRequest extends FormRequest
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
            'organization_id' => ['nullable', 'integer'],
            'owner_id' => ['nullable', 'integer'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     organization_id?: ?int,
     *     owner_id?: ?int,
     *     created_from?: ?string,
     *     created_to?: ?string
     * }
     */
    public function filters(): array
    {
        return [
            'organization_id' => $this->integer('organization_id') ?: null,
            'owner_id' => $this->integer('owner_id') ?: null,
            'created_from' => filled($this->query('created_from')) ? (string) $this->query('created_from') : null,
            'created_to' => filled($this->query('created_to')) ? (string) $this->query('created_to') : null,
        ];
    }
}

