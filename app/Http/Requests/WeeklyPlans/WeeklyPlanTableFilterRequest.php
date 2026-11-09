<?php

namespace App\Http\Requests\WeeklyPlans;

use Illuminate\Foundation\Http\FormRequest;

class WeeklyPlanTableFilterRequest extends FormRequest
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
            'week' => ['nullable', 'string'],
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
     *     week?: ?string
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
            'week' => filled($this->query('week')) ? (string) $this->query('week') : null,
        ];
    }
}
