<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class SegmentTableFilterRequest extends FormRequest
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
            'entity_type' => ['nullable', 'string', 'max:50'],
            'segment_type' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'string', 'max:10'],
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
     *     entity_type?: ?string,
     *     segment_type?: ?string,
     *     is_active?: ?string,
     * }
     */
    public function filters(): array
    {
        return array_filter([
            'entity_type' => $this->query('entity_type'),
            'segment_type' => $this->query('segment_type'),
            'is_active' => $this->query('is_active'),
        ], fn ($val) => ! is_null($val) && $val !== '' && $val !== 'all');
    }
}
