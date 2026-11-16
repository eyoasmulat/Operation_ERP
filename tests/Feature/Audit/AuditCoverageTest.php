<?php

namespace Tests\Feature\Audit;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class AuditCoverageTest extends TestCase
{
    /** Audited models that are NOT in config('audit.subjects'), each with the reason there is no record page for them. */
    private const NOT_SUBJECTS = [
        'Permission' => 'Catalogue row; its changes are shown through role.permissions_changed.',
        'OrganizationalMembership' => 'Child of an organizational unit and an employee; shown as unit.member_* on those records.',
        'EmployeeLifecycleCase' => 'Child of an employee; sensitive HR record shown through lifecycle.* events on the employee.',
        'LeaveType' => 'Configuration record without its own page.',
        'AttendanceCorrectionRequest' => 'Child of an attendance record; shown as attendance.correction_* events.',
        'WorkSchedule' => 'Configuration record without its own page.',
        'ProjectMilestone' => 'Child of a project; shown as project.milestone_* on the project.',
        'ProjectRisk' => 'Child of a project; shown as project.risk_* on the project.',
        'TicketType' => 'Configuration record without its own page.',
        'TicketAttachment' => 'Child of a ticket; shown as ticket.attachment_* on the ticket.',
        'TicketCategory' => 'Configuration record without its own page.',
        'TicketEscalationRule' => 'Configuration record without its own page.',
        'TicketFieldDefinition' => 'Configuration record without its own page.',
        'TicketSlaPolicy' => 'Configuration record without its own page.',
        'WeeklyCommitment' => 'Child of a weekly plan; shown on the plan.',
        'MeetingActionItem' => 'Child of a meeting; shown as meeting.action_item_* on the meeting.',
        'CustomFieldDefinition' => 'Configuration record without its own page.',
        'SystemSetting' => 'Configuration record; changes are shown through system_settings.updated.',
        'PerformanceGoal' => 'Child of a performance review (sensitive module).',
        'PerformanceReview' => 'Sensitive HR record; no subject alias so its history is not exposed through record pages.',
        'NotificationEventSetting' => 'Configuration record without its own page.',
        'NotificationEscalationRule' => 'Configuration record without its own page.',
        'StatusTransition' => 'Workflow configuration; shown through workflow.* events.',
        'Workflow' => 'Configuration record without its own page; history is shown through workflow.* events.',
        'OrganizationalUnitType' => 'Configuration record without its own page.',
        'EmployeeLifecycleTemplate' => 'Configuration record without its own page.',
        'CrmSchoolChecklistTemplate' => 'Configuration record without its own page.',
        'CrmSchoolBranch' => 'Child of a school record; shown as crm_school.branch_* on the school.',
        'CrmSchoolChecklistItem' => 'Child of a school record; shown as crm_school.checklist_* on the school.',
        'CrmSchoolStage' => 'Configuration record without its own page.',
        'TimeEntry' => 'Child of a timesheet; shown as timesheet.time_* on the timesheet.',
        'Timesheet' => 'Operational employee timesheet; history is shown via timesheet.* events.',
        'Holiday' => 'Configuration record without its own page.',
        'PerformanceCycle' => 'Configuration record with its own admin screens; history is shown through performance_cycle.* events.',
        'PerformanceCriterion' => 'Configuration record without its own page.',
        'PerformanceRating' => 'Child of a performance review (sensitive module).',
        'PerformanceEvidence' => 'Child of a performance review (sensitive module).',
        'PerformanceFeedback' => 'Confidential HR record; no subject alias so its history is not exposed through record pages.',
        'PerformanceFeedbackRequest' => 'Child of a performance review (sensitive module).',
        'PerformanceDevelopmentPlan' => 'Confidential HR record; no subject alias so its history is not exposed through record pages.',
        'PerformanceDevelopmentItem' => 'Child of a development plan (sensitive module).',
        'PerformanceTrainingRecommendation' => 'Confidential HR record; no subject alias so its history is not exposed through record pages.',
    ];

    /** @return array<string, string> event => file */
    private function scannedEvents(): array
    {
        $found = [];

        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
            $code = $file->getContents();

            preg_match_all('/(?:->(?:record|downloaded|uploaded|viewed)\(|logEvent\(|\bwrite\(\s*action:\s*|\baction:\s*)([^;]{0,300})/s', $code, $calls);

            foreach ($calls[1] as $arguments) {
                preg_match_all("/'([a-z][a-z0-9_]*\\.[a-z][a-z0-9_]*)'/", $arguments, $names);

                foreach ($names[1] as $name) {
                    // 'project.risk_' style prefixes are dynamic families, covered by dynamicFamilies().
                    if (! str_ends_with($name, '_')) {
                        $found[$name] = $file->getRelativePathname();
                    }
                }
            }
        }

