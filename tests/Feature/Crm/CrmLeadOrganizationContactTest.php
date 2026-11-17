<?php

namespace Tests\Feature\Crm;

use App\Authorization\DataScope;
use App\Enums\LeadStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CrmLeadOrganizationContactTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private User $crmUser;

    private LeadSource $websiteSource;

    private PipelineStage $qualificationStage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();

        $this->crmUser = $this->userWithPermissions([
            'crm_organizations.view',
            'crm_organizations.create',
            'crm_organizations.update',
            'crm_contacts.view',
            'crm_contacts.create',
            'crm_contacts.update',
            'crm_leads.view',
            'crm_leads.create',
            'crm_leads.update',
            'crm_leads.convert',
            'crm_customers.view',
            'crm_customers.create',
            'crm_opportunities.view',
            'crm_opportunities.create',
        ], DataScope::All);

        $this->websiteSource = LeadSource::firstOrCreate(
            ['code' => 'website'],
            ['name' => 'Website', 'color' => 'blue', 'position' => 1, 'is_active' => true]
        );

        $this->qualificationStage = PipelineStage::firstOrCreate(
            ['slug' => 'qualification'],
            ['name' => 'Qualification', 'sort_order' => 1, 'win_probability' => 10]
        );
    }

    public function test_can_create_organization_and_view_it(): void
    {
        $payload = [
            'name' => 'Apex Logistics Solutions Ltd',
            'legal_name' => 'Apex Logistics Solutions Limited',
            'email' => 'contact@apexlogistics.example',
            'phone' => '+1-555-0199',
            'website' => 'https://apexlogistics.example',
            'industry' => 'Logistics & Supply Chain',
            'city' => 'Chicago',
            'country' => 'United States',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->crmUser)
            ->post('/crm/organizations', $payload);

        $organization = Organization::where('name', 'Apex Logistics Solutions Ltd')->first();
        $this->assertNotNull($organization);
        $this->assertNotNull($organization->number);
        $this->assertSame('Chicago', $organization->city);
        $this->assertSame($this->crmUser->id, $organization->owner_id);

        $response->assertRedirect('/crm/organizations/'.$organization->id);

        $this->actingAs($this->crmUser)
            ->get('/crm/organizations/'.$organization->id)
            ->assertOk();
    }

    public function test_can_create_contact_associated_with_organization(): void
    {
        $org = Organization::factory()->create([
            'name' => 'Vanguard Technologies',
            'owner_id' => $this->crmUser->id,
        ]);

        $payload = [
            'first_name' => 'Elena',
            'last_name' => 'Rostova',
            'title' => 'Chief Operations Officer',
            'organization_id' => $org->id,
            'email' => 'elena.rostova@vanguard.example',
            'phone' => '+1-555-0245',
            'department' => 'Operations',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->crmUser)
            ->post('/crm/contacts', $payload);

        $contact = Contact::where('email', 'elena.rostova@vanguard.example')->first();
        $this->assertNotNull($contact);
        $this->assertSame($org->id, $contact->organization_id);
        $this->assertSame('Elena', $contact->first_name);
        $this->assertSame('Rostova', $contact->last_name);
        $this->assertNotNull($contact->number);

        $response->assertRedirect('/crm/contacts/'.$contact->id);

        $this->actingAs($this->crmUser)
            ->get('/crm/contacts/'.$contact->id)
            ->assertOk();
    }

    public function test_can_create_independent_contact_without_organization(): void
    {
        $payload = [
            'first_name' => 'Marcus',
            'last_name' => 'Brody',
            'title' => 'Independent Consultant',
            'organization_id' => null,
            'email' => 'marcus.brody@consultant.example',
            'phone' => '+1-555-0391',
            'is_active' => true,
        ];

        $this->actingAs($this->crmUser)
            ->post('/crm/contacts', $payload)
            ->assertRedirect();

        $contact = Contact::where('email', 'marcus.brody@consultant.example')->first();
        $this->assertNotNull($contact);
        $this->assertNull($contact->organization_id);
    }

    public function test_can_create_lead_with_source_and_assignment(): void
    {
        $assignee = User::factory()->create();

        $payload = [
            'entry_mode' => 'new_person',
            'first_name' => 'Samuel',
            'last_name' => 'Vance',
            'company_name' => 'Vance Innovations',
            'email' => 'samuel.vance@vanceinnovations.example',
            'phone' => '+1-555-8822',
            'title' => 'Head of IT Infrastructure',
            'source_id' => $this->websiteSource->id,
            'assigned_to_id' => $assignee->id,
            'budget_min' => 25000,
            'budget_max' => 50000,
            'notes' => 'Looking for complete ERP integration for 150 warehouse staff.',
        ];

        $response = $this->actingAs($this->crmUser)
            ->post('/crm/leads', $payload);

        $lead = Lead::where('email', 'samuel.vance@vanceinnovations.example')->first();
        $this->assertNotNull($lead);
        $this->assertNotNull($lead->number);
        $this->assertSame(LeadStatus::New, $lead->status);
        $this->assertSame($this->websiteSource->id, $lead->source_id);
        $this->assertSame($assignee->id, $lead->assigned_to_id);
        $this->assertEquals(25000, $lead->budget_min);
        $this->assertEquals(50000, $lead->budget_max);

        $response->assertRedirect('/crm/leads/'.$lead->id);

        $this->actingAs($this->crmUser)
            ->get('/crm/leads/'.$lead->id)
            ->assertOk();
    }

    public function test_can_create_lead_linked_to_existing_organization_and_contact(): void
    {
        $org = Organization::factory()->create(['name' => 'Starlight Manufacturing']);
        $contact = Contact::factory()->create([
            'organization_id' => $org->id,
            'first_name' => 'Diana',
            'last_name' => 'Prince',
            'email' => 'diana.prince@starlight.example',
        ]);

        $payload = [
            'entry_mode' => 'existing_contact',
            'contact_id' => $contact->id,
            'organization_id' => $org->id,
            'first_name' => 'Diana',
            'last_name' => 'Prince',
            'company_name' => 'Starlight Manufacturing',
            'email' => 'diana.prince@starlight.example',
            'source_id' => $this->websiteSource->id,
            'budget_min' => 40000,
            'notes' => 'Existing contact inquiry regarding additional licenses.',
        ];

        $this->actingAs($this->crmUser)
            ->post('/crm/leads', $payload)
            ->assertRedirect();

        $lead = Lead::where('email', 'diana.prince@starlight.example')->first();
        $this->assertNotNull($lead);
        $this->assertSame($contact->id, $lead->contact_id);
        $this->assertSame($org->id, $lead->organization_id);
    }

    public function test_can_convert_lead_into_customer_and_opportunity_respecting_xor_invariant(): void
    {
        $org = Organization::factory()->create(['name' => 'Pinnacle Aerospace']);
        $contact = Contact::factory()->create([
            'organization_id' => $org->id,
            'first_name' => 'Arthur',
            'last_name' => 'Dent',
            'email' => 'arthur.dent@pinnacle.example',
        ]);

        $lead = Lead::factory()->create([
            'organization_id' => $org->id,
            'contact_id' => $contact->id,
            'company_name' => 'Pinnacle Aerospace',
            'first_name' => 'Arthur',
            'last_name' => 'Dent',
            'email' => 'arthur.dent@pinnacle.example',
            'status' => LeadStatus::Qualified,
            'source_id' => $this->websiteSource->id,
        ]);

        $convertPayload = [
            'create_customer' => true,
            'party_type' => 'organization',
            'create_opportunity' => true,
            'opportunity_name' => 'Pinnacle Aerospace ERP Deployment',
            'estimated_amount' => 75000,
            'pipeline_stage_id' => $this->qualificationStage->id,
            'expected_close_date' => now()->addMonths(2)->toDateString(),
        ];

        $response = $this->actingAs($this->crmUser)
            ->post('/crm/leads/'.$lead->id.'/convert', $convertPayload);

        $response->assertRedirect();

        $lead->refresh();
        $this->assertSame(LeadStatus::Converted, $lead->status);
        $this->assertNotNull($lead->converted_at);
        $this->assertNotNull($lead->converted_customer_id);

        // Verify Customer was created with strict XOR invariant
        $customer = Customer::find($lead->converted_customer_id);
        $this->assertNotNull($customer);
        $this->assertSame($org->id, $customer->organization_id);
        $this->assertNull($customer->contact_id);

        // Verify Opportunity was created with correct associations
        $opportunity = Opportunity::where('customer_id', $customer->id)->first();
        $this->assertNotNull($opportunity);
        $this->assertSame('Pinnacle Aerospace ERP Deployment', $opportunity->name);
        $this->assertEquals(75000, $opportunity->estimated_amount);
        $this->assertSame($this->qualificationStage->id, $opportunity->pipeline_stage_id);
    }
}
