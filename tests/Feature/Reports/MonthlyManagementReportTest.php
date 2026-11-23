<?php

namespace Tests\Feature\Reports;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Reports\Definitions\MonthlyManagementReport;
use App\Reports\ReportContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MonthlyManagementReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_calendar_month_comparison_uses_the_previous_calendar_month(): void
    {
        $viewer = $this->userWithPermissions(['projects.view']);
        $unit = OrganizationalUnit::factory()->create();

        Project::factory()->count(2)->create([
            'organizational_unit_id' => $unit->id,
            'status' => 'completed',
            'start_date' => '2026-01-01',
            'planned_end_date' => '2026-10-31',
            'actual_end_date' => '2026-10-15',
        ]);
        Project::factory()->create([
            'organizational_unit_id' => $unit->id,
            'status' => 'completed',
            'start_date' => '2026-01-01',
            'planned_end_date' => '2026-09-30',
            'actual_end_date' => '2026-09-15',
        ]);
        Project::factory()->count(3)->create([
            'organizational_unit_id' => $unit->id,
            'status' => 'completed',
            'start_date' => '2026-01-01',
            'planned_end_date' => '2026-08-31',
            'actual_end_date' => '2026-08-31',
        ]);

        $report = new MonthlyManagementReport;
        $payload = $report->run(ReportContext::make($viewer, $report, [
            'preset' => 'custom',
            'from' => '2026-10-01',
            'to' => '2026-10-31',
        ], 50))->toArray();
        $card = collect($payload['cards'])->firstWhere('label', 'Projects completed');

        $this->assertSame(2, $card['value']);
        $this->assertSame(1, $card['comparison']['previous']);
        $this->assertSame('+1', $card['comparison']['difference']);
        $this->assertSame('+100%', $card['comparison']['percentChange']);
    }

    public function test_comparison_does_not_invent_a_percentage_change_from_zero(): void
    {
        $viewer = $this->userWithPermissions(['projects.view']);
        $unit = OrganizationalUnit::factory()->create();
        Project::factory()->create([
            'organizational_unit_id' => $unit->id,
            'status' => 'completed',
            'start_date' => '2026-01-01',
            'planned_end_date' => '2026-10-31',
            'actual_end_date' => '2026-10-15',
        ]);

        $report = new MonthlyManagementReport;
        $payload = $report->run(ReportContext::make($viewer, $report, [
            'preset' => 'custom',
            'from' => '2026-10-01',
            'to' => '2026-10-31',
        ], 50))->toArray();
        $card = collect($payload['cards'])->firstWhere('label', 'Projects completed');

        $this->assertSame(0, $card['comparison']['previous']);
        $this->assertNull($card['comparison']['percentChange']);
    }
}
