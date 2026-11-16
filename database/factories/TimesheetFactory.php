<?php

namespace Database\Factories;

use App\Models\OrganizationalUnit;
use App\Models\Timesheet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/** @extends Factory<Timesheet> */
class TimesheetFactory extends Factory
{
    protected $model = Timesheet::class;

    public function definition(): array
    {
        $monday = Carbon::today()->startOfWeek(Carbon::MONDAY);

        return [
            'user_id' => User::factory(),
            'organizational_unit_id' => OrganizationalUnit::factory(),
            'week_start_date' => $monday->toDateString(),
            'week_end_date' => $monday->copy()->endOfWeek(Carbon::SUNDAY)->toDateString(),
            'total_hours' => 0.00,
            'status' => Timesheet::STATUS_DRAFT,
            'submitted_at' => null,
            'decided_by' => null,
            'decided_at' => null,
            'rejection_reason' => null,
            'notes' => null,
            'created_by' => null,
        ];
    }
}
