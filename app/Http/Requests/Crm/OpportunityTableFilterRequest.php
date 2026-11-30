<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class OpportunityTableFilterRequest extends FormRequest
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
            'stage' => ['nullable'],
            'status' => ['nullable', 'string'],
            'owner_id' => ['nullable', 'integer'],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
            'close_date_from' => ['nullable', 'date_format:Y-m-d'],
            'close_date_to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     stage_id?: ?int,
     *     opportunity_status?: ?string,
     *     owner_id?: ?int,
     *     close_date_from?: ?string,
     *     close_date_to?: ?string
     * }
     */
    public function filters(): array
    {
        $status = (string) $this->query('status', '');
        $stage = is_numeric($status) ? $status : $this->query('stage');
        $stageId = is_numeric($stage) ? (int) $stage : null;

        return [
            'stage_id' => $stageId,
            'opportunity_status' => in_array($status, ['open', 'won', 'lost'], true) ? $status : null,
            'owner_id' => $this->integer('owner_id') ?: null,
            'organizational_unit_id' => $this->integer('organizational_unit_id') ?: null,
            'close_date_from' => filled($this->query('close_date_from')) ? (string) $this->query('close_date_from') : null,
            'close_date_to' => filled($this->query('close_date_to')) ? (string) $this->query('close_date_to') : null,
        ];
    }
}
