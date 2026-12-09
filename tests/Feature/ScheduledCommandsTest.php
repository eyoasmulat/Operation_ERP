<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ScheduledCommandsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every task the schedule owns, keyed by artisan command name, with the
     * cron expression it must run on. routes/console.php is the whole
     * schedule: dropping an entry, adding one, or changing a cadence has to
     * fail here first.
     *
     * @return array<string, Event>
     */
    private function scheduledEvents(): array
    {
        // routes/console.php is only required when the console kernel
        // bootstraps (it never runs during a plain HTTP test), so bootstrap
        // it before reading the schedule singleton it registers into.
        $this->app->make(Kernel::class)->bootstrap();

        $events = [];

        foreach ($this->app->make(Schedule::class)->events() as $event) {
            if (is_string($event->command)) {
                if (preg_match("/'artisan'\s+(.+)$/", $event->command, $matches)) {
                    $events[$matches[1]] = $event;
                } else {
                    $events[substr($event->command, strrpos($event->command, ' ') + 1)] = $event;
                }
            }
        }

        return $events;
    }

    /**
     * The scheduled tasks and their frequencies:
     * - crm:dispatch-follow-ups runs hourly (0 * * * *)
     * - crm:check-lead-sla runs every 15 minutes (every 15 minutes)
     * - crm:dispatch-checklist-reminders runs daily at 07:00 (0 7 * * *)
     * - executive-digest:dispatch checks the configured local send time each minute (* * * * *)
     * - tasks:generate-recurring runs daily at 01:00 (0 1 * * *)
     * - tickets:check-sla runs every 15 minutes (* / 15 * * * *)
     * - operations:check-monitoring-slas runs daily at 08:00 (0 8 * * *)
     * - finance:dispatch-due-reminders runs daily at 07:30 (30 7 * * *)
     * - workflow:process-escalations runs hourly (0 * * * *)
     * - notifications:dispatch-reminders runs every 15 minutes (* / 15 * * * *)
     * - audit:evaluate-alerts runs every 5 minutes (* / 5 * * * *)
     * - exports:prune --hours=24 runs daily at midnight (0 0 * * *)
     */
    public function test_the_expected_tasks_are_registered_at_their_frequencies(): void
    {
        $events = $this->scheduledEvents();

        $registered = array_keys($events);
        sort($registered);

        $this->assertSame([
            'attendance:mark-absent',
            'audit:evaluate-alerts',
            'crm:check-lead-sla',
            'crm:dispatch-checklist-reminders',
            'crm:dispatch-follow-ups',
            'executive-digest:dispatch',
            'exports:prune --hours=24',
            'finance:dispatch-due-reminders',
            'messaging:dispatch-morning-briefings',
            'notifications:dispatch-reminders',
            'operations:check-monitoring-slas',
            'tasks:generate-recurring',
            'tickets:auto-close-resolved',
            'tickets:check-sla',
            'workflow:process-escalations',
        ], $registered);

        $this->assertSame('* * * * *', $events['attendance:mark-absent']->expression);
        $this->assertSame('*/5 * * * *', $events['audit:evaluate-alerts']->expression);
        $this->assertSame('*/15 * * * *', $events['crm:check-lead-sla']->expression);
        $this->assertSame('0 7 * * *', $events['crm:dispatch-checklist-reminders']->expression);
        $this->assertSame('0 * * * *', $events['crm:dispatch-follow-ups']->expression);
        $this->assertSame('* * * * *', $events['executive-digest:dispatch']->expression);
        $this->assertSame('0 0 * * *', $events['exports:prune --hours=24']->expression);
        $this->assertSame('30 7 * * *', $events['finance:dispatch-due-reminders']->expression);
        $this->assertSame('*/15 * * * *', $events['notifications:dispatch-reminders']->expression);
        $this->assertSame('0 8 * * *', $events['operations:check-monitoring-slas']->expression);
        $this->assertSame('0 1 * * *', $events['tasks:generate-recurring']->expression);
        $this->assertSame('30 1 * * *', $events['tickets:auto-close-resolved']->expression);
        $this->assertSame('*/5 * * * *', $events['tickets:check-sla']->expression);
        $this->assertSame('0 * * * *', $events['workflow:process-escalations']->expression);
    }

    /**
     * Every entry guards itself: withoutOverlapping stops a slow run and the
     * next tick from executing at once, and onOneServer makes that guard span
     * all app servers through the shared cache locks.
     */
    public function test_every_task_guards_against_overlap_and_multiple_servers(): void
    {
        foreach ($this->scheduledEvents() as $name => $event) {
            $this->assertTrue($event->withoutOverlapping, "{$name} must not overlap itself");
            $this->assertTrue($event->onOneServer, "{$name} must run on one server only");
        }
    }

    /**
     * Schedulers send output to log or /dev/null, so a task that dies must
     * record its own failure: each entry's failure callback logs the task name,
     * the exit code and the captured command output when (and only when) the
     * run exits non-zero.
     */
    public function test_a_failing_task_logs_the_exit_code_and_captured_output(): void
    {
        $events = $this->scheduledEvents();

        Log::spy();

        foreach ($events as $name => $event) {
            $event->output = storage_path('logs/schedule-test-'.md5($name).'.log');
            file_put_contents($event->output, "boom for {$name}\n");

            // The real production path: finish() records the exit code and
            // runs the registered after-callbacks, the first of which is the
            // failure guard, before releasing the mutex.
            $event->finish($this->app, 1);

            if (file_exists($event->output)) {
                unlink($event->output);
            }
        }

        foreach (array_keys($events) as $name) {
            Log::shouldHaveReceived('error')
                ->withArgs(fn (string $message, array $context): bool => $message === 'Scheduled task failed: '.$name
                    && $context['exit_code'] === 1
                    && $context['output'] === "boom for {$name}")
                ->once();
        }
    }
}
