<?php

namespace App\Console\Commands;

use App\Authorization\AccessControlled;
use App\Authorization\PermissionRegistry;
use App\Models\EmployeeProfile;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Reports\ReportContext;
use App\Reports\ReportRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ReportsCheck extends Command
{
    protected $signature = 'reports:check {--user= : Run every report as this user id (use an administrator) to prove the queries work on your data}';

    protected $description = 'Check the reporting module against this installation (permissions, tables, status values) and optionally run every report';

    public function handle(ReportRegistry $reports, PermissionRegistry $permissions): int
    {
        $problems = 0;

        $this->components->info('Permissions');

        foreach (['reports.view', 'reports.export', 'reports.view_hr'] as $name) {
            $problems += $this->assert($permissions->has($name), "{$name} is registered");
        }

        foreach ($reports->all() as $report) {
            foreach ($report->requires() as $name) {
                $problems += $this->assert($permissions->has($name), "{$report->key()} needs {$name}");
            }
        }

        $this->components->info('Record-level access');

        foreach ([Task::class, Project::class, Ticket::class, WeeklyPlan::class, Meeting::class, EmployeeProfile::class, Opportunity::class, Lead::class] as $model) {
            $ok = is_subclass_of($model, AccessControlled::class) || method_exists(new $model, 'scopeVisibleTo');
            $problems += $this->assert($ok, class_basename($model).' can be scoped to what the person may see');
        }

        $this->components->info('Tables and columns');

        $columns = [
            'users' => ['name'],
            'tasks' => ['task_number', 'assignee_user_id', 'estimated_hours', 'original_due_date', 'progress_weight', 'milestone_id'],
            'weekly_commitments' => ['estimated_hours', 'actual_completed_date', 'due_date', 'variance_reason'],
            'weekly_commitment_assignees' => ['user_id'],
            'meeting_action_items' => ['status', 'due_date', 'task_id'],
            'meeting_participants' => ['user_id'],
            'project_risks' => ['probability', 'impact', 'status', 'deleted_at'],
            'project_scope_changes' => ['status'],
            'project_deliverables' => ['milestone_id', 'accepted_at'],
            'tickets' => ['severity', 'target_resolution_on', 'resolved_at'],
            'ticket_types' => ['kind'],
            'attendance_records' => ['late_minutes', 'early_departure_minutes'],
            'leave_requests' => ['actual_return_date', 'days'],
            'employee_training_records' => ['expires_on', 'deleted_at'],
            'employee_documents' => ['expires_on', 'deleted_at'],
            'employee_lifecycle_cases' => ['status', 'type'],
            'employee_lifecycle_steps' => ['completed_at'],
            'opportunities' => ['estimated_amount', 'won_at', 'lost_at', 'deleted_at'],
            'pipeline_stages' => ['win_probability', 'is_won', 'is_lost'],
            'leads' => ['converted_at', 'deleted_at'],
        ];

        foreach ($columns as $table => $list) {
            if (! Schema::hasTable($table)) {
                $problems += $this->assert(false, "table {$table} exists");

                continue;
            }

            $missing = array_values(array_filter($list, fn (string $c) => ! Schema::hasColumn($table, $c)));
            $problems += $this->assert($missing === [], "{$table} has ".implode(', ', $list).($missing ? ' (missing: '.implode(', ', $missing).')' : ''));
        }

        $this->components->info('Status values found in your data (compare with config/reports.php)');

        foreach ([
            ['weekly_commitments', 'status', 'reports.commitment'],
            ['meeting_action_items', 'status', 'reports.meeting_action'],
            ['project_risks', 'status', 'reports.risk'],
            ['tickets', 'status', 'reports.ticket'],
            ['tickets', 'severity', 'reports.ticket.high_severity'],
            ['project_deliverables', 'status', 'reports.deliverable'],
            ['project_milestones', 'status', 'reports.milestone'],
        ] as [$table, $column, $configKey]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                $values = DB::table($table)->distinct()->pluck($column)->filter()->implode(', ');
                $this->line("  {$table}.{$column}: ".($values ?: '(no rows)'));
                $this->line('      configured as '.$configKey.': '.json_encode(config($configKey)));
            }
        }

        if ($this->option('user') !== null) {
            $user = User::query()->find((int) $this->option('user'));

            if ($user === null) {
                $this->components->error('User '.$this->option('user').' not found.');

                return self::FAILURE;
            }

            $this->components->info("Running every report as user #{$user->getKey()}");

            foreach ($reports->all() as $report) {
                if (! $report->availableTo($user)) {
                    $this->line("  - {$report->key()}: skipped (this user may not run it)");

                    continue;
                }

                try {
                    $result = $report->run(ReportContext::make($user, $report, [], 50))->toArray();
                    $this->line("  <info>OK</info>   {$report->key()} (".count($result['cards']).' figures, '.count($result['sections']).' tables)');
                } catch (Throwable $e) {
                    $problems++;
                    $this->line("  <error>FAIL</error> {$report->key()}: ".get_class($e).': '.$e->getMessage());
                }
            }
        }

        $problems === 0
            ? $this->components->info('Everything checked is in order.')
            : $this->components->error("{$problems} problem(s) found.");

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function assert(bool $ok, string $label): int
    {
        $this->line(($ok ? '  <info>OK</info>   ' : '  <error>FAIL</error> ').$label);

        return $ok ? 0 : 1;
    }
}
