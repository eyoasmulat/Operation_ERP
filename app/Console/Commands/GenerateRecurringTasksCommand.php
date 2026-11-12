<?php

namespace App\Console\Commands;

use App\Services\Tasks\TaskService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class GenerateRecurringTasksCommand extends Command
{
    protected $signature = 'tasks:generate-recurring {--date= : The date to run recurrence checks for (YYYY-MM-DD)}';

    protected $description = 'Spawn new task instances from scheduled recurring tasks that are due.';

    public function handle(TaskService $taskService): int
    {
        $dateParam = $this->option('date');
        $asOf = $dateParam ? Carbon::parse((string) $dateParam) : Carbon::today();

        $this->info("Checking recurring tasks for {$asOf->toDateString()}...");

        $spawned = $taskService->generateRecurringInstances($asOf);

        $this->info("Generated {$spawned->count()} recurring task instance(s).");

        return self::SUCCESS;
    }
}
