<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class CampaignLeadTableFilterRequest extends FormRequest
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
            'member_status' => ['nullable', 'string', 'max:50'],
            'touch_type' => ['nullable', 'string', 'max:50'],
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
     *     member_status?: ?string,
     *     touch_type?: ?string,
     * }
     */
    public function filters(): array
    {
        return array_filter([
            'member_status' => $this->query('member_status'),
            'touch_type' => $this->query('touch_type'),
        ], fn ($val) => ! is_null($val) && $val !== '' && $val !== 'all');
    }
}
