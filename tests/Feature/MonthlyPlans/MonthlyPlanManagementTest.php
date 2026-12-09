<?php

namespace Tests\Feature\MonthlyPlans;

use App\Authorization\DataScope;
use App\Models\MonthlyCommitment;
use App\Models\MonthlyPlan;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\MonthlyPlans\MonthlyPlanMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MonthlyPlanManagementTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const ALL = [
        'monthly_plans.view', 'monthly_plans.create', 'monthly_plans.update', 'monthly_plans.approve_plan',
        'monthly_plans.submit_commitment', 'monthly_plans.review_commitment', 'monthly_plans.close',
        'monthly_plans.manage_evidence', 'projects.view',
    ];

    private OrganizationalUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->unit = OrganizationalUnit::factory()->create();
        Storage::fake('local');
    }

    private function admin(): User
    {
        return $this->userWithPermissions(self::ALL, DataScope::All);
    }

    private function project(array $overrides = []): Project
    {
        return Project::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'active',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();
        $actorId = (int) auth()->id();

        return [
            'title' => 'Ops week',
            'notes' => 'Focus on delivery',
            'period_start' => $start,
            'period_end' => $end,
            'organizational_unit_id' => $this->unit->id,
            'project_id' => null,
            'owner_user_id' => $actorId,
            'reviewer_user_id' => $actorId,
            'commitments' => [
                [
                    'title' => 'Ship the report',
                    'expected_output' => 'Weekly ops report filed',
                    'priority' => 'high',
                    'due_date' => $end,
                    'assignee_user_id' => $actorId,
                    'requires_evidence' => true,
                ],
            ],
            ...$overrides,
        ];
    }

    public function test_a_unit_plan_is_created_with_number_status_and_commitments(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/monthly-plans', $this->payload())->assertRedirect();

        $plan = MonthlyPlan::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^MPL-\d{4}-0001$/', $plan->plan_number);
        $this->assertSame('draft', $plan->status);
        $this->assertSame($this->unit->id, $plan->organizational_unit_id);
        $this->assertNull($plan->project_id);
        $this->assertSame(1, $plan->commitments()->count());
        $this->assertSame(1, $plan->statusHistory()->count());
    }

    public function test_a_project_plan_inherits_the_project_unit(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'organizational_unit_id' => null,
            'project_id' => $project->id,
        ]))->assertRedirect();

        $plan = MonthlyPlan::query()->firstOrFail();
        $this->assertSame($project->id, $plan->project_id);
        $this->assertSame($this->unit->id, $plan->organizational_unit_id);
    }

    public function test_validation_requires_exactly_one_scope(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'organizational_unit_id' => null,
            'project_id' => null,
            'commitments' => [],
        ]))->assertSessionHasErrors(['organizational_unit_id', 'project_id']);

        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'organizational_unit_id' => $this->unit->id,
            'project_id' => $project->id,
            'commitments' => [],
        ]))->assertSessionHasErrors(['organizational_unit_id', 'project_id']);

        $this->assertSame(0, MonthlyPlan::query()->count());
    }

    public function test_creating_needs_the_create_permission(): void
    {
        $viewer = $this->userWithPermissions(['monthly_plans.view'], DataScope::All);

        $this->actingAs($viewer)->post('/monthly-plans', $this->payload())->assertForbidden();
        $this->assertSame(0, MonthlyPlan::query()->count());
    }

    public function test_plan_approval_activates_and_allows_commitment_submission(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/monthly-plans', $this->payload());
        $plan = MonthlyPlan::query()->firstOrFail();
        $commitment = $plan->commitments()->firstOrFail();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/submit")->assertRedirect();
        $this->assertSame('pending_approval', $plan->fresh()->status);

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/approve")->assertRedirect();
        $this->assertSame('active', $plan->fresh()->status);

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/start")->assertRedirect();
        $this->assertSame('in_progress', $commitment->fresh()->status);

        $this->actingAs($admin)
            ->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", ['notes' => 'Done'])
            ->assertSessionHasErrors('evidence');

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/evidence", [
            'title' => 'Report PDF',
            'file' => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $this->actingAs($admin)
            ->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", ['notes' => 'Done'])
            ->assertRedirect();

        $this->assertSame('submitted', $commitment->fresh()->status);

        $this->actingAs($admin)
            ->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/approve", ['notes' => 'Looks good'])
            ->assertSessionHasErrors('evidence_acknowledged');

        $this->actingAs($admin)
            ->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/approve", [
                'notes' => 'Looks good',
                'evidence_acknowledged' => true,
            ])
            ->assertRedirect();

        $this->assertSame('approved', $commitment->fresh()->status);
    }

    public function test_closing_with_carry_forward_creates_next_draft_and_marks_missed(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'commitments' => [
                [
                    'title' => 'Finish docs',
                    'expected_output' => 'Docs finished',
                    'priority' => 'medium',
                    'due_date' => now()->endOfMonth()->toDateString(),
                    'assignee_user_id' => $admin->id,
                    'requires_evidence' => false,
                ],
            ],
        ]));
        $plan = MonthlyPlan::query()->firstOrFail();
        $commitment = $plan->commitments()->firstOrFail();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/submit")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/approve")->assertRedirect();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/close", [
            'carry_forward' => true,
            'variance_reasons' => [$commitment->id => 'Blocked by vendor'],
        ])->assertRedirect();

        $this->assertSame('closed', $plan->fresh()->status);
        $this->assertSame('missed', $commitment->fresh()->status);
        $this->assertSame('Blocked by vendor', $commitment->fresh()->variance_reason);

        $next = MonthlyPlan::query()->where('id', '!=', $plan->id)->firstOrFail();
        $this->assertSame('draft', $next->status);
        $this->assertSame(1, $next->commitments()->count());
        $this->assertSame($commitment->id, $next->commitments()->first()->carried_from_commitment_id);
        $this->assertSame($next->commitments()->first()->id, $commitment->fresh()->carried_to_commitment_id);
    }

    public function test_project_show_includes_related_monthly_plans(): void
    {
        $admin = $this->admin();
        $project = $this->project();

        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'title' => 'Project week',
            'organizational_unit_id' => null,
            'project_id' => $project->id,
        ]));

        $this->actingAs($admin)
            ->get("/projects/{$project->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/show')
                ->has('related_monthly_plans', 1)
                ->where('related_monthly_plans.0.title', 'Project week'));
    }

    public function test_returning_a_commitment_requires_notes(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'commitments' => [
                [
                    'title' => 'Quick win',
                    'expected_output' => 'Quick win done',
                    'priority' => 'low',
                    'due_date' => now()->endOfMonth()->toDateString(),
                    'assignee_user_id' => $admin->id,
                    'requires_evidence' => false,
                ],
            ],
        ]));
        $plan = MonthlyPlan::query()->firstOrFail();
        $commitment = $plan->commitments()->firstOrFail();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/submit")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/approve")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/start")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", ['notes' => 'Ready'])->assertRedirect();

        $this->actingAs($admin)
            ->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/return", ['notes' => ''])
            ->assertSessionHasErrors('notes');

        $this->actingAs($admin)
            ->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/return", ['notes' => 'Need more detail'])
            ->assertRedirect();

        $this->assertSame('returned', $commitment->fresh()->status);
        $this->assertSame(1, MonthlyCommitment::query()->where('status', 'returned')->count());
    }

    public function test_capacity_is_plan_set_and_approve_respects_open_linked_task(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'capacity_hours_per_assignee' => 8,
            'commitments' => [
                [
                    'title' => 'Heavy lift',
                    'expected_output' => 'Lift completed',
                    'priority' => 'high',
                    'due_date' => now()->endOfMonth()->toDateString(),
                    'requires_evidence' => false,
                    'estimated_hours' => 10,
                    'assignee_user_id' => $admin->id,
                ],
            ],
        ]))->assertRedirect();

        $plan = MonthlyPlan::query()->firstOrFail();
        $this->assertSame('8.00', $plan->capacity_hours_per_assignee);
        $this->assertTrue(app(MonthlyPlanMetrics::class)->for($plan)['over_capacity']);

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/submit")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/approve")->assertRedirect();

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'status' => 'in_progress',
            'title' => 'Linked work',
        ]);
        $commitment = $plan->commitments()->firstOrFail();
        $commitment->update(['task_id' => $task->id]);

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/start")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", ['notes' => 'Done'])->assertRedirect();
        $this->actingAs($admin)
            ->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/approve", ['notes' => 'ok', 'evidence_acknowledged' => true])
            ->assertSessionHasErrors('status');

        $task->update(['status' => 'completed']);
        $this->actingAs($admin)
            ->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/approve", ['notes' => 'ok', 'evidence_acknowledged' => true])
            ->assertRedirect();
        $this->assertSame('approved', $commitment->fresh()->status);
    }

    public function test_mid_week_amendment_check_in_and_carry_forward_backlink(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'commitments' => [
                [
                    'title' => 'Original',
                    'expected_output' => 'Original done',
                    'priority' => 'medium',
                    'due_date' => now()->endOfMonth()->toDateString(),
                    'assignee_user_id' => $admin->id,
                    'requires_evidence' => false,
                ],
            ],
        ]));
        $plan = MonthlyPlan::query()->firstOrFail();
        $commitment = $plan->commitments()->firstOrFail();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/submit")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/approve")->assertRedirect();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments", [
            'title' => 'Late add',
            'expected_output' => 'Late add done',
            'priority' => 'low',
            'due_date' => now()->endOfMonth()->toDateString(),
            'assignee_user_id' => $admin->id,
            'requires_evidence' => false,
            'amendment_note' => 'Scope change from standup',
        ])->assertRedirect();
        $this->assertSame(1, $plan->commitments()->where('title', 'Late add')->count());

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/check-in", [
            'progress_percent' => 40,
            'notes' => 'Halfway',
        ])->assertRedirect();
        $this->assertSame(40, $commitment->fresh()->progress_percent);

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/close", [
            'carry_forward' => true,
            'variance_reasons' => [
                $commitment->id => 'Not finished',
                $plan->commitments()->where('title', 'Late add')->value('id') => 'Also not finished',
            ],
        ])->assertRedirect();

        $this->assertNotNull($commitment->fresh()->carried_to_commitment_id);
        $next = MonthlyPlan::query()->where('id', '!=', $plan->id)->firstOrFail();
        $this->actingAs($admin)->get('/monthly-plans/review')->assertOk();
        $this->actingAs($admin)->get('/monthly-plans/my-month')->assertOk();
        $this->actingAs($admin)->get('/monthly-plans/rollup')->assertOk();
        $this->assertSame('draft', $next->status);
    }

    public function test_quick_add_commitment_on_show_page_defaults_output_and_assignee(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/monthly-plans', $this->payload(['commitments' => []]))->assertRedirect();
        $plan = MonthlyPlan::query()->firstOrFail();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments", [
            'title' => 'Ship release notes',
            'priority' => 'medium',
            'due_date' => $plan->period_end->toDateString(),
            'estimated_hours' => 1,
            'requires_evidence' => false,
        ])->assertRedirect();

        $row = $plan->commitments()->firstOrFail();
        $this->assertSame('Ship release notes', $row->title);
        $this->assertSame('Ship release notes', $row->expected_output);
        $this->assertSame($plan->owner_user_id, $row->assignee_user_id);
    }

    public function test_pull_open_task_into_draft_plan(): void
    {
        $admin = $this->userWithPermissions([...self::ALL, 'tasks.view'], DataScope::All);
        $this->actingAs($admin)->post('/monthly-plans', $this->payload(['commitments' => []]))->assertRedirect();
        $plan = MonthlyPlan::query()->firstOrFail();

        $task = Task::factory()->create([
            'organizational_unit_id' => $this->unit->id,
            'title' => 'Pull me',
            'status' => 'todo',
            'estimated_hours' => 3,
        ]);

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/pull", [
            'task_ids' => [$task->id],
        ])->assertRedirect();

        $row = $plan->commitments()->firstOrFail();
        $this->assertSame('Pull me', $row->title);
        $this->assertSame($task->id, $row->task_id);
        $this->assertSame('3.00', $row->estimated_hours);
    }

    public function test_returned_commitment_can_be_resubmitted_directly_for_approval(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/monthly-plans', $this->payload([
            'commitments' => [
                [
                    'title' => 'Resubmittable deliverable',
                    'expected_output' => 'Deliverable completed',
                    'priority' => 'medium',
                    'due_date' => '2026-05-08',
                    'estimated_hours' => 2,
                    'requires_evidence' => false,
                ],
            ],
        ]))->assertRedirect();
        $plan = MonthlyPlan::query()->firstOrFail();
        $commitment = $plan->commitments()->firstOrFail();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/submit")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/approve")->assertRedirect();

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/start")->assertRedirect();
        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", [
            'notes' => 'Initial deliverable submission.',
        ])->assertRedirect();
        $this->assertSame('submitted', $commitment->fresh()->status);

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/return", [
            'notes' => 'Please revise the summary.',
        ])->assertRedirect();
        $this->assertSame('returned', $commitment->fresh()->status);

        $this->actingAs($admin)->post("/monthly-plans/{$plan->id}/commitments/{$commitment->id}/submit", [
            'notes' => 'Revised summary based on feedback.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('submitted', $commitment->fresh()->status);
    }
}
