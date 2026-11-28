<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Stringable;

/*
|--------------------------------------------------------------------------
| The schedule
|--------------------------------------------------------------------------
|
| Read by `php artisan schedule:run` or `php artisan schedule:work`.
| Background process supervision is managed via deploy/queue-worker/install-worker.sh
| (or documented in DEPLOYMENT.md). Every scheduled entry:
|
| - ticks at the cadence justified below;
| - runs withoutOverlapping() and onOneServer(), so slow runs or multi-server
|   setups sharing cache_locks cannot double-execute, double-notify, or race;
| - fails loudly: non-zero exits log "Scheduled task failed: …" with captured
|   command output to storage/logs/laravel.log rather than failing silently.
|
*/

/**
 * The failure callback every entry registers: log the task, the exit code
 * and whatever the command printed before it died.
 *
 * The Stringable $output parameter is what makes the scheduler capture the
 * run's output to storage/logs/schedule-*.log.
 */
$failLoudly = static function (string $task): Closure {
    return static function (Event $event, Stringable $output) use ($task): void {
        Log::error('Scheduled task failed: '.$task, [
            'command' => $event->command,
            'exit_code' => $event->exitCode,
            'output' => trim((string) $output),
        ]);
    };
};

// CRM follow-ups: evaluates pending follow-ups and due reminders.
Schedule::command('crm:dispatch-follow-ups')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('crm:dispatch-follow-ups'));

// Checklist reminders: scans onboarding, lead and project checklists.
Schedule::command('crm:dispatch-checklist-reminders')
    ->dailyAt('07:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('crm:dispatch-checklist-reminders'));

// Recurring task generation.
Schedule::command('tasks:generate-recurring')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('tasks:generate-recurring'));

// Ticket SLA checks.
Schedule::command('tickets:check-sla')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('tickets:check-sla'));

// Auto-close resolved tickets.
Schedule::command('tickets:auto-close-resolved')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('tickets:auto-close-resolved'));

// Workflow escalations.
Schedule::command('workflow:process-escalations')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('workflow:process-escalations'));

// System notification reminders.
Schedule::command('notifications:dispatch-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('notifications:dispatch-reminders'));

// Security and audit alert evaluations.
Schedule::command('audit:evaluate-alerts')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('audit:evaluate-alerts'));

// Export file pruning.
Schedule::command('exports:prune --hours=24')
    ->daily()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('exports:prune --hours=24'));

/*
|--------------------------------------------------------------------------
| HR ATTENDANCE
|--------------------------------------------------------------------------
|
| Automatically generates absent attendance records after the employee's
| assigned work schedule has ended.
|
| The command must check:
| - Employee's effective work schedule.
| - Working days and holidays.
| - Overnight shifts.
| - Existing attendance records.
| - Approved full-day leave.
| - Employee employment dates.
|
| It must never overwrite existing clock or manual attendance records.
|
*/

Schedule::command('attendance:mark-absent')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('attendance:mark-absent'));
