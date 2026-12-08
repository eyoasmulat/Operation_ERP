<?php

namespace App\Http\Requests\MonthlyPlans;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class MonthlyPlanReportTableFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('monthly_plans.view') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'in:draft,submitted,approved,returned'],
            'search' => ['nullable'],
        ];
    }

    /**
     * @return array{
     *     status?: ?string
     * }
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return array_filter([
            'status' => $validated['status'] ?? null,
        ], fn ($val) => $val !== null && $val !== '');
    }
}
