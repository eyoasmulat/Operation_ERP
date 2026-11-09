<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Reports\Definitions\HrSummaryReport;
use App\Reports\ReportContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class HrSummaryReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_hr_summary_charts_active_headcount_by_department(): void
    {
        $user = $this->userWithPermissions(['employees.view', 'reports.view_hr']);
        $finance = OrganizationalUnit::factory()->create(['name' => 'Finance']);
        $sales = OrganizationalUnit::factory()->create(['name' => 'Sales']);

        EmployeeProfile::factory()->count(2)->create([
            'organizational_unit_id' => $sales->id,
            'employment_status' => 'active',
        ]);
        EmployeeProfile::factory()->create([
            'organizational_unit_id' => $finance->id,
            'employment_status' => 'active',
        ]);
        EmployeeProfile::factory()->create([
            'organizational_unit_id' => $finance->id,
            'employment_status' => 'inactive',
        ]);

        $report = new HrSummaryReport;
        $payload = $report->run(ReportContext::make($user, $report, [], 50))->toArray();

        $charts = collect($payload['charts'])->keyBy('title');

        $this->assertSame([], $payload['cards']);
        $this->assertSame('donut', $charts['Workforce']['kind']);
        $this->assertSame(['Active', 'Other status'], array_column($charts['Workforce']['points'], 'label'));
        $this->assertSame([3.0, 1.0], array_column($charts['Workforce']['points'], 'value'));
        $this->assertSame('bar', $charts['Active employees by department']['kind']);
        $this->assertSame(['Finance', 'Sales'], array_column($charts['Active employees by department']['points'], 'label'));
        $this->assertSame([1.0, 2.0], array_column($charts['Active employees by department']['points'], 'value'));
        $this->assertSame('series', $charts['Headcount by department']['kind']);
        $this->assertSame(['Finance', 'Sales'], array_column($charts['Headcount by department']['groups'], 'label'));
        $this->assertSame(['active' => 1.0, 'other' => 1.0], $charts['Headcount by department']['groups'][0]['values']);
        $this->assertSame(['active' => 2.0, 'other' => 0.0], $charts['Headcount by department']['groups'][1]['values']);
        $this->assertSame('column', $charts['Joined and left']['kind']);
        $this->assertSame(['Joined', 'Left'], array_column($charts['Joined and left']['points'], 'label'));
        $this->assertSame([0.0, 0.0], array_column($charts['Joined and left']['points'], 'value'));
        $this->assertSame('series', $charts['Training and documents']['kind']);
        $this->assertSame(['Training'], array_column($charts['Training and documents']['groups'], 'label'));
        $this->assertFalse($charts->has('Leave requests by type'));
        $this->assertFalse($charts->has('Attendance by status'));
    }
}
