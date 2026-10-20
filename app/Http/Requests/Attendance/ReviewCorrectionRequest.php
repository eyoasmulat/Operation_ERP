<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

/** The reviewer's note on approving or rejecting a correction request (required when rejecting). */
class ReviewCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'review_note' => [$this->routeIs('attendance.corrections.reject') ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }
}
