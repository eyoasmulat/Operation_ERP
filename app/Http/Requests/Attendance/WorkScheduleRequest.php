<?php

namespace App\Http\Requests\Attendance;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and update a work schedule. Authorization is on the route (attendance.manage_schedules).
 */
class WorkScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $current = $this->route('schedule');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('work_schedules', 'name')->ignore($current)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'working_days' => ['required', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['integer', 'between:1,7', 'distinct'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'break_minutes' => [
                'required', 'integer', 'min:0', 'max:480',
                // A scheduled break has to fit inside the shift.
                function (string $attribute, mixed $value, Closure $fail): void {
                    $start = $this->input('start_time');
                    $end = $this->input('end_time');

                    $wellFormed = is_string($start) && is_string($end)
                        && preg_match('/^\d{2}:\d{2}$/', $start) === 1
                        && preg_match('/^\d{2}:\d{2}$/', $end) === 1;

                    if (! $wellFormed) {
                        return;
                    }

                    [$sh, $sm] = array_map('intval', explode(':', $start));
                    [$eh, $em] = array_map('intval', explode(':', $end));
                    $length = (($eh * 60 + $em) - ($sh * 60 + $sm) + 1440) % 1440;

                    if ($length > 0 && (int) $value >= $length) {
                        $fail('The scheduled break must be shorter than the shift.');
                    }
                },
            ],
        ];
    }
}
