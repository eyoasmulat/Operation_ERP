<?php

namespace Tests\Feature\Reports;

use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MeetingParticipant;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use App\Reports\Definitions\MeetingActionItemReport;
use App\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MeetingActionItemReportTest extends TestCase
{
    use InteractsWithAccessControl;
    use RefreshDatabase;

    public function test_meeting_report_generates_thirteen_kpi_cards_and_detailed_tables(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'meetings.view',
            'projects.view',
            'organizational_units.view',
        ]);

        $unit = OrganizationalUnit::factory()->create(['name' => 'Engineering & Technology']);
        $project = Project::factory()->create([
            'project_number' => 'PRJ-300',
            'name' => 'Mobile Banking App',
        ]);

        $participant1 = User::factory()->create(['name' => 'Sarah Connor']);
        $participant2 = User::factory()->create(['name' => 'John Doe']);

        // Meeting 1: Completed, project linked, 2 participants, 60 mins duration
        $m1 = Meeting::create([
            'meeting_number' => 'MTG-1001',
            'title' => 'Sprint Planning & Architecture Review',
            'organizational_unit_id' => $unit->id,
            'project_id' => $project->id,
            'organizer_user_id' => $viewer->id,
            'starts_at' => '2026-11-10 10:00:00',
            'ends_at' => '2026-11-10 11:00:00',
            'location' => 'Room 401',
            'status' => 'completed',
            'created_by' => $viewer->id,
        ]);

        MeetingParticipant::create([
            'meeting_id' => $m1->id,
            'user_id' => $participant1->id,
            'role' => 'required',
        ]);

        MeetingParticipant::create([
            'meeting_id' => $m1->id,
            'user_id' => $participant2->id,
            'role' => 'optional',
        ]);

        // Action item 1 for M1: Done
        MeetingActionItem::create([
            'meeting_id' => $m1->id,
            'title' => 'Finalize API specs',
            'notes' => 'Review swagger documentation',
            'owner_user_id' => $participant1->id,
            'due_date' => '2026-11-15',
            'status' => 'done',
        ]);

        // Meeting 2: Scheduled, department linked, 1 participant, 30 mins duration
        $m2 = Meeting::create([
            'meeting_number' => 'MTG-1002',
            'title' => 'Weekly Team Sync',
            'organizational_unit_id' => $unit->id,
            'project_id' => null,
            'organizer_user_id' => $viewer->id,
            'starts_at' => '2026-11-18 14:00:00',
            'ends_at' => '2026-11-18 14:30:00',
            'location' => 'Google Meet',
            'status' => 'scheduled',
            'created_by' => $viewer->id,
        ]);

        MeetingParticipant::create([
            'meeting_id' => $m2->id,
            'user_id' => $participant1->id,
            'role' => 'required',
        ]);

        // Action item 2 for M2: Open and Overdue (due Nov 19, report date Nov 20)
        MeetingActionItem::create([
            'meeting_id' => $m2->id,
            'title' => 'Submit compliance checklist',
            'notes' => 'Deliver signed PDF',
            'owner_user_id' => $participant2->id,
            'due_date' => '2026-11-19',
            'status' => 'open',
        ]);

        // Meeting 3: Draft meeting
        $m3 = Meeting::create([
            'meeting_number' => 'MTG-1003',
            'title' => 'Q4 Strategy Draft',
            'organizational_unit_id' => $unit->id,
            'project_id' => null,
            'organizer_user_id' => $viewer->id,
            'starts_at' => '2026-11-25 09:00:00',
            'ends_at' => '2026-11-25 10:00:00',
            'location' => 'Executive Boardroom',
            'status' => 'draft',
            'created_by' => $viewer->id,
        ]);

        $report = new MeetingActionItemReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'this_month',
            from: CarbonImmutable::parse('2026-11-01'),
            to: CarbonImmutable::parse('2026-11-30'),
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        // 1. Verify exactly 13 KPI cards
        $this->assertCount(13, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');

        // Existing 3 cards
        $this->assertTrue($cardsByLabel->has('Total Meetings'));
        $this->assertEquals(3, $cardsByLabel['Total Meetings']['value']);

        $this->assertTrue($cardsByLabel->has('With Projects'));
        $this->assertEquals(1, $cardsByLabel['With Projects']['value']);

        $this->assertTrue($cardsByLabel->has('With Participants'));
        $this->assertEquals(2, $cardsByLabel['With Participants']['value']);

        // 10 Additional cards
        $this->assertTrue($cardsByLabel->has('Completed Meetings'));
        $this->assertEquals(1, $cardsByLabel['Completed Meetings']['value']);

        $this->assertTrue($cardsByLabel->has('Scheduled Meetings'));
        $this->assertEquals(1, $cardsByLabel['Scheduled Meetings']['value']);

        $this->assertTrue($cardsByLabel->has('Draft Meetings'));
        $this->assertEquals(1, $cardsByLabel['Draft Meetings']['value']);

        $this->assertTrue($cardsByLabel->has('Cancelled Meetings'));
        $this->assertEquals(0, $cardsByLabel['Cancelled Meetings']['value']);

        $this->assertTrue($cardsByLabel->has('Total Participants'));
        $this->assertEquals(3, $cardsByLabel['Total Participants']['value']); // 2 in M1 + 1 in M2

        $this->assertTrue($cardsByLabel->has('Average Meeting Duration'));
        $this->assertEquals('50m', $cardsByLabel['Average Meeting Duration']['value']); // (60 + 30 + 60) / 3 = 50m

        $this->assertTrue($cardsByLabel->has('Meetings With Action Items'));
        $this->assertEquals(2, $cardsByLabel['Meetings With Action Items']['value']);

        $this->assertTrue($cardsByLabel->has('Pending Action Items'));
        $this->assertEquals(1, $cardsByLabel['Pending Action Items']['value']);

        $this->assertTrue($cardsByLabel->has('Overdue Action Items'));
        $this->assertEquals(1, $cardsByLabel['Overdue Action Items']['value']);

        $this->assertTrue($cardsByLabel->has('Action Item Completion Rate'));
        $this->assertEquals('50%', $cardsByLabel['Action Item Completion Rate']['value']); // 1 of 2

        // 2. Verify all 6 charts
        $chartTitles = collect($data['charts'])->pluck('title')->all();
        $this->assertContains('Meeting summary overview', $chartTitles);
        $this->assertContains('Meeting status distribution', $chartTitles);
        $this->assertContains('Meetings by department', $chartTitles);
        $this->assertContains('Meetings by project', $chartTitles);
        $this->assertContains('Monthly meeting trend', $chartTitles);
        $this->assertContains('Meeting action item performance', $chartTitles);

        // 3. Verify all 4 sections exist
        $sectionTitles = collect($data['sections'])->pluck('title')->all();
        $this->assertContains('Meeting Records', $sectionTitles);
        $this->assertContains('Meeting action item accountability', $sectionTitles);
        $this->assertContains('Employee meeting participation analysis', $sectionTitles);
        $this->assertContains('Department meeting productivity & discipline', $sectionTitles);

        // 4. Verify Meeting Records columns
        $recordsSection = collect($data['sections'])->firstWhere('title', 'Meeting Records');
        $this->assertNotNull($recordsSection);
        $recordsCols = collect($recordsSection['columns'])->pluck('key')->all();
        $expectedRecordsCols = [
            'number', 'title', 'start_date', 'start_time', 'end_date', 'end_time',
            'location', 'department', 'project', 'organizer', 'status', 'participants',
            'action_items', 'type', 'duration', 'action_items_completed',
            'action_items_pending', 'action_items_overdue', 'action',
        ];
        foreach ($expectedRecordsCols as $col) {
            $this->assertContains($col, $recordsCols);
        }

        // 5. Verify Action Item Accountability columns
        $actionSection = collect($data['sections'])->firstWhere('title', 'Meeting action item accountability');
        $this->assertNotNull($actionSection);
        $actionCols = collect($actionSection['columns'])->pluck('key')->all();
        $expectedActionCols = [
            'meeting_number', 'meeting_title', 'title', 'notes', 'owner',
            'department', 'project', 'assigned_date', 'due_date', 'completion_date',
            'status', 'days_overdue',
        ];
        foreach ($expectedActionCols as $col) {
            $this->assertContains($col, $actionCols);
        }

        // 6. Verify Employee Participation columns
        $empSection = collect($data['sections'])->firstWhere('title', 'Employee meeting participation analysis');
        $this->assertNotNull($empSection);
        $empCols = collect($empSection['columns'])->pluck('key')->all();
        $expectedEmpCols = [
            'employee', 'department', 'organized', 'attended', 'missed',
            'action_items_assigned', 'action_items_completed', 'action_items_pending', 'completion_rate',
        ];
        foreach ($expectedEmpCols as $col) {
            $this->assertContains($col, $empCols);
        }

        // 7. Verify Department Productivity columns
        $deptSection = collect($data['sections'])->firstWhere('title', 'Department meeting productivity & discipline');
        $this->assertNotNull($deptSection);
        $deptCols = collect($deptSection['columns'])->pluck('key')->all();
        $expectedDeptCols = [
            'department', 'total_meetings', 'total_hours', 'avg_duration',
            'without_participants', 'without_action_items', 'completed_meetings', 'completion_rate',
        ];
        foreach ($expectedDeptCols as $col) {
            $this->assertContains($col, $deptCols);
        }
    }

    public function test_meeting_report_filters_by_meeting_status_and_type(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'meetings.view',
        ]);

        $project = Project::factory()->create();

        Meeting::create([
            'meeting_number' => 'MTG-2001',
            'title' => 'Project Kickoff',
            'project_id' => $project->id,
            'organizer_user_id' => $viewer->id,
            'starts_at' => '2026-11-12 10:00:00',
            'status' => 'completed',
            'created_by' => $viewer->id,
        ]);

        Meeting::create([
            'meeting_number' => 'MTG-2002',
            'title' => 'Internal Retrospective',
            'project_id' => null,
            'organizer_user_id' => $viewer->id,
            'starts_at' => '2026-11-14 10:00:00',
            'status' => 'draft',
            'created_by' => $viewer->id,
        ]);

        $report = new MeetingActionItemReport;

        // Filter by meeting_status = 'completed'
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'all',
            from: null,
            to: null,
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 50,
            meetingStatus: 'completed',
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        $recordsSection = collect($data['sections'])->firstWhere('title', 'Meeting Records');
        $this->assertEquals(1, $recordsSection['rowCount']);

        // Filter by meeting_type = 'project'
        $ctxProj = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'all',
            from: null,
            to: null,
            unitId: null,
            unitIds: null,
            projectId: null,
            userId: null,
            limit: 50,
            meetingType: 'project',
        );

        $resultProj = $report->run($ctxProj);
        $dataProj = $resultProj->toArray();

        $recordsSectionProj = collect($dataProj['sections'])->firstWhere('title', 'Meeting Records');
        $this->assertEquals(1, $recordsSectionProj['rowCount']);
    }

    public function test_meeting_report_controller_endpoint_renders_successfully(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'meetings.view',
        ]);

        $response = $this->actingAs($viewer)->get(route('reports.show', 'meeting-actions'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('reports/show')
            ->has('report')
            ->has('options.meeting_statuses')
            ->has('options.meeting_types')
            ->has('options.action_item_statuses')
            ->where('report.key', 'meeting-actions')
        );
    }

    public function test_meeting_report_handles_empty_dataset_gracefully(): void
    {
        $viewer = $this->userWithPermissions([
            'reports.view',
            'meetings.view',
        ]);

        $report = new MeetingActionItemReport;
        $ctx = new ReportContext(
            user: $viewer,
            today: CarbonImmutable::parse('2026-11-20'),
            preset: 'this_month',
            from: CarbonImmutable::parse('2026-11-01'),
            to: CarbonImmutable::parse('2026-11-30'),
            unitId: null,
            unitIds: null,
            projectId: 99999, // non-existent project
            userId: null,
            limit: 50,
        );

        $result = $report->run($ctx);
        $data = $result->toArray();

        $this->assertCount(13, $data['cards']);
        $cardsByLabel = collect($data['cards'])->keyBy('label');
        $this->assertEquals(0, $cardsByLabel['Total Meetings']['value']);
        $this->assertEquals(0, $cardsByLabel['Completed Meetings']['value']);
        $this->assertEquals('—', $cardsByLabel['Average Meeting Duration']['value']);
        $this->assertEquals('—', $cardsByLabel['Action Item Completion Rate']['value']);

        $this->assertCount(4, $data['sections']);
    }
}
