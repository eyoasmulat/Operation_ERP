<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class CrmTicketTableFilterRequest extends FormRequest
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
            'channel' => ['nullable', 'string', 'max:50'],
            'sla_status' => ['nullable', 'string', 'max:50'],
            'customer_id' => ['nullable', 'integer'],
            'search' => ['nullable'],
            'search.value' => ['nullable', 'string', 'max:255'],
            'draw' => ['nullable', 'integer'],
            'start' => ['nullable', 'integer'],
            'length' => ['nullable', 'integer'],
            'format' => ['nullable', 'string', 'in:csv,xlsx'],
            'sort' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     priority?: ?string,
     *     channel?: ?string,
     *     sla_status?: ?string,
     *     customer_id?: ?int,
     *     search?: ?string,
     * }
     */
    public function filters(): array
    {
        $search = $this->input('search.value');
        if (! is_string($search) || $search === '') {
            $search = is_string($this->input('search')) ? $this->input('search') : null;
        }

        return array_filter([
            'status' => $this->query('status'),
            'priority' => $this->query('priority'),
            'channel' => $this->query('channel'),
            'sla_status' => $this->query('sla_status'),
            'customer_id' => $this->integer('customer_id') ?: null,
            'search' => $search,
        ], fn ($val) => ! is_null($val) && $val !== '' && $val !== 'all');
    }
}
