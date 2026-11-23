<?php

namespace Tests\Feature\Reports;

use App\Models\CrmSchool;
use App\Models\CrmSchoolBranch;
use App\Models\CrmSchoolChecklistItem;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Reports\Definitions\SchoolReport;
use App\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class SchoolReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_school_report_generates_kpi_cards_charts_and_sections(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'crm_customers.view',
            'organizational_units.view',
        ]);

        $salesOwner = User::factory()->create(['name' => 'Alice Sales']);
        $implOwner = User::factory()->create(['name' => 'Bob Implementation']);
        $unit = OrganizationalUnit::factory()->create(['name' => 'Education Technology']);

        $school = CrmSchool::create([
            'number' => 'SCH-1001',
            'name' => 'Starlight Academy',
            'code' => 'STAR-01',
            'organizational_unit_id' => $unit->id,
            'district_name' => 'Bole Subcity',
            'bank_manager_branch_name' => 'Bole Branch',
            'total_student_count' => 1250,
            'sales_owner_id' => $salesOwner->id,
            'implementation_owner_id' => $implOwner->id,
            'onboarding_stage' => 'kickoff_meeting',
            'status' => 'onboarding',
            'stage_entered_at' => now()->subDays(3),
            'kyc_status' => 'verified',
            'kyc_verified_at' => now()->subDays(2),
            'kyc_verified_by' => $implOwner->id,
        ]);

        CrmSchoolChecklistItem::create([
            'school_id' => $school->id,
            'stage_key' => 'kickoff_meeting',
            'title' => 'Conduct kickoff meeting with school leadership',
            'status' => 'completed',
            'assigned_to_user_id' => $implOwner->id,
            'due_date' => now()->subDay()->toDateString(),
            'completed_at' => now()->subDay(),
            'completed_by_user_id' => $implOwner->id,
        ]);

        CrmSchoolChecklistItem::create([
            'school_id' => $school->id,
            'stage_key' => 'school_setup',
            'title' => 'Import student master data and configure sections',
            'status' => 'pending',
            'assigned_to_user_id' => $implOwner->id,
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        CrmSchoolBranch::create([
            'school_id' => $school->id,
            'name' => 'Main Campus - High School',
            'address' => 'Bole Medhanialem Street',
            'student_count' => 800,
            'grade_from' => '9',
            'grade_to' => '12',
            'is_main' => true,
        ]);

        CrmSchoolBranch::create([
            'school_id' => $school->id,
            'name' => 'Junior Campus - Primary',
            'address' => 'Atlas Area',
            'student_count' => 450,
            'grade_from' => '1',
            'grade_to' => '8',
            'is_main' => false,
        ]);

        $report = app(SchoolReport::class);
        $this->assertEquals('school-report', $report->key());
        $this->assertEquals('School Report', $report->title());
        $this->assertEquals('CRM', $report->group());
        $this->assertTrue($report->availableTo($viewer));

        $ctx = ReportContext::make($viewer, $report, [
            'preset' => 'all',
        ], 500);

        $result = $report->run($ctx);
        $payload = $result->toArray();

        $this->assertNotEmpty($payload['cards']);
        $cards = collect($payload['cards'])->pluck('value', 'label');
        $this->assertEquals(1, $cards['Total Schools']);
        $this->assertEquals(1, $cards['In Onboarding']);
        $this->assertEquals(1, $cards['KYC Verified']);
        $this->assertEquals(2, $cards['Checklist Tasks']);
        $this->assertEquals(1, $cards['Tasks Completed']);
        $this->assertEquals(2, $cards['Campus Branches']);

        $this->assertCount(3, $payload['charts']);

        $this->assertCount(4, $payload['sections']);
        $this->assertEquals('School Onboarding Directory', $payload['sections'][0]['title']);
        $this->assertEquals('Implementation Checklist & Milestone Accountability', $payload['sections'][1]['title']);
        $this->assertEquals('School KYC Compliance & Verification Queue', $payload['sections'][2]['title']);
        $this->assertEquals('School Branches & Campus Enrollment Rollup', $payload['sections'][3]['title']);
    }

    public function test_school_report_web_endpoints(): void
    {
        $user = $this->userWithPermissions([
            'reports.view',
            'crm_customers.view',
        ]);

        $this->actingAs($user)
            ->get(route('reports.show', 'school-report'))
            ->assertOk();

        $this->actingAs($user)
            ->getJson(route('reports.data', ['report' => 'school-report', 'section' => 0]))
            ->assertOk()
            ->assertJsonStructure([
                'data',
                'recordsTotal',
            ]);
    }
}
