<?php

namespace Tests\Feature\Crm;

use App\Models\AuditLog;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\PipelineStageTransition;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class PipelineStageManagementTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
    }

    private function stage(string $slug): PipelineStage
    {
        return PipelineStage::query()->where('slug', $slug)->firstOrFail();
    }

    private function viewer(): User
    {
        return $this->userWithPermissions(['crm_settings.view']);
    }

    private function manager(): User
    {
        return $this->crmUser();
    }

    public function test_the_stage_page_requires_authentication_and_the_view_permission(): void
    {
        $this->get(route('crm.pipeline-stages.index'))->assertRedirect('/login');

        $this->actingAs($this->userWithPermissions(['crm_leads.view']))
            ->get(route('crm.pipeline-stages.index'))
            ->assertForbidden();

        $this->actingAs($this->crmUser())
            ->get(route('crm.pipeline-stages.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/settings/pipeline-stages')
                ->has('stages', 5)
                ->where('stages.0.slug', 'qualification'));
    }

    public function test_stage_management_writes_require_the_manage_permission(): void
    {
        $viewer = $this->viewer();
        $stage = $this->stage('qualification');
        $transitionsBefore = PipelineStageTransition::query()->count();

        $this->actingAs($viewer)
            ->post(route('crm.pipeline-stages.store'), [
                'name' => 'Discovery',
                'slug' => 'discovery',
                'win_probability' => 25,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->patch(route('crm.pipeline-stages.reorder'), ['stage_ids' => [5, 4, 3, 2, 1]])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->patch(route('crm.pipeline-stages.update', $stage), ['is_active' => false])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->patch(route('crm.pipeline-stage-transitions.update'), [
                'from_stage_id' => $stage->id,
                'to_stage_id' => $this->stage('proposal')->id,
                'allowed' => true,
            ])
            ->assertForbidden();

        $this->assertSame(5, PipelineStage::query()->count());
        $this->assertTrue($stage->fresh()->is_active);
        $this->assertSame($transitionsBefore, PipelineStageTransition::query()->count());
    }

    public function test_a_manager_can_create_a_stage_at_the_end_of_the_order(): void
    {
        $manager = $this->crmUser();

        $this->actingAs($manager)
            ->from(route('crm.pipeline-stages.index'))
            ->post(route('crm.pipeline-stages.store'), [
                'name' => 'Discovery',
                'slug' => 'discovery',
                'win_probability' => 25,
                'is_won' => false,
                'is_lost' => false,
            ])
            ->assertRedirect(route('crm.pipeline-stages.index'))
            ->assertSessionHas('success', 'Pipeline stage created.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pipeline_stages', [
            'name' => 'Discovery',
            'slug' => 'discovery',
            'win_probability' => 25,
            'sort_order' => 6,
            'is_active' => true,
        ]);
        $this->assertTrue(AuditLog::query()->where('event', 'pipeline_stage.created')->exists());
    }

    public function test_a_duplicate_slug_is_rejected(): void
    {
        $this->actingAs($this->crmUser())
            ->post(route('crm.pipeline-stages.store'), [
                'name' => 'Proposal copy',
                'slug' => 'proposal',
                'win_probability' => 40,
            ])
            ->assertSessionHasErrors(['slug' => 'The slug has already been taken.']);

        $this->assertSame(5, PipelineStage::query()->count());
    }

    public function test_a_malformed_slug_is_rejected(): void
    {
        $this->actingAs($this->crmUser())
            ->post(route('crm.pipeline-stages.store'), [
                'name' => 'Bad slug',
                'slug' => 'My Stage!',
                'win_probability' => 40,
            ])
            ->assertSessionHasErrors([
                'slug' => 'The slug may only contain lowercase letters, numbers and dashes.',
            ]);
    }

    public function test_win_probability_must_be_within_bounds(): void
    {
        $this->actingAs($this->crmUser())
            ->post(route('crm.pipeline-stages.store'), [
                'name' => 'Too sure',
                'slug' => 'too-sure',
                'win_probability' => 150,
            ])
            ->assertSessionHasErrors([
                'win_probability' => 'The win probability field must be between 0 and 100.',
            ]);
    }

    public function test_a_stage_cannot_be_both_won_and_lost(): void
    {
        $this->actingAs($this->crmUser())
            ->post(route('crm.pipeline-stages.store'), [
                'name' => 'Confused',
                'slug' => 'confused',
                'win_probability' => 50,
                'is_won' => true,
                'is_lost' => true,
            ])
            ->assertSessionHasErrors(['is_won' => 'A stage cannot be both a won and a lost stage.']);
    }

    public function test_stage_order_can_be_changed(): void
    {
        $ids = PipelineStage::query()->orderBy('sort_order')->pluck('id')->all();
        $reversed = array_reverse($ids);

        $this->actingAs($this->crmUser())
            ->from(route('crm.pipeline-stages.index'))
            ->patch(route('crm.pipeline-stages.reorder'), ['stage_ids' => $reversed])
            ->assertRedirect(route('crm.pipeline-stages.index'))
            ->assertSessionHasNoErrors();

        foreach ($reversed as $position => $id) {
            $this->assertDatabaseHas('pipeline_stages', ['id' => $id, 'sort_order' => $position + 1]);
        }

        $this->assertTrue(AuditLog::query()->where('event', 'pipeline_stage.updated')->exists());
    }

    public function test_reorder_rejects_a_list_that_is_not_the_full_current_set(): void
    {
        $ids = PipelineStage::query()->orderBy('sort_order')->pluck('id')->all();
        $original = PipelineStage::query()->orderBy('sort_order')->pluck('sort_order', 'id')->all();

        $this->actingAs($this->crmUser())
            ->patch(route('crm.pipeline-stages.reorder'), ['stage_ids' => array_slice($ids, 0, 3)])
            ->assertSessionHasErrors([
                'stage_ids' => 'The stage list changed while you were editing. Reload the page and try again.',
            ]);

        $this->actingAs($this->crmUser())
            ->patch(route('crm.pipeline-stages.reorder'), ['stage_ids' => [999999, ...$ids]])
            ->assertSessionHasErrors('stage_ids.0');

        $this->assertSame(
            $original,
            PipelineStage::query()->pluck('sort_order', 'id')->all(),
            'Rejected reorders must not change any stage order.',
        );
    }

    public function test_a_stage_can_be_deactivated_and_reactivated(): void
    {
        $manager = $this->crmUser();
        $proposal = $this->stage('proposal');

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stages.update', $proposal), ['is_active' => false])
            ->assertSessionHas('success', 'Pipeline stage deactivated.')
            ->assertSessionHasNoErrors();

        $this->assertFalse($proposal->fresh()->is_active);

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stages.update', $proposal), ['is_active' => true])
            ->assertSessionHas('success', 'Pipeline stage activated.');

        $this->assertTrue($proposal->fresh()->is_active);
        $this->assertTrue(AuditLog::query()->where('event', 'pipeline_stage.updated')->exists());
    }

    public function test_the_last_active_stage_cannot_be_deactivated(): void
    {
        $manager = $this->crmUser();

        foreach (['qualification', 'proposal', 'negotiation', 'won'] as $slug) {
            $this->actingAs($manager)
                ->patch(route('crm.pipeline-stages.update', $this->stage($slug)), ['is_active' => false])
                ->assertSessionHasNoErrors();
        }

        $last = $this->stage('lost');

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stages.update', $last), ['is_active' => false])
            ->assertSessionHasErrors([
                'is_active' => 'Keep at least one active stage so opportunities can still be created.',
            ]);

        $this->assertTrue($last->fresh()->is_active);
    }

    public function test_defining_a_transition_enables_a_previously_blocked_move(): void
    {
        $manager = $this->crmUser();
        $qualification = $this->stage('qualification');
        $negotiation = $this->stage('negotiation');

        $this->assertSame(0, PipelineStageTransition::query()
            ->where('from_stage_id', $qualification->id)
            ->where('to_stage_id', $negotiation->id)
            ->count());

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stage-transitions.update'), [
                'from_stage_id' => $qualification->id,
                'to_stage_id' => $negotiation->id,
                'allowed' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PipelineStageTransition::query()
            ->where('from_stage_id', $qualification->id)
            ->where('to_stage_id', $negotiation->id)
            ->count());
        $this->assertTrue(AuditLog::query()->where('event', 'pipeline_stage.transitions_updated')->exists());

        $opportunity = Opportunity::factory()->create([
            'owner_id' => $manager->id,
            'pipeline_stage_id' => $qualification->id,
        ]);

        $this->actingAs($manager)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $negotiation->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($negotiation->id, $opportunity->refresh()->pipeline_stage_id);
    }

    public function test_transition_toggles_are_idempotent_and_self_transitions_are_rejected(): void
    {
        $manager = $this->crmUser();
        $qualification = $this->stage('qualification');
        $negotiation = $this->stage('negotiation');

        $payload = [
            'from_stage_id' => $qualification->id,
            'to_stage_id' => $negotiation->id,
            'allowed' => true,
        ];

        $this->actingAs($manager)->patch(route('crm.pipeline-stage-transitions.update'), $payload)
            ->assertSessionHasNoErrors();
        $this->actingAs($manager)->patch(route('crm.pipeline-stage-transitions.update'), $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PipelineStageTransition::query()
            ->where('from_stage_id', $qualification->id)
            ->where('to_stage_id', $negotiation->id)
            ->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'pipeline_stage.transitions_updated')->count());

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stage-transitions.update'), [...$payload, 'allowed' => false])
            ->assertSessionHasNoErrors();
        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stage-transitions.update'), [...$payload, 'allowed' => false])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, PipelineStageTransition::query()
            ->where('from_stage_id', $qualification->id)
            ->where('to_stage_id', $negotiation->id)
            ->count());
        $this->assertSame(2, AuditLog::query()->where('event', 'pipeline_stage.transitions_updated')->count());

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stage-transitions.update'), [
                'from_stage_id' => $qualification->id,
                'to_stage_id' => $qualification->id,
                'allowed' => true,
            ])
            ->assertSessionHasErrors(['to_stage_id' => 'A stage cannot transition to itself.']);
    }

    public function test_stage_can_be_fully_updated(): void
    {
        $manager = $this->manager();
        $stage = $this->stage('qualification');

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stages.update', $stage), [
                'name' => 'Initial Discovery',
                'win_probability' => 25,
                'color' => 'indigo',
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $stage->refresh();
        $this->assertSame('Initial Discovery', $stage->name);
        $this->assertSame(25, $stage->win_probability);
        $this->assertSame('indigo', $stage->color);
    }

    public function test_stage_cannot_be_both_won_and_lost(): void
    {
        $manager = $this->manager();
        $stage = $this->stage('qualification');

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stages.update', $stage), [
                'is_won' => true,
                'is_lost' => true,
            ])
            ->assertSessionHasErrors(['is_won']);
    }

    public function test_deactivating_stage_with_open_opportunities_is_blocked(): void
    {
        $manager = $this->manager();
        $stage = $this->stage('qualification');

        Opportunity::factory()->create([
            'pipeline_stage_id' => $stage->id,
            'won_at' => null,
            'lost_at' => null,
        ]);

        $this->actingAs($manager)
            ->patch(route('crm.pipeline-stages.update', $stage), [
                'is_active' => false,
            ])
            ->assertSessionHasErrors(['is_active']);

        $this->assertTrue($stage->fresh()->is_active);
    }
}
