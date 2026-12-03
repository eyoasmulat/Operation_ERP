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
 * The `Stringable $output` parameter is what makes the scheduler capture the
 * run's output (stdout and stderr) to storage/logs/schedule-*.log instead of
 * discarding it — the parameter's name and type are the signal Event::onFailure() keys on.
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

// CRM follow-ups: evaluates pending follow-ups and due reminders across
// CRM leads, opportunities, and customers, dispatching reminders to assignees.
// Hourly cadence ensures timely reminders without overwhelming email/notification queues.
Schedule::command('crm:dispatch-follow-ups')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('crm:dispatch-follow-ups'));

// CRM lead SLA & stale monitor: detects uncontacted leads past the first-response
// SLA target and active leads past the stale inactivity threshold, dispatching
// database notifications and email alerts to assignees/owners.
Schedule::command('crm:check-lead-sla')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('crm:check-lead-sla'));

// Checklist reminders: scans onboarding/lead/project checklists and dispatches
// reminders for items due today or overdue. Running daily at 07:00 delivers
// reminders to employees at the beginning of the working day.
Schedule::command('crm:dispatch-checklist-reminders')
    ->dailyAt('07:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('crm:dispatch-checklist-reminders'));

// Recurring task generation: spawns new task instances for recurring schedules
// due on the new calendar day. 01:00 execution ensures daily schedules are ready
// before staff begin work while avoiding midnight maintenance window overlap.
Schedule::command('tasks:generate-recurring')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('tasks:generate-recurring'));

// Ticket SLA checks: evaluates response and resolution deadlines across open
// tickets, flags breaches, and triggers escalation notifications. 5-minute
// cadence ensures SLA warnings and breaches are detected promptly.
Schedule::command('tickets:check-sla')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('tickets:check-sla'));

// Auto-close resolved tickets: closes tickets that have stayed in resolved
// status past the configured confirmation window without customer reopening.
Schedule::command('tickets:auto-close-resolved')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('tickets:auto-close-resolved'));

// Workflow escalations: advances stale approval steps and escalates stuck
// workflow tasks to designated backup approvers or managers. Hourly cadence
// keeps processes moving without churning state transitions.
Schedule::command('workflow:process-escalations')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('workflow:process-escalations'));

// Operations Monitoring SLA alerts: daily check for monitored projects/tasks stale
// 3+ days and Operations questions unanswered for 24h+.
Schedule::command('operations:check-monitoring-slas')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('operations:check-monitoring-slas'));

// System notification reminders: dispatches scheduled user reminders and
// notification alerts that have reached their trigger time. 15-minute cadence
// bounds reminder delivery latency to at most 15 minutes.
Schedule::command('notifications:dispatch-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('notifications:dispatch-reminders'));

// Security & audit alert evaluations: analyzes audit logs against defined alert
// rules (e.g. brute force logins, privilege escalations, suspicious exports).
// 5-minute cadence minimizes detection lag for security anomalies.
Schedule::command('audit:evaluate-alerts')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('audit:evaluate-alerts'));

// Export file pruning: purges generated temporary export files (CSV/Excel)
// older than 24 hours. Daily midnight run frees storage space while giving
// users ample time to download requested export batches.
Schedule::command('exports:prune --hours=24')
    ->daily()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('exports:prune --hours=24'));

// Finance due & overdue reminders: notifies Finance staff about overdue AR
// invoices and upcoming/overdue AP vendor bills (deduped by milestone).
Schedule::command('finance:dispatch-due-reminders')
    ->dailyAt('07:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('finance:dispatch-due-reminders'));

// Evaluate the saved local send time each minute so changing it does not require
// rebuilding the scheduler's event list or restarting long-running schedulers.
Schedule::command('executive-digest:dispatch')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('executive-digest:dispatch'));

// Daily employee morning briefings via Telegram & WhatsApp (personalized per user permissions).
Schedule::command('messaging:dispatch-morning-briefings')
    ->dailyAt((string) config('messaging.morning_briefing.send_at', '07:30'))
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure($failLoudly('messaging:dispatch-morning-briefings'));
