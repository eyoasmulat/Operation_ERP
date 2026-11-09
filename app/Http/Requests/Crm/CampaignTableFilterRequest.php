<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class CampaignTableFilterRequest extends FormRequest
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
     *     type?: ?string,
     * }
     */
    public function filters(): array
    {
        return array_filter([
            'status' => $this->query('status'),
            'type' => $this->query('type'),
        ], fn ($val) => ! is_null($val) && $val !== '' && $val !== 'all');
    }
}
