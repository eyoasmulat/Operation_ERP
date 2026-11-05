<?php

namespace Tests\Feature\Crm;

use App\Models\FollowUpRule;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class FollowUpRuleManagementTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_follow_up_rules_index_requires_permission(): void
    {
        $this->get(route('crm.follow-ups.index'))->assertRedirect('/login');

        $this->actingAs($this->userWithPermissions(['crm_leads.view']))
            ->get(route('crm.follow-ups.index'))
            ->assertForbidden();

        $this->actingAs($this->crmUser())
            ->get(route('crm.follow-ups.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/settings/follow-ups')
                ->has('rules')
                ->has('supportedTriggers'));
    }

    public function test_can_create_a_follow_up_rule(): void
    {
        $admin = $this->crmUser();

        $this->actingAs($admin)
            ->post(route('crm.follow-ups.store'), [
                'name' => 'Opportunity Won Celebration Follow-Up',
                'trigger_entity' => 'opportunity',
                'trigger_event' => 'won',
                'activity_subject' => 'Send onboarding gift',
                'due_days' => 5,
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('follow_up_rules', [
            'name' => 'Opportunity Won Celebration Follow-Up',
            'trigger_entity' => 'opportunity',
            'trigger_event' => 'won',
            'due_days' => 5,
        ]);
    }

    public function test_invalid_trigger_event_fails_validation(): void
    {
        $admin = $this->crmUser();

        $this->actingAs($admin)
            ->post(route('crm.follow-ups.store'), [
                'name' => 'Invalid Event Rule',
                'trigger_entity' => 'contact',
                'trigger_event' => 'won', // won is only valid for opportunity, not contact
                'activity_subject' => 'Call contact',
                'due_days' => 2,
            ])
            ->assertSessionHasErrors(['trigger_event']);
    }

    public function test_can_update_a_follow_up_rule(): void
    {
        $admin = $this->crmUser();
        $rule = FollowUpRule::query()->firstOrFail();

        $this->actingAs($admin)
            ->put(route('crm.follow-ups.update', $rule), [
                'name' => 'Renamed Rule Subject',
                'activity_subject' => 'Updated activity subject',
                'due_days' => 7,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $rule->refresh();
        $this->assertSame('Renamed Rule Subject', $rule->name);
        $this->assertSame('Updated activity subject', $rule->activity_subject);
        $this->assertSame(7, $rule->due_days);
    }

    public function test_can_toggle_follow_up_rule_active_state(): void
    {
        $admin = $this->crmUser();
        $rule = FollowUpRule::query()->firstOrFail();
        $initial = $rule->is_active;

        $this->actingAs($admin)
            ->patch(route('crm.follow-ups.toggle', $rule))
            ->assertRedirect();

        $this->assertSame(! $initial, $rule->fresh()->is_active);

        $this->actingAs($admin)
            ->patch(route('crm.follow-ups.toggle', $rule))
            ->assertRedirect();

        $this->assertSame($initial, $rule->fresh()->is_active);
    }

    public function test_can_delete_follow_up_rule(): void
    {
        $admin = $this->crmUser();
        $rule = FollowUpRule::query()->create([
            'name' => 'Temporary Rule',
            'trigger_entity' => 'lead',
            'trigger_event' => 'created',
            'activity_subject' => 'Call lead',
            'due_days' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('crm.follow-ups.destroy', $rule))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseMissing('follow_up_rules', ['id' => $rule->id]);
    }
}
