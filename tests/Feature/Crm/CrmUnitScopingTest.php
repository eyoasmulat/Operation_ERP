<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Enums\CustomerPartyType;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\EmployeeProfile;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitRole;
use App\Models\Permission;
use App\Models\PipelineStage;
use App\Models\Role;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Crm\CrmUnitResolver;
use App\Services\Crm\LeadAssignmentService;
use App\Services\Crm\LeadConversionService;
use App\Services\Crm\LeadIntakeService;
use App\Services\Crm\OpportunityPipelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CrmUnitScopingTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $marketing;

    private OrganizationalUnit $teamA;

    private OrganizationalUnit $teamB;

    private OrganizationalUnit $tenderDept;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();

        $this->marketing = OrganizationalUnit::factory()->create(['name' => 'Marketing', 'code' => 'MKT']);
        $this->teamA = OrganizationalUnit::factory()->create(['name' => 'Field Team A', 'code' => 'MKT-A', 'parent_id' => $this->marketing->id]);
        $this->teamB = OrganizationalUnit::factory()->create(['name' => 'Field Team B', 'code' => 'MKT-B', 'parent_id' => $this->marketing->id]);
        $this->tenderDept = OrganizationalUnit::factory()->create(['name' => 'Tender Department', 'code' => 'TND']);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function memberInUnit(OrganizationalUnit $unit, DataScope $scope, array $permissions): User
    {
        $role = Role::query()->create([
            'name' => 'role_'.uniqid(),
            'guard_name' => 'web',
            'data_scope' => $scope->value,
            'is_active' => true,
        ]);
        $role->syncPermissions($permissions);

        $user = User::factory()->create();
        $user->assignRole($role);

        $profile = EmployeeProfile::factory()->create([
            'user_id' => $user->id,
            'organizational_unit_id' => $unit->id,
        ]);

        OrganizationalMembership::query()->create([
            'organizational_unit_id' => $unit->id,
            'employee_profile_id' => $profile->id,
            'is_primary' => true,
            'started_at' => now()->subMonth(),
        ]);

        return $user;
    }

    public function test_own_unit_and_unit_tree_scoping_enforced_across_core_crm_models(): void
    {
        $crmPerms = [
            'crm_leads.view',
            'crm_opportunities.view',
            'crm_customers.view',
            'crm_activities.view',
        ];

        $repA1 = $this->memberInUnit($this->teamA, DataScope::Own, $crmPerms);
        $repA2 = $this->memberInUnit($this->teamA, DataScope::Own, $crmPerms);
        $leadA = $this->memberInUnit($this->teamA, DataScope::Unit, $crmPerms);
        $repB1 = $this->memberInUnit($this->teamB, DataScope::Own, $crmPerms);
        $directorMkt = $this->memberInUnit($this->marketing, DataScope::UnitTree, $crmPerms);
        $tenderOfficer = $this->memberInUnit($this->tenderDept, DataScope::Unit, $crmPerms);
        $noCrmPermTeamA = $this->memberInUnit($this->teamA, DataScope::Unit, ['tasks.view']);

        $stage = PipelineStage::query()->create([
            'name' => 'Qualification',
            'slug' => 'qualification',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Creating records auto-fills organizational_unit_id from assignee/owner's primary unit!
        $leadTeamA = Lead::query()->create([
            'number' => 'LEAD-A-001',
            'first_name' => 'Abebe',
            'last_name' => 'Bikila',
            'status' => LeadStatus::New->value,
            'owner_id' => $repA1->id,
            'assigned_to_id' => $repA1->id,
        ]);
        $leadTeamB = Lead::query()->create([
            'number' => 'LEAD-B-001',
            'first_name' => 'Kebede',
            'last_name' => 'Tesfaye',
            'status' => LeadStatus::New->value,
            'owner_id' => $repB1->id,
            'assigned_to_id' => $repB1->id,
        ]);
        $leadTender = Lead::query()->create([
            'number' => 'LEAD-T-001',
            'first_name' => 'Ministry',
            'last_name' => 'Procurement',
            'status' => LeadStatus::New->value,
            'owner_id' => $tenderOfficer->id,
            'assigned_to_id' => $tenderOfficer->id,
        ]);

        $this->assertSame($this->teamA->id, $leadTeamA->organizational_unit_id);
        $this->assertSame($this->teamB->id, $leadTeamB->organizational_unit_id);
        $this->assertSame($this->tenderDept->id, $leadTender->organizational_unit_id);

        $oppTeamA = Opportunity::query()->create([
            'number' => 'OPP-A-001',
            'name' => 'Team A Deal',
            'pipeline_stage_id' => $stage->id,
            'estimated_amount' => 100000,
            'currency' => 'ETB',
            'owner_id' => $repA1->id,
            'assigned_to_id' => $repA1->id,
        ]);
        $oppTeamB = Opportunity::query()->create([
            'number' => 'OPP-B-001',
            'name' => 'Team B Deal',
            'pipeline_stage_id' => $stage->id,
            'estimated_amount' => 200000,
            'currency' => 'ETB',
            'owner_id' => $repB1->id,
            'assigned_to_id' => $repB1->id,
        ]);

        $orgA = Organization::query()->create([
            'number' => 'ORG-A-001',
            'name' => 'Alpha Co',
            'owner_id' => $repA1->id,
        ]);
        $customerA = Customer::query()->create([
            'number' => 'CUS-A-001',
            'party_type' => CustomerPartyType::Organization,
            'organization_id' => $orgA->id,
            'owner_id' => $repA1->id,
        ]);
        $activityA = Activity::query()->create([
            'number' => 'ACT-A-001',
            'type' => 'call',
            'subject' => 'Follow up call',
            'status' => 'open',
            'related_type' => 'lead',
            'related_id' => $leadTeamA->id,
            'owner_id' => $repA1->id,
            'assigned_to_id' => $repA1->id,
        ]);

        // 1. Own scope: repA2 cannot see repA1's lead or opportunity even though both are in Team A
        $this->assertSame([], Lead::query()->accessibleBy($repA2, 'crm_leads.view')->pluck('id')->all());
        $this->assertSame([$leadTeamA->id], Lead::query()->accessibleBy($repA1, 'crm_leads.view')->pluck('id')->all());

        // 2. Unit scope (Team Lead of Team A): sees Team A's Lead, Opp, Customer, Activity; NOT Team B or Tender
        $this->assertSame([$leadTeamA->id], Lead::query()->accessibleBy($leadA, 'crm_leads.view')->pluck('id')->all());
        $this->assertSame([$oppTeamA->id], Opportunity::query()->accessibleBy($leadA, 'crm_opportunities.view')->pluck('id')->all());
        $this->assertSame([$customerA->id], Customer::query()->accessibleBy($leadA, 'crm_customers.view')->pluck('id')->all());
        $this->assertSame([$activityA->id], Activity::query()->accessibleBy($leadA, 'crm_activities.view')->pluck('id')->all());

        $this->actingAs($leadA)->get("/crm/leads/{$leadTeamA->id}")->assertOk();
        $this->actingAs($leadA)->get("/crm/leads/{$leadTeamB->id}")->assertForbidden();
        $this->actingAs($leadA)->get("/crm/opportunities/{$oppTeamA->id}")->assertOk();
        $this->actingAs($leadA)->get("/crm/opportunities/{$oppTeamB->id}")->assertForbidden();

        // 3. UnitTree scope (Marketing Director): sees Team A + Team B, NOT Tender Dept
        $directorLeadIds = Lead::query()->accessibleBy($directorMkt, 'crm_leads.view')->orderBy('id')->pluck('id')->all();
        $this->assertSame([$leadTeamA->id, $leadTeamB->id], $directorLeadIds);
        $this->actingAs($directorMkt)->get("/crm/leads/{$leadTender->id}")->assertForbidden();

        // 4. Permission gate: Team A member without crm_leads.view sees zero leads and gets 403
        $this->assertSame([], Lead::query()->accessibleBy($noCrmPermTeamA, 'crm_leads.view')->pluck('id')->all());
        $this->actingAs($noCrmPermTeamA)->get("/crm/leads/{$leadTeamA->id}")->assertForbidden();
    }

    public function test_reassignment_conversion_and_won_attribution_freeze(): void
    {
        $repA = $this->memberInUnit($this->teamA, DataScope::All, [
            'crm_leads.view',
            'crm_leads.create',
            'crm_leads.update',
            'crm_leads.assign',
            'crm_leads.convert',
            'crm_contacts.create',
            'crm_organizations.create',
            'crm_customers.create',
            'crm_opportunities.create',
            'crm_opportunities.assign',
            'crm_opportunities.change_stage',
        ]);
        $repB = $this->memberInUnit($this->teamB, DataScope::Own, ['crm_leads.view']);

        $openStage = PipelineStage::query()->create([
            'name' => 'Proposal',
            'slug' => 'proposal',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $wonStage = PipelineStage::query()->create([
            'name' => 'Closed Won',
            'slug' => 'closed_won',
            'sort_order' => 2,
            'is_won' => true,
            'is_active' => true,
        ]);
        $openStage->allowedNextStages()->attach($wonStage->id);

        // 1. Lead created by repA starts in Team A
        $lead = Lead::query()->create([
            'number' => 'LEAD-CONV-001',
            'first_name' => 'Hanna',
            'last_name' => 'Mekonnen',
            'email' => 'hanna@example.com',
            'company_name' => 'Hanna Trading',
            'status' => LeadStatus::Qualified->value,
            'owner_id' => $repA->id,
            'assigned_to_id' => $repA->id,
        ]);
        $this->assertSame($this->teamA->id, $lead->organizational_unit_id);

        // 2. Reassigning open lead to repB updates unit to Team B
        app(LeadAssignmentService::class)->reassignLead($lead, $repA->id, $repB->id, $repA);
        $lead->refresh();
        $this->assertSame($this->teamB->id, $lead->organizational_unit_id);

        // 3. Converting lead propagates Team B to Customer, Contact, and Opportunity
        $result = app(LeadConversionService::class)->convert($lead, [
            'create_customer' => true,
            'create_opportunity' => true,
            'confirm_create_organization' => true,
            'opportunity_name' => 'Hanna Annual Deal',
            'pipeline_stage_id' => $openStage->id,
            'estimated_amount' => 500000,
        ], $repA);

        $this->assertSame($this->teamB->id, $result['contact']->organizational_unit_id);
        $this->assertSame($this->teamB->id, $result['customer']->organizational_unit_id);
        $this->assertSame($this->teamB->id, $result['opportunity']->organizational_unit_id);

        // 4. Mark Opportunity Won, then move repB to Team A -> Won Opportunity stays frozen on Team B!
        $wonOpp = app(OpportunityPipelineService::class)->transition($result['opportunity'], $wonStage->id, $repA);
        $this->assertNotNull($wonOpp->won_at);
        $this->assertSame($this->teamB->id, $wonOpp->organizational_unit_id);

        $repBProfile = EmployeeProfile::query()->where('user_id', $repB->id)->firstOrFail();
        OrganizationalMembership::query()->where('employee_profile_id', $repBProfile->id)->update(['ended_at' => now()]);
        OrganizationalMembership::query()->create([
            'organizational_unit_id' => $this->teamA->id,
            'employee_profile_id' => $repBProfile->id,
            'is_primary' => true,
            'started_at' => now(),
        ]);

        $this->assertSame($this->teamB->id, $wonOpp->fresh()->organizational_unit_id);
    }

    public function test_only_crm_accessible_teams_are_returned_by_resolver(): void
    {
        $itDept = OrganizationalUnit::query()->create([
            'name' => 'IT Department',
            'code' => 'IT',
            'type' => 'department',
            'is_active' => true,
        ]);

        $viewOnlyDept = OrganizationalUnit::query()->create([
            'name' => 'Audit Viewers',
            'code' => 'AUD',
            'type' => 'department',
            'is_active' => true,
        ]);

        // Even if a member of IT has a direct crm_leads.create role (e.g. Super Admin),
        // IT itself has no CRM unit role so it must NOT appear as a CRM team.
        $this->memberInUnit($itDept, DataScope::All, ['crm_leads.create']);

        // View-only unit role (no create permission) must also be excluded
        $viewOnlyRole = Role::query()->create(['name' => 'CRM Viewer Role', 'guard_name' => 'web']);
        $viewOnlyRole->givePermissionTo(Permission::findOrCreate('crm_leads.view', 'web'));

        OrganizationalUnitRole::query()->create([
            'organizational_unit_id' => $viewOnlyDept->id,
            'role_id' => $viewOnlyRole->id,
            'include_descendants' => true,
        ]);

        // Marketing department granted a cascading CRM create unit role -> includes Marketing, Team A, and Team B
        $crmRole = Role::query()->create(['name' => 'CRM Unit Role', 'guard_name' => 'web']);
        $crmRole->givePermissionTo(Permission::findOrCreate('crm_opportunities.create', 'web'));

        OrganizationalUnitRole::query()->create([
            'organizational_unit_id' => $this->marketing->id,
            'role_id' => $crmRole->id,
            'include_descendants' => true,
        ]);

        $crmUnitIds = CrmUnitResolver::crmAccessibleUnitIds();

        $this->assertContains($this->marketing->id, $crmUnitIds);
        $this->assertContains($this->teamA->id, $crmUnitIds);
        $this->assertContains($this->teamB->id, $crmUnitIds);
        $this->assertNotContains($itDept->id, $crmUnitIds);
        $this->assertNotContains($viewOnlyDept->id, $crmUnitIds);
    }

    public function test_crm_funnel_notifications_owner_preservation_and_intake_unit(): void
    {
        Notification::fake();

        $manager = $this->memberInUnit($this->marketing, DataScope::All, [
            'crm_leads.view',
            'crm_leads.create',
            'crm_leads.update',
            'crm_leads.assign',
            'crm_leads.convert',
            'crm_contacts.create',
            'crm_organizations.create',
            'crm_customers.create',
            'crm_opportunities.create',
            'crm_opportunities.assign',
            'crm_opportunities.change_stage',
        ]);
        $repB = $this->memberInUnit($this->teamB, DataScope::Own, ['crm_leads.view', 'crm_opportunities.view']);

        $stage1 = PipelineStage::query()->create(['name' => 'Discovery', 'slug' => 'discovery', 'sort_order' => 1, 'is_active' => true]);
        $stage2 = PipelineStage::query()->create(['name' => 'Proposal', 'slug' => 'proposal', 'sort_order' => 2, 'is_active' => true]);
        $wonStage = PipelineStage::query()->create(['name' => 'Closed Won', 'slug' => 'closed_won', 'sort_order' => 3, 'is_won' => true, 'is_active' => true]);
        $stage2->allowedNextStages()->attach($wonStage->id);

        // 1. Lead intake preserves explicit organizational_unit_id and notifies assigned rep
        $lead = app(LeadIntakeService::class)->create([
            'entry_mode' => 'new_person',
            'first_name' => 'Selam',
            'last_name' => 'Tesfaye',
            'email' => 'selam@example.com',
            'company_name' => 'Selam Logistics',
            'owner_id' => $repB->id,
            'assigned_to_id' => $repB->id,
            'organizational_unit_id' => $this->teamA->id,
        ], $manager);

        $this->assertSame($this->teamA->id, $lead->organizational_unit_id);
        Notification::assertSentTo($repB, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'crm.lead.assigned');

        // 2. Converting as manager preserves repB as owner on Contact, Customer, and Opportunity + notifies repB
        $result = app(LeadConversionService::class)->convert($lead, [
            'create_customer' => true,
            'create_opportunity' => true,
            'confirm_create_organization' => true,
            'opportunity_name' => 'Selam Fleet Deal',
            'pipeline_stage_id' => $stage2->id,
            'estimated_amount' => 120000,
        ], $manager);

        $this->assertSame($repB->id, $result['customer']->owner_id);
        $this->assertSame($repB->id, $result['opportunity']->owner_id);
        $this->assertSame($stage2->id, $result['opportunity']->pipeline_stage_id);
        Notification::assertSentTo($repB, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'crm.lead.converted');

        // 3. Transitioning to Closed Won notifies repB
        app(OpportunityPipelineService::class)->transition($result['opportunity'], $wonStage->id, $manager);
        Notification::assertSentTo($repB, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'crm.opportunity.won');

        // 4. Opportunity store respects chosen pipeline_stage_id (stage2 instead of stage1) and notifies assignee
        $this->actingAs($manager)
            ->post('/crm/opportunities', [
                'name' => 'Direct Proposal Deal',
                'pipeline_stage_id' => $stage2->id,
                'estimated_amount' => 75000,
                'assigned_to_id' => $repB->id,
            ])
            ->assertRedirect();

        $directOpp = Opportunity::query()->where('name', 'Direct Proposal Deal')->firstOrFail();
        $this->assertSame($stage2->id, $directOpp->pipeline_stage_id);
        Notification::assertSentTo($repB, OperationalAlert::class, fn (OperationalAlert $n) => $n->eventKey === 'crm.opportunity.assigned');
    }

    public function test_users_without_assign_permission_default_to_themselves_on_create(): void
    {
        $repA = $this->memberInUnit($this->teamA, DataScope::Own, [
            'crm_leads.view',
            'crm_leads.create',
            'crm_contacts.create',
            'crm_opportunities.view',
            'crm_opportunities.create',
            'crm_campaigns.view',
            'crm_campaigns.create',
        ]);
        $repB = $this->memberInUnit($this->teamB, DataScope::Own, ['crm_leads.view']);

        $stage = PipelineStage::query()->create(['name' => 'Discovery', 'slug' => 'discovery', 'sort_order' => 1, 'is_active' => true]);

        // Even if repA tries to pass repB's ID on Lead, Opportunity, and Campaign create,
        // backend forces owner_id = repA, assigned_to_id = repA, and unit = teamA.
        $this->actingAs($repA)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'first_name' => 'Self',
            'last_name' => 'Owned',
            'email' => 'self@example.com',
            'owner_id' => $repB->id,
            'assigned_to_id' => $repB->id,
        ])->assertRedirect();

        $lead = Lead::query()->where('email', 'self@example.com')->firstOrFail();
        $this->assertSame($repA->id, $lead->owner_id);
        $this->assertSame($repA->id, $lead->assigned_to_id);
        $this->assertSame($this->teamA->id, $lead->organizational_unit_id);

        $this->actingAs($repA)->post('/crm/opportunities', [
            'name' => 'Self Owned Deal',
            'pipeline_stage_id' => $stage->id,
            'estimated_amount' => 50000,
            'owner_id' => $repB->id,
            'assigned_to_id' => $repB->id,
        ])->assertRedirect();

        $opp = Opportunity::query()->where('name', 'Self Owned Deal')->firstOrFail();
        $this->assertSame($repA->id, $opp->owner_id);
        $this->assertSame($repA->id, $opp->assigned_to_id);
        $this->assertSame($this->teamA->id, $opp->organizational_unit_id);

        $this->actingAs($repA)->post('/crm/campaigns', [
            'name' => 'Self Owned Campaign',
            'type' => 'email',
            'owner_id' => $repB->id,
            'assigned_to_id' => $repB->id,
        ])->assertRedirect();

        $campaign = Campaign::query()->where('name', 'Self Owned Campaign')->firstOrFail();
        $this->assertSame($repA->id, $campaign->owner_id);
        $this->assertSame($repA->id, $campaign->assigned_to_id);
        $this->assertSame($this->teamA->id, $campaign->organizational_unit_id);
    }
}
