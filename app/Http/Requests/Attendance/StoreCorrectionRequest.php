<?php

namespace App\Http\Requests\Attendance;

use App\Models\Lookup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCorrectionRequest extends FormRequest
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
            'status' => [
                'required',
                'string',
                Rule::in(Lookup::valuesFor('attendance_statuses')),
            ],
            'check_in_at' => ['nullable', 'date'],
            'check_out_at' => ['nullable', 'date'],
            'open_break_ended_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
