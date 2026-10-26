<?php

namespace App\Http\Requests\Performance;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePerformanceReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:150'],
            'period_start' => ['sometimes', 'date'],
            'period_end' => ['sometimes', 'date', 'after_or_equal:period_start'],
            'due_date' => ['sometimes', 'date'],
            'overall_rating' => ['nullable', 'integer', 'between:1,5'],
            'manager_summary' => ['nullable', 'string', 'max:10000'],
            'manager_comments' => ['nullable', 'string', 'max:10000'],
            'ratings' => ['nullable', 'array'],
            'ratings.*.rating' => ['nullable', 'integer', 'between:1,5'],
            'ratings.*.comment' => ['nullable', 'string', 'max:2000'],
            'considerations' => ['nullable', 'array'],
            'considerations.*' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
