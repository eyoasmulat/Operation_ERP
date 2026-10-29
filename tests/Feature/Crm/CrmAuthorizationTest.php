<?php

namespace Tests\Feature\Crm;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A signed-in user with NO CRM role/grants. Roles and grants are covered once
 * tests use InteractsWithAccessControl (see AUTHZ.md).
 */
class CrmAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_stranger_cannot_open_someone_elses_lead(): void
    {
        $lead = Lead::factory()->create(['owner_id' => User::factory()->create()->id, 'assigned_to_id' => null]);

        $this->actingAs(User::factory()->create())->get("/crm/leads/{$lead->id}")->assertForbidden();
    }

    public function test_assignee_can_open_the_lead_assigned_to_them(): void
    {
        $me = User::factory()->create();
        $lead = Lead::factory()->create(['owner_id' => User::factory()->create()->id, 'assigned_to_id' => $me->id]);

        $this->actingAs($me)->get("/crm/leads/{$lead->id}")->assertOk();
    }

    public function test_lead_table_lists_only_reachable_leads(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Lead::factory()->create(['owner_id' => $other->id, 'assigned_to_id' => null]);
        $mine = Lead::factory()->create(['owner_id' => $other->id, 'assigned_to_id' => $me->id]);

        $rows = $this->actingAs($me)->getJson('/crm/leads/data?draw=1&start=0&length=25')->assertOk()->json('data');

        $this->assertCount(1, $rows);
        $this->assertStringContainsString('/crm/leads/'.$mine->id, $rows[0]['name']);
    }

    public function test_reports_need_the_reports_permission(): void
    {
        $this->actingAs(User::factory()->create())->get('/crm/reports')->assertForbidden();
    }
}
