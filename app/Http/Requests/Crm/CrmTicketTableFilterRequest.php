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
            'queue' => ['nullable', 'string', 'max:50'],
            'unassigned' => ['nullable'],
            'owner' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'priority' => ['nullable', 'string', 'max:50'],
            'channel' => ['nullable', 'string', 'max:50'],
            'sla_status' => ['nullable', 'string', 'max:50'],
            'customer_id' => ['nullable', 'integer'],
            'organization_id' => ['nullable', 'integer'],
            'category' => ['nullable', 'integer'],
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
     *     queue?: ?string,
     *     unassigned?: ?bool,
     *     owner?: ?string,
     *     status?: ?string,
     *     priority?: ?string,
     *     channel?: ?string,
     *     sla_status?: ?string,
     *     customer_id?: ?int,
     *     organization_id?: ?int,
     *     category?: ?int,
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
            'queue' => $this->query('queue'),
            'unassigned' => $this->boolean('unassigned') ? true : null,
            'owner' => $this->query('owner'),
            'status' => $this->query('status'),
            'priority' => $this->query('priority'),
            'channel' => $this->query('channel'),
            'sla_status' => $this->query('sla_status'),
            'customer_id' => $this->integer('customer_id') ?: null,
            'organization_id' => $this->integer('organization_id') ?: null,
            'category' => $this->integer('category') ?: null,
            'search' => $search,
        ], fn ($val) => ! is_null($val) && $val !== '' && $val !== 'all');
    }
}
