<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class CustomerTableFilterRequest extends FormRequest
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
            'party_type' => ['nullable', 'string', 'max:50'],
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
     *     status?: ?string,
     *     party_type?: ?string,
     *     owner_id?: ?int,
     *     created_from?: ?string,
     *     created_to?: ?string
     * }
     */
    public function filters(): array
    {
        return [
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'party_type' => filled($this->query('party_type')) && $this->query('party_type') !== 'all' ? (string) $this->query('party_type') : null,
            'owner_id' => $this->integer('owner_id') ?: null,
            'created_from' => filled($this->query('created_from')) ? (string) $this->query('created_from') : null,
            'created_to' => filled($this->query('created_to')) ? (string) $this->query('created_to') : null,
        ];
    }
}

