<?php

namespace App\Http\Requests\Meetings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingActionItemRequest extends FormRequest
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
        $activeUser = Rule::exists('users', 'id')->whereNull('deactivated_at');

        return [
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'owner_user_id' => ['nullable', 'integer', $activeUser],
            'due_date' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in((array) config('meetings.action_item_statuses'))],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