        return $found;
    }

    /** Events built from variables ('project.risk_'.$x, "grant.{$effect}_created", model.action in CrmAuditService, ...). */
    private function dynamicFamilies(): array
    {
        return [
            'project.risk_created', 'project.risk_status_changed', 'project.risk_updated',
            'project.scope_change_approved', 'project.scope_change_rejected',
            'weekly_plan.report_approved', 'weekly_plan.report_returned',
            'grant.allow_created', 'grant.deny_created',
            'role.activated', 'role.deactivated', 'role.updated',
            'unit.updated', 'unit.moved', 'system_settings.updated', 'system_settings.reset',
            'customer.created', 'customer.updated', 'customer.archived', 'activity.created', 'activity.updated',
            'lead.converted', 'opportunity.stage_changed', 'leave.submitted', 'leave.auto_approved',
            'pipeline_stage.created', 'pipeline_stage.updated', 'pipeline_stage.transitions_updated',
            'lifecycle.step_completed', 'lifecycle.step_reopened',
            'performance_review.started', 'performance_review.self_submitted', 'performance_review.manager_submitted', 'performance_review.approved',
            'performance_review.returned', 'performance_review.released', 'performance_review.cancelled',
        ];
    }

    public function test_every_event_written_by_the_code_is_in_the_catalog(): void
    {
        $catalog = config('audit_events');
        $missing = [];

        foreach ([...array_keys($this->scannedEvents()), ...$this->dynamicFamilies()] as $event) {
            if (! isset($catalog[$event])) {
                $missing[] = $event;
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Add these events to config/audit_events.php.');

        foreach ($catalog as $event => $definition) {
            $this->assertContains($definition['severity'], ['info', 'notice', 'warning', 'critical'], $event);
            $this->assertArrayHasKey($definition['retention'], config('audit.retention_years'), $event);
        }
    }

    public function test_every_audit_subject_class_exists(): void
    {
        foreach (config('audit.subjects') as $alias => $class) {
            $this->assertTrue(class_exists($class), "audit.subjects.{$alias} points to a missing class.");
        }
    }

    public function test_every_audited_model_is_a_subject_or_explicitly_allowed_and_its_automatic_events_are_cataloged(): void
    {
        $subjects = array_map(fn (string $class) => class_basename($class), config('audit.subjects'));
        $catalog = config('audit_events');
        $audited = [];

        foreach ((new Finder)->files()->in(app_path('Models'))->name('*.php')->depth(0) as $file) {
            $class = 'App\\Models\\'.$file->getBasename('.php');

            if (! class_exists($class) || ! in_array(Audited::class, class_uses_recursive($class), true)) {
                continue;
            }

            $audited[] = $class;
            $name = class_basename($class);

            $this->assertTrue(
                in_array($name, $subjects, true) || array_key_exists($name, self::NOT_SUBJECTS),
                "{$name} uses Audited but is neither in config('audit.subjects') nor in the allow-list of this test."
            );

            $module = Str::snake($name);
            $events = ['created', 'updated', 'deleted'];

            if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                $events[] = 'restored';
            }

            foreach ($events as $event) {
                $this->assertArrayHasKey("{$module}.{$event}", $catalog, "{$module}.{$event} is missing from the catalog.");
            }
        }

        $this->assertGreaterThan(30, count($audited));
        $this->assertSame([], array_values(array_diff(array_keys(self::NOT_SUBJECTS), array_map('class_basename', $audited))), 'Stale allow-list entry.');
    }

    public function test_every_mutating_route_is_listed_as_audited_or_exempt(): void
    {
        $fixture = require __DIR__.'/fixtures/audited_routes.php';
        $catalog = config('audit_events');
        $seen = [];
        $unlisted = [];

        foreach (Route::getRoutes() as $route) {
            $methods = array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']);

            if ($methods === []) {
                continue;
            }

            $key = $route->getName() ?? implode('|', $methods).' '.$route->uri();
            $seen[] = $key;

            if (! isset($fixture['audited'][$key]) && ! isset($fixture['exempt'][$key])) {
                $unlisted[] = $key;
            }
        }

        $this->assertSame([], $unlisted, 'Add these routes to tests/Feature/Audit/fixtures/audited_routes.php (audited with event names, or exempt with a reason).');
        $this->assertSame([], array_values(array_diff([...array_keys($fixture['audited']), ...array_keys($fixture['exempt'])], $seen)), 'The fixture lists routes that no longer exist.');

        foreach ($fixture['audited'] as $route => $events) {
            $this->assertNotEmpty($events, $route);

            foreach ($events as $event) {
                $this->assertArrayHasKey($event, $catalog, "{$route} expects event {$event}, which is not in the catalog.");
            }
        }

        foreach ($fixture['exempt'] as $route => $reason) {
            $this->assertGreaterThan(10, strlen($reason), "{$route} needs a real reason.");
        }
    }

    public function test_the_audit_log_has_no_write_routes(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'audit-logs')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $route->uri().' must be read-only.');
            }
        }
    }
}
