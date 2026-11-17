<?php

namespace Tests\Feature\Crm;

use App\Models\Opportunity;
use App\Models\OpportunityStageHistory;
use App\Models\PipelineStage;
use App\Models\PipelineStageTransition;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class OpportunityStageTransitionTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_a_user_can_move_an_opportunity_to_an_allowed_stage(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $proposal = $this->stage('proposal');

        $this->actingAs($user)
            ->from(route('crm.opportunities.show', $opportunity))
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $proposal->id,
                'note' => 'Ready for a proposal',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $opportunity->refresh();
        $this->assertSame($proposal->id, $opportunity->pipeline_stage_id);
        $this->assertNull($opportunity->lost_reason);
        $this->assertNull($opportunity->lost_at);
        $this->assertNull($opportunity->won_at);

        $this->assertDatabaseHas('opportunity_stage_histories', [
            'opportunity_id' => $opportunity->id,
            'from_stage_id' => $this->stage('qualification')->id,
            'to_stage_id' => $proposal->id,
            'changed_by' => $user->id,
            'note' => 'Ready for a proposal',
        ]);
        $this->assertSame(1, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_an_invalid_stage_transition_is_rejected(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $qualificationId = $opportunity->pipeline_stage_id;
        $won = $this->stage('won');

        $this->actingAs($user)
            ->from(route('crm.opportunities.show', $opportunity))
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $won->id,
            ])
            ->assertRedirect(route('crm.opportunities.show', $opportunity))
            ->assertSessionHasErrors(['pipeline_stage_id' => 'That stage transition is not allowed.']);

        $opportunity->refresh();
        $this->assertSame($qualificationId, $opportunity->pipeline_stage_id);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_moving_to_lost_requires_a_reason(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $lost = $this->stage('lost');

        $this->actingAs($user)
            ->from(route('crm.opportunities.show', $opportunity))
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $lost->id,
            ])
            ->assertRedirect(route('crm.opportunities.show', $opportunity))
            ->assertSessionHasErrors(['lost_reason' => 'Give a reason before marking an opportunity as lost.']);

        $opportunity->refresh();
        $this->assertSame($this->stage('qualification')->id, $opportunity->pipeline_stage_id);
        $this->assertNull($opportunity->lost_reason);
        $this->assertNull($opportunity->lost_at);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_moving_to_lost_saves_the_reason_with_the_stage_change(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $lost = $this->stage('lost');

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $lost->id,
                'lost_reason' => 'Budget withdrawn',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $opportunity->refresh();
        $this->assertSame($lost->id, $opportunity->pipeline_stage_id);
        $this->assertSame('Budget withdrawn', $opportunity->lost_reason);
        $this->assertNotNull($opportunity->lost_at);
        $this->assertNull($opportunity->won_at);

        $this->assertDatabaseHas('opportunity_stage_histories', [
            'opportunity_id' => $opportunity->id,
            'from_stage_id' => $this->stage('qualification')->id,
            'to_stage_id' => $lost->id,
            'changed_by' => $user->id,
        ]);
    }

    public function test_a_failed_transition_does_not_save_the_loss_reason(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $won = $this->stage('won');

        $this->actingAs($user)
            ->from(route('crm.opportunities.show', $opportunity))
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $won->id,
                'lost_reason' => 'Should not persist',
            ])
            ->assertSessionHasErrors('pipeline_stage_id');

        $opportunity->refresh();
        $this->assertSame($this->stage('qualification')->id, $opportunity->pipeline_stage_id);
        $this->assertNull($opportunity->lost_reason);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_a_stored_loss_reason_is_not_used_when_the_transition_omits_it(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user, ['lost_reason' => 'Old reason']);
        $lost = $this->stage('lost');

        $this->actingAs($user)
            ->from(route('crm.opportunities.show', $opportunity))
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $lost->id,
            ])
            ->assertSessionHasErrors('lost_reason');

        $opportunity->refresh();
        $this->assertSame($this->stage('qualification')->id, $opportunity->pipeline_stage_id);
        $this->assertSame('Old reason', $opportunity->lost_reason);
        $this->assertNull($opportunity->lost_at);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_repeating_a_completed_transition_does_not_duplicate_stage_history(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $proposal = $this->stage('proposal');

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $proposal->id,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->from(route('crm.opportunities.show', $opportunity))
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $proposal->id,
            ])
            ->assertRedirect(route('crm.opportunities.show', $opportunity))
            ->assertSessionHasErrors(['pipeline_stage_id' => 'The opportunity is already in that stage.']);

        $this->assertSame(1, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
        $this->assertSame($proposal->id, $opportunity->refresh()->pipeline_stage_id);
    }

    public function test_guests_cannot_change_opportunity_stages(): void
    {
        $opportunity = $this->opportunityFor(User::factory()->create());

        $this->post(route('crm.opportunities.transition', $opportunity), [
            'pipeline_stage_id' => $this->stage('proposal')->id,
        ])->assertRedirect('/login');

        $this->assertSame($this->stage('qualification')->id, $opportunity->refresh()->pipeline_stage_id);
    }

    public function test_a_user_without_change_stage_permission_cannot_move_an_opportunity(): void
    {
        $this->syncPermissions();
        $user = $this->userWithPermissions([
            'crm_opportunities.view',
            'crm_opportunities.update',
        ]);
        $opportunity = $this->opportunityFor($user);
        $proposal = $this->stage('proposal');

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $proposal->id,
            ])
            ->assertForbidden();

        $this->assertSame($this->stage('qualification')->id, $opportunity->refresh()->pipeline_stage_id);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_transition_into_lost_saves_reason_in_history(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $lost = $this->stage('lost');

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $lost->id,
                'lost_reason' => 'Client chose competitor',
            ])
            ->assertRedirect();

        $opportunity->refresh();
        $this->assertSame('Client chose competitor', $opportunity->lost_reason);

        $history = OpportunityStageHistory::query()
            ->where('opportunity_id', $opportunity->id)
            ->where('to_stage_id', $lost->id)
            ->firstOrFail();

        $this->assertSame('Client chose competitor', $history->lost_reason);
    }

    public function test_transition_out_of_lost_preserves_previous_reason_in_history(): void
    {
        $user = $this->crmUser();
        $lost = $this->stage('lost');
        $qualification = $this->stage('qualification');
        $opportunity = Opportunity::factory()->create([
            'owner_id' => $user->id,
            'pipeline_stage_id' => $lost->id,
            'lost_reason' => 'Budget withdrawn',
            'lost_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $qualification->id,
            ])
            ->assertRedirect();

        $opportunity->refresh();
        $this->assertNull($opportunity->lost_reason);

        $history = OpportunityStageHistory::query()
            ->where('opportunity_id', $opportunity->id)
            ->where('from_stage_id', $lost->id)
            ->where('to_stage_id', $qualification->id)
            ->firstOrFail();

        $this->assertSame('Budget withdrawn', $history->lost_reason);
    }

    public function test_transition_out_of_lost_clears_current_opportunity_reason(): void
    {
        $user = $this->crmUser();
        $lost = $this->stage('lost');
        $qualification = $this->stage('qualification');
        $opportunity = Opportunity::factory()->create([
            'owner_id' => $user->id,
            'pipeline_stage_id' => $lost->id,
            'lost_reason' => 'Lost to competitor',
            'lost_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $qualification->id,
            ])
            ->assertRedirect();

        $opportunity->refresh();
        $this->assertNull($opportunity->lost_reason);
        $this->assertNull($opportunity->lost_at);
        $this->assertSame($qualification->id, $opportunity->pipeline_stage_id);
    }

    public function test_transition_into_lost_without_reason_fails(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $lost = $this->stage('lost');

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $lost->id,
            ])
            ->assertSessionHasErrors(['lost_reason' => 'Give a reason before marking an opportunity as lost.']);

        $opportunity->refresh();
        $this->assertSame($this->stage('qualification')->id, $opportunity->pipeline_stage_id);
        $this->assertNull($opportunity->lost_reason);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_failed_transition_does_not_create_partial_history_or_audit(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $won = $this->stage('won');

        $this->actingAs($user)
            ->from(route('crm.opportunities.show', $opportunity))
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $won->id,
                'lost_reason' => 'Should not persist',
            ])
            ->assertSessionHasErrors('pipeline_stage_id');

        $opportunity->refresh();
        $this->assertSame($this->stage('qualification')->id, $opportunity->pipeline_stage_id);
        $this->assertNull($opportunity->lost_reason);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_transition_into_inactive_stage_is_rejected(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $qualification = $this->stage('qualification');
        $inactive = PipelineStage::create([
            'name' => 'Inactive Stage',
            'slug' => 'inactive-stage',
            'is_active' => false,
            'sort_order' => 99,
        ]);
        // Add a transition from qualification to inactive stage
        PipelineStageTransition::create([
            'from_stage_id' => $qualification->id,
            'to_stage_id' => $inactive->id,
        ]);

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $inactive->id,
            ])
            ->assertSessionHasErrors(['pipeline_stage_id' => 'Cannot move to an inactive stage.']);

        $opportunity->refresh();
        $this->assertSame($qualification->id, $opportunity->pipeline_stage_id);
        $this->assertSame(0, OpportunityStageHistory::query()->where('opportunity_id', $opportunity->id)->count());
    }

    public function test_board_controller_move_uses_same_validation(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user);
        $lost = $this->stage('lost');

        // Missing lost_reason should fail
        $this->actingAs($user)
            ->post(route('crm.opportunities.board.move', $opportunity), [
                'pipeline_stage_id' => $lost->id,
            ])
            ->assertSessionHasErrors(['lost_reason' => 'Give a reason before marking an opportunity as lost.']);

        // Valid transition should succeed
        $this->actingAs($user)
            ->post(route('crm.opportunities.board.move', $opportunity), [
                'pipeline_stage_id' => $lost->id,
                'lost_reason' => 'Budget withdrawn',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $opportunity->refresh();
        $this->assertSame($lost->id, $opportunity->pipeline_stage_id);
        $this->assertSame('Budget withdrawn', $opportunity->lost_reason);

        $history = OpportunityStageHistory::query()
            ->where('opportunity_id', $opportunity->id)
            ->where('to_stage_id', $lost->id)
            ->firstOrFail();
        $this->assertSame('Budget withdrawn', $history->lost_reason);
    }

    /** A stale reason on a non-lost opportunity is discarded, never recorded as if the stage were Lost. */
    public function test_leaving_a_non_lost_stage_does_not_record_a_stale_loss_reason_in_history(): void
    {
        $user = $this->crmUser();
        $opportunity = $this->opportunityFor($user, ['lost_reason' => 'Stale reason']);
        $proposal = $this->stage('proposal');

        $this->actingAs($user)
            ->post(route('crm.opportunities.transition', $opportunity), [
                'pipeline_stage_id' => $proposal->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $opportunity->refresh();
        $this->assertNull($opportunity->lost_reason);

        $history = OpportunityStageHistory::query()
            ->where('opportunity_id', $opportunity->id)
            ->where('to_stage_id', $proposal->id)
            ->firstOrFail();
        $this->assertNull($history->lost_reason);
    }

    public function test_opportunity_index_filters_owners_to_users_who_can_create_opportunities(): void
    {
        $creator = $this->crmUser();

        $unauthorizedUser = User::factory()->create([
            'name' => 'Regular User Cannot Create Opp',
            'email' => 'regular_opp@example.com',
        ]);

        $response = $this->actingAs($creator)->get('/crm/opportunities');
        $response->assertOk();

        $owners = $response->viewData('page')['props']['owners'];
        $ownerIds = collect($owners)->pluck('id')->all();

        $this->assertContains($creator->id, $ownerIds);
        $this->assertNotContains($unauthorizedUser->id, $ownerIds);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function opportunityFor(User $owner, array $overrides = []): Opportunity
    {
        return Opportunity::factory()->create(array_merge([
            'owner_id' => $owner->id,
            'pipeline_stage_id' => $this->stage('qualification')->id,
        ], $overrides));
    }

    private function stage(string $slug): PipelineStage
    {
        return PipelineStage::query()->where('slug', $slug)->firstOrFail();
    }
}
