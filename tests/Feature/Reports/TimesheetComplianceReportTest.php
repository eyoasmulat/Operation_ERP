<?php

namespace Tests\Feature\Reports;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\User;
use App\Reports\Definitions\TimesheetComplianceReport;
use App\Reports\ReportContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class TimesheetComplianceReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    private User $viewer;
    private OrganizationalUnit $unit;
    private Project $projectA;
    private Project $projectB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();

        $this->viewer = $this->userWithPermissions([
            'reports.view',
            'reports.export',
            'timesheets.view',
            'projects.view',
            'employees.view',
            'organizational_units.view',
        ], DataScope::All);

        $this->unit = OrganizationalUnit::factory()->create(['name' => 'Technology']);

        $this->projectA = Project::factory()->create([
            'project_number' => 'PRJ-101',
            'name' => 'Alpha App',
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        $this->projectB = Project::factory()->create([
            'project_number' => 'PRJ-102',
            'name' => 'Beta Portal',
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);
    }

    public function test_timesheet_report_page_renders_with_project_filter_options(): void
    {
        $response = $this->actingAs($this->viewer)->get(route('reports.show', 'timesheet-compliance'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('reports/show')
            ->where('report.key', 'timesheet-compliance')
            ->has('report.filters', 5)
            ->where('report.filters.2', 'project')
            ->has('options.projects', 2)
            ->where('filters.project_id', null)
        );
    }

    public function test_timesheet_report_filters_by_project_and_calculates_project_specific_hours(): void
    {
        $emp1 = User::factory()->create(['name' => 'Alice']);
        $emp2 = User::factory()->create(['name' => 'Bob']);

        // Timesheet 1 (Alice): 15h on Project A, 25h on Project B (Total: 40h)
        $ts1 = Timesheet::factory()->create([
            'user_id' => $emp1->id,
            'organizational_unit_id' => $this->unit->id,
            'week_start_date' => '2026-11-02',
            'week_end_date' => '2026-11-08',
            'status' => Timesheet::STATUS_APPROVED,
            'total_hours' => 40.0,
        ]);

        TimeEntry::query()->create([
            'timesheet_id' => $ts1->id,
            'user_id' => $emp1->id,
            'project_id' => $this->projectA->id,
            'entry_date' => '2026-11-03',
            'hours' => 15.0,
        ]);

        TimeEntry::query()->create([
            'timesheet_id' => $ts1->id,
            'user_id' => $emp1->id,
            'project_id' => $this->projectB->id,
            'entry_date' => '2026-11-04',
            'hours' => 25.0,
        ]);

        // Timesheet 2 (Bob): 30h on Project B only
        $ts2 = Timesheet::factory()->create([
            'user_id' => $emp2->id,
            'organizational_unit_id' => $this->unit->id,
            'week_start_date' => '2026-11-02',
            'week_end_date' => '2026-11-08',
            'status' => Timesheet::STATUS_SUBMITTED,
            'total_hours' => 30.0,
        ]);

        TimeEntry::query()->create([
            'timesheet_id' => $ts2->id,
            'user_id' => $emp2->id,
            'project_id' => $this->projectB->id,
            'entry_date' => '2026-11-03',
            'hours' => 30.0,
        ]);

        $report = app(TimesheetComplianceReport::class);

        // 1. Unfiltered context: All dates or this_month
        $unfilteredCtx = ReportContext::make($this->viewer, $report, [
            'preset' => 'all',
        ], 500);
        $unfilteredResult = $report->run($unfilteredCtx);
        $unfilteredData = $unfilteredResult->toArray();

        // 2 timesheets total, 70 hours total
        $this->assertEquals(2, $unfilteredData['cards'][0]['value']); // Total Timesheets
        $this->assertStringContainsString('70.0h', $unfilteredData['cards'][2]['value']); // Total Logged Hours
        $this->assertEquals(2, $unfilteredData['sections'][0]['rowCount']);

        // 2. Filtered by Project A: Only Alice's timesheet, 15h
        $ctxA = ReportContext::make($this->viewer, $report, [
            'preset' => 'all',
            'project_id' => (string) $this->projectA->id,
        ], 500);
        $resultA = $report->run($ctxA);
        $dataA = $resultA->toArray();
        $tableA = $resultA->toDataTable(0)->getData(true);

        $this->assertEquals(1, $dataA['cards'][0]['value']); // Only 1 timesheet with Project A
        $this->assertSame('Total Project Logged Hours', $dataA['cards'][2]['label']);
        $this->assertStringContainsString('15.0h', $dataA['cards'][2]['value']); // Only Project A's hours!
        $this->assertEquals(1, $dataA['sections'][0]['rowCount']);
        $this->assertSame('15.0h', $tableA['data'][0]['hours']);
        $this->assertSame("{$this->projectA->project_number} · {$this->projectA->name}", $tableA['data'][0]['project']);

        // 3. Filtered by Project B: Both Alice (25h) and Bob (30h) -> 55h total
        $ctxB = ReportContext::make($this->viewer, $report, [
            'preset' => 'all',
            'project_id' => (string) $this->projectB->id,
        ], 500);
        $resultB = $report->run($ctxB);
        $dataB = $resultB->toArray();

        $this->assertEquals(2, $dataB['cards'][0]['value']);
        $this->assertSame('Total Project Logged Hours', $dataB['cards'][2]['label']);
        $this->assertStringContainsString('55.0h', $dataB['cards'][2]['value']); // 25h + 30h = 55h
        $this->assertEquals(2, $dataB['sections'][0]['rowCount']);
    }

    public function test_timesheet_report_page_and_export_with_project_filter(): void
    {
        $emp = User::factory()->create(['name' => 'Charlie']);

        $ts = Timesheet::factory()->create([
            'user_id' => $emp->id,
            'organizational_unit_id' => $this->unit->id,
            'week_start_date' => '2026-11-02',
            'week_end_date' => '2026-11-08',
            'status' => Timesheet::STATUS_APPROVED,
            'total_hours' => 20.0,
        ]);

        TimeEntry::query()->create([
            'timesheet_id' => $ts->id,
            'user_id' => $emp->id,
            'project_id' => $this->projectA->id,
            'entry_date' => '2026-11-03',
            'hours' => 20.0,
        ]);

        // Request with project_id via HTTP endpoint
        $response = $this->actingAs($this->viewer)->get(route('reports.show', [
            'report' => 'timesheet-compliance',
            'preset' => 'all',
            'project_id' => $this->projectA->id,
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('reports/show')
            ->where('filters.project_id', $this->projectA->id)
            ->where('result.cards.0.value', 1)
        );

        // Export with project filter
        $exportResponse = $this->actingAs($this->viewer)->get(route('reports.export', [
            'report' => 'timesheet-compliance',
            'preset' => 'all',
            'project_id' => $this->projectA->id,
        ]));

        $exportResponse->assertOk();
        $this->assertSame('text/csv; charset=UTF-8', $exportResponse->headers->get('Content-Type'));
    }
}
