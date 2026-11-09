<?php

namespace Tests\Feature\Operations;

use App\Authorization\DataScope;
use App\Models\Meeting;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class OperationsDataTablesAndExportTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PERMISSIONS = [
        'projects.view', 'projects.create', 'projects.update',
        'tasks.view', 'tasks.create', 'tasks.update',
        'tickets.view', 'tickets.create', 'tickets.update',
        'weekly_plans.view', 'weekly_plans.create', 'weekly_plans.update',
        'meetings.view', 'meetings.create', 'meetings.update',
    ];

    private User $admin;

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->syncPermissions();
        Storage::fake('local');

        $this->unit = OrganizationalUnit::factory()->create();
        $this->admin = $this->userWithPermissions(self::PERMISSIONS, DataScope::All);
    }

    public function test_project_datatable_and_export(): void
    {
        $projectA = Project::factory()->create([
            'name' => 'Project Alpha Alpha',
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        Project::factory()->create([
            'name' => 'Project Beta Beta',
            'organizational_unit_id' => $this->unit->id,
            'status' => 'planning',
        ]);

        // DataTable search & eyeLink
        $response = $this->actingAs($this->admin)->getJson(route('projects.data', [
            'search' => ['value' => 'Alpha Alpha'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Project Alpha Alpha', $data[0]['name']);
        $this->assertStringContainsString('/projects/'.$projectA->id, $data[0]['actions']);
        $this->assertStringContainsString('data-inertia-link', $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('projects.export', [
            'format' => 'csv',
            'status' => 'active',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('projects.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_task_datatable_and_export(): void
    {
        $project = Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
        ]);

        $task = Task::factory()->create([
            'title' => 'Design the new database schema',
            'project_id' => $project->id,
            'status' => 'in_progress',
        ]);

        Task::factory()->create([
            'title' => 'Write documentation',
            'project_id' => $project->id,
            'status' => 'completed',
        ]);

        // DataTable search & eyeLink
        $response = $this->actingAs($this->admin)->getJson(route('tasks.data', [
            'search' => ['value' => 'database schema'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Design the new database schema', $data[0]['title']);
        $this->assertStringContainsString('/tasks/'.$task->id, $data[0]['actions']);
        $this->assertStringContainsString('data-inertia-link', $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('tasks.export', [
            'format' => 'csv',
            'status' => 'in_progress',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('tasks.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_ticket_datatable_and_export(): void
    {
        $type = TicketType::query()->where('code', 'OPS_ISSUE')->first()
            ?? TicketType::factory()->create(['code' => 'OPS_ISSUE', 'name' => 'Operational Issue']);

        $ticket = Ticket::factory()->create([
            'title' => 'Payment Gateway Timeout in production',
            'ticket_type_id' => $type->id,
            'status' => 'open',
            'priority' => 'critical',
            'organizational_unit_id' => $this->unit->id,
        ]);

        Ticket::factory()->create([
            'title' => 'Minor visual glitch',
            'ticket_type_id' => $type->id,
            'status' => 'resolved',
            'priority' => 'low',
            'organizational_unit_id' => $this->unit->id,
        ]);

        // DataTable search & eyeLink
        $response = $this->actingAs($this->admin)->getJson(route('tickets.data', [
            'search' => ['value' => 'Payment Gateway'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Payment Gateway', $data[0]['title']);
        $this->assertStringContainsString('/tickets/'.$ticket->id, $data[0]['actions']);
        $this->assertStringContainsString('data-inertia-link', $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('tickets.export', [
            'format' => 'csv',
            'status' => 'open',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('tickets.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_weekly_plan_datatable_and_export(): void
    {
        $plan = WeeklyPlan::factory()->create([
            'title' => 'Sprint 42 Logistics Planning',
            'status' => 'active',
            'organizational_unit_id' => $this->unit->id,
        ]);

        WeeklyPlan::factory()->create([
            'title' => 'Sprint 41 Archive',
            'status' => 'closed',
            'organizational_unit_id' => $this->unit->id,
        ]);

        // DataTable search & eyeLink
        $response = $this->actingAs($this->admin)->getJson(route('weekly-plans.data', [
            'search' => ['value' => 'Sprint 42'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Sprint 42', $data[0]['plan_number']);
        $this->assertStringContainsString('/weekly-plans/'.$plan->id, $data[0]['actions']);
        $this->assertStringContainsString('data-inertia-link', $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('weekly-plans.export', [
            'format' => 'csv',
            'status' => 'active',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('weekly-plans.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_meeting_datatable_and_export(): void
    {
        $meeting = Meeting::factory()->create([
            'title' => 'Q4 Budget Review Meeting',
            'status' => 'scheduled',
            'organizational_unit_id' => $this->unit->id,
            'organizer_user_id' => $this->admin->id,
            'starts_at' => now()->addDay(),
        ]);

        Meeting::factory()->create([
            'title' => 'Retrospective',
            'status' => 'completed',
            'organizational_unit_id' => $this->unit->id,
            'organizer_user_id' => $this->admin->id,
            'starts_at' => now()->subDay(),
        ]);

        // DataTable search & eyeLink
        $response = $this->actingAs($this->admin)->getJson(route('meetings.data', [
            'search' => ['value' => 'Budget Review'],
        ]));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Budget Review', $data[0]['meeting_number']);
        $this->assertStringContainsString('/meetings/'.$meeting->id, $data[0]['actions']);
        $this->assertStringContainsString('data-inertia-link', $data[0]['actions']);

        // CSV export
        $csvResponse = $this->actingAs($this->admin)->get(route('meetings.export', [
            'format' => 'csv',
            'status' => 'scheduled',
        ]));
        $csvResponse->assertOk();
        $csvResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // XLSX export
        $xlsxResponse = $this->actingAs($this->admin)->get(route('meetings.export', [
            'format' => 'xlsx',
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
}
