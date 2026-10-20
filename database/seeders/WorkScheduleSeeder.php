<?php

namespace Database\Seeders;

use App\Services\Attendance\WorkScheduleService;
use Illuminate\Database\Seeder;

class WorkScheduleSeeder extends Seeder
{
    public function run(): void
    {
        app(WorkScheduleService::class)->initializeDefault();
    }
}
