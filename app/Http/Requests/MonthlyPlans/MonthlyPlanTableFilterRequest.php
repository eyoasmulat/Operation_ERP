<?php

namespace App\Http\Requests\MonthlyPlans;

use Illuminate\Foundation\Http\FormRequest;

class MonthlyPlanTableFilterRequest extends FormRequest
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
            'scope' => ['nullable', 'string', 'in:all,employee,project,unit'],
            'status' => ['nullable', 'string', 'max:50'],
            'project' => ['nullable', 'integer'],
            'unit' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'past_due' => ['nullable', 'boolean'],
            'month' => ['nullable', 'string'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string,
     *     project?: ?int,
     *     unit?: ?int,
     *     mine?: bool,
     *     past_due?: bool,
     *     month?: ?string
     * }
     */
    public function filters(): array
    {
        return [
            'scope' => filled($this->query('scope')) && $this->query('scope') !== 'all' ? (string) $this->query('scope') : null,
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'project' => $this->integer('project') ?: null,
            'unit' => $this->integer('unit') ?: null,
            'mine' => $this->boolean('mine'),
            'past_due' => $this->boolean('past_due'),
            'month' => filled($this->query('month')) ? (string) $this->query('month') : null,
        ];
    }
}
