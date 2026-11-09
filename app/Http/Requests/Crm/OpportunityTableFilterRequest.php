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
            'status' => ['nullable'],
            'owner_id' => ['nullable', 'integer'],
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
     *     owner_id?: ?int,
     *     close_date_from?: ?string,
     *     close_date_to?: ?string
     * }
     */
    public function filters(): array
    {
        $stage = $this->query('status') ?: $this->query('stage');
        $stageId = is_numeric($stage) ? (int) $stage : null;

        return [
            'stage_id' => $stageId,
            'owner_id' => $this->integer('owner_id') ?: null,
            'close_date_from' => filled($this->query('close_date_from')) ? (string) $this->query('close_date_from') : null,
            'close_date_to' => filled($this->query('close_date_to')) ? (string) $this->query('close_date_to') : null,
        ];
    }
}

