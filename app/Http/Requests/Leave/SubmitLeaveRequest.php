<?php

namespace App\Http\Requests\Leave;

use App\Models\LeaveType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Authorization is on the route (leave.request). The business rules (working days,
 * overlaps, balance, backdating, required documents) live in LeaveService.
 */
class SubmitLeaveRequest extends FormRequest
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
        $type = LeaveType::query()->find($this->input('leave_type_id'));
        $maxKb = (int) config('hr.leave.attachment_max_kb', 5120);
        $mimes = (array) config('hr.leave.attachment_mimes', ['pdf', 'jpg', 'jpeg', 'png', 'webp']);

        $attachment = [
            $type?->requires_document ? 'required' : 'nullable',
            File::types($mimes)->max($maxKb),
        ];

        return [
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'is_half_day' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'attachment' => $attachment,
        ];
    }
}
