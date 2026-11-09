<?php

namespace Tests\Feature\Crm;

use App\Enums\CustomerPartyType;
use App\Enums\LeadStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignmentHistory;
use App\Models\LeadSource;
use App\Models\Opportunity;
use App\Models\Organization;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class LeadIntakeAndConversionTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    private LeadSource $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);

        $this->source = LeadSource::query()->firstOrCreate(['name' => 'Website'], ['is_active' => true]);
    }

    public function test_mode_a_new_person_creates_contact_and_lead_in_one_transaction(): void
    {
        $user = $this->crmUser();

        $response = $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john.doe@test.local',
            'phone' => '+1555123456',
            'company_name' => 'Unregistered Co',
            'source_id' => $this->source->id,
        ]);

        $response->assertRedirect();

        $lead = Lead::query()->where('email', 'john.doe@test.local')->firstOrFail();
        $this->assertNotNull($lead->contact_id);
        $this->assertNull($lead->organization_id);
        $this->assertNull($lead->customer_id);

        $contact = $lead->contact;
        $this->assertSame('John', $contact->first_name);
        $this->assertSame('Doe', $contact->last_name);
        $this->assertSame('john.doe@test.local', $contact->email);
        $this->assertNull($contact->organization_id);
    }

    public function test_mode_b_existing_contact_links_lead_and_inherits_organization(): void
    {
        $user = $this->crmUser();

        $org = Organization::factory()->create(['owner_id' => $user->id]);
        $contact = Contact::factory()->create([
            'organization_id' => $org->id,
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'existing_contact',
            'contact_id' => $contact->id,
            'source_id' => $this->source->id,
        ]);

        $response->assertRedirect();

        $lead = Lead::query()->latest('id')->firstOrFail();
        $this->assertSame($contact->id, $lead->contact_id);
        $this->assertSame($org->id, $lead->organization_id);
        $this->assertSame($contact->first_name, $lead->first_name);
        $this->assertSame($contact->last_name, $lead->last_name);
    }

    public function test_mode_c_existing_organization_creates_contact_under_picked_org(): void
    {
        $user = $this->crmUser();
        $org = Organization::factory()->create(['owner_id' => $user->id]);

        $response = $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'existing_organization',
            'organization_id' => $org->id,
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'email' => 'alice@org-c.local',
            'source_id' => $this->source->id,
        ]);

        $response->assertRedirect();

        $lead = Lead::query()->where('email', 'alice@org-c.local')->firstOrFail();
        $this->assertSame($org->id, $lead->organization_id);
        $this->assertNotNull($lead->contact_id);

        $contact = $lead->contact;
        $this->assertSame('Alice', $contact->first_name);
        $this->assertSame($org->id, $contact->organization_id);
    }

    public function test_mode_d_existing_customer_links_lead_appropriately(): void
    {
        $user = $this->crmUser();

        // 1. Organization customer
        $org = Organization::factory()->create(['owner_id' => $user->id]);
        $contact = Contact::factory()->create(['organization_id' => $org->id, 'owner_id' => $user->id]);
        $orgCustomer = Customer::factory()->create([
            'party_type' => CustomerPartyType::Organization,
            'organization_id' => $org->id,
            'contact_id' => null,
            'owner_id' => $user->id,
        ]);

        $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'existing_customer',
            'customer_id' => $orgCustomer->id,
            'contact_id' => $contact->id,
            'source_id' => $this->source->id,
        ])->assertRedirect();

        $leadOrg = Lead::query()->latest('id')->firstOrFail();
        $this->assertSame($orgCustomer->id, $leadOrg->customer_id);
        $this->assertSame($org->id, $leadOrg->organization_id);
        $this->assertSame($contact->id, $leadOrg->contact_id);

        // 2. Individual customer
        $indContact = Contact::factory()->create(['organization_id' => null, 'owner_id' => $user->id]);
        $indCustomer = Customer::factory()->create([
            'party_type' => CustomerPartyType::Individual,
            'contact_id' => $indContact->id,
            'organization_id' => null,
            'owner_id' => $user->id,
        ]);

        $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'existing_customer',
            'customer_id' => $indCustomer->id,
            'source_id' => $this->source->id,
        ])->assertRedirect();

        $leadInd = Lead::query()->latest('id')->firstOrFail();
        $this->assertSame($indCustomer->id, $leadInd->customer_id);
        $this->assertSame($indContact->id, $leadInd->contact_id);
        $this->assertNull($leadInd->organization_id);
    }

    public function test_consistency_rules_mismatched_contact_and_org_returns_validation_error(): void
    {
        $user = $this->crmUser();

        $orgA = Organization::factory()->create(['owner_id' => $user->id]);
        $orgB = Organization::factory()->create(['owner_id' => $user->id]);
        $contact = Contact::factory()->create(['organization_id' => $orgA->id, 'owner_id' => $user->id]);

        $response = $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'existing_contact',
            'contact_id' => $contact->id,
            'organization_id' => $orgB->id,
            'source_id' => $this->source->id,
        ]);

        $response->assertSessionHasErrors('organization_id');
    }

    public function test_consistency_rules_inconsistent_customer_links_return_validation_errors(): void
    {
        $user = $this->crmUser();

        $orgA = Organization::factory()->create(['owner_id' => $user->id]);
        $orgB = Organization::factory()->create(['owner_id' => $user->id]);
        $customerA = Customer::factory()->create([
            'party_type' => CustomerPartyType::Organization,
            'organization_id' => $orgA->id,
            'contact_id' => null,
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'existing_customer',
            'customer_id' => $customerA->id,
            'organization_id' => $orgB->id,
            'source_id' => $this->source->id,
        ]);

        $response->assertSessionHasErrors('customer_id');
    }

    public function test_transaction_rollback_leaves_no_orphan_contact_on_failure(): void
    {
        $user = $this->crmUser();
        $contactCountBefore = Contact::count();

        // Trigger validation failure in consistency check after contact creation
        $orgA = Organization::factory()->create(['owner_id' => $user->id]);
        $orgB = Organization::factory()->create(['owner_id' => $user->id]);
        $customerB = Customer::factory()->create([
            'party_type' => CustomerPartyType::Organization,
            'organization_id' => $orgB->id,
            'contact_id' => null,
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'existing_organization',
            'organization_id' => $orgA->id,
            'customer_id' => $customerB->id,
            'first_name' => 'Failing',
            'last_name' => 'Contact',
            'email' => 'failing@rollback.test',
            'source_id' => $this->source->id,
        ]);

        $response->assertSessionHasErrors('customer_id');
        $this->assertSame($contactCountBefore, Contact::count());
        $this->assertNull(Contact::where('email', 'failing@rollback.test')->first());
    }

    public function test_duplicate_check_endpoint_returns_suggestions(): void
    {
        $user = $this->crmUser();
        $contact = Contact::factory()->create([
            'first_name' => 'Robert',
            'last_name' => 'Paulson',
            'email' => 'robert@fight.test',
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->getJson('/crm/leads/check-duplicates?email=robert@fight.test');
        $response->assertOk()
            ->assertJsonPath('exact_matches.0.field', 'email')
            ->assertJsonPath('exact_matches.0.matched_id', $contact->id);
    }

    public function test_permission_denial_for_creating_contacts_from_lead_form(): void
    {
        $this->syncPermissions();
        $user = $this->userWithPermissions(['crm_leads.view', 'crm_leads.create']);

        $response = $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'first_name' => 'No',
            'last_name' => 'Permission',
            'email' => 'noperm@test.local',
            'source_id' => $this->source->id,
        ]);

        $response->assertSessionHasErrors('contact');
    }

    public function test_conversion_org_lead_creates_customer_and_opportunity(): void
    {
        $user = $this->crmUser();
        $org = Organization::factory()->create(['name' => 'Acme Corp', 'owner_id' => $user->id]);
        $contact = Contact::factory()->create(['organization_id' => $org->id, 'owner_id' => $user->id]);
        $lead = Lead::factory()->create([
            'organization_id' => $org->id,
            'contact_id' => $contact->id,
            'status' => LeadStatus::Qualified,
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", [
            'party_type' => 'organization',
            'organization_id' => $org->id,
            'contact_id' => $contact->id,
            'create_customer' => true,
            'create_opportunity' => true,
            'opportunity_name' => 'Acme ERP Deal',
            'estimated_amount' => 50000,
        ]);

        $response->assertRedirect();

        $lead->refresh();
        $this->assertTrue($lead->isConverted());
        $this->assertNotNull($lead->converted_customer_id);
        $this->assertNotNull($lead->converted_opportunity_id);

        $customer = Customer::find($lead->converted_customer_id);
        $this->assertSame(CustomerPartyType::Organization, $customer->party_type);
        $this->assertSame($org->id, $customer->organization_id);

        $opp = Opportunity::find($lead->converted_opportunity_id);
        $this->assertSame($org->id, $opp->organization_id);
        $this->assertSame($customer->id, $opp->customer_id);
    }

    public function test_conversion_individual_lead_does_not_attach_employer_as_opportunity_org(): void
    {
        $user = $this->crmUser();
        $org = Organization::factory()->create(['name' => 'Employer Ltd', 'owner_id' => $user->id]);
        $contact = Contact::factory()->create([
            'organization_id' => $org->id, // employer is informational
            'owner_id' => $user->id,
        ]);
        $lead = Lead::factory()->create([
            'contact_id' => $contact->id,
            'organization_id' => null, // individual lead
            'status' => LeadStatus::Qualified,
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", [
            'party_type' => 'individual',
            'contact_id' => $contact->id,
            'create_customer' => true,
            'create_opportunity' => true,
            'opportunity_name' => 'Individual Consulting Deal',
        ]);

        $response->assertRedirect();

        $lead->refresh();
        $this->assertTrue($lead->isConverted());

        $customer = Customer::find($lead->converted_customer_id);
        $this->assertSame(CustomerPartyType::Individual, $customer->party_type);
        $this->assertSame($contact->id, $customer->contact_id);
        $this->assertNull($customer->organization_id);

        $opp = Opportunity::find($lead->converted_opportunity_id);
        $this->assertNull($opp->organization_id);
        $this->assertSame($customer->id, $opp->customer_id);
        $this->assertSame($contact->id, $opp->primary_contact_id);
    }

    public function test_conversion_on_existing_customer_allows_create_opportunity_only(): void
    {
        $user = $this->crmUser();
        $org = Organization::factory()->create(['owner_id' => $user->id]);
        $contact = Contact::factory()->create(['organization_id' => $org->id, 'owner_id' => $user->id]);
        $customer = Customer::factory()->create([
            'party_type' => CustomerPartyType::Organization,
            'organization_id' => $org->id,
            'contact_id' => null,
            'owner_id' => $user->id,
        ]);

        $lead = Lead::factory()->create([
            'customer_id' => $customer->id,
            'organization_id' => $org->id,
            'contact_id' => $contact->id,
            'status' => LeadStatus::Qualified,
            'owner_id' => $user->id,
        ]);

        $customerCountBefore = Customer::count();

        $response = $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", [
            'party_type' => 'organization',
            'create_customer' => false,
            'create_opportunity' => true,
            'opportunity_name' => 'Expansion Deal',
        ]);

        $response->assertRedirect();

        $this->assertSame($customerCountBefore, Customer::count());
        $lead->refresh();
        $this->assertTrue($lead->isConverted());
        $this->assertSame($customer->id, $lead->converted_customer_id);
        $this->assertNotNull($lead->converted_opportunity_id);
    }

    public function test_double_conversion_is_blocked(): void
    {
        $user = $this->crmUser();
        $lead = Lead::factory()->create([
            'status' => LeadStatus::Converted,
            'converted_at' => now(),
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", [
            'party_type' => 'individual',
        ]);

        $response->assertSessionHasErrors('lead');
    }

    public function test_manual_assignment_keeps_the_chosen_owner(): void
    {
        $user = $this->crmUser();
        $owner = $this->crmUser();

        $this->actingAs($user)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'assignment_mode' => 'manual',
            'first_name' => 'Manual',
            'last_name' => 'Lead',
            'email' => 'manual.lead@test.local',
            'phone' => '+1555000111',
            'source_id' => $this->source->id,
            'owner_id' => $owner->id,
        ])->assertRedirect();

        $lead = Lead::query()->where('email', 'manual.lead@test.local')->firstOrFail();
        $this->assertSame($owner->id, $lead->owner_id);
    }

    public function test_automatic_assignment_uses_the_system_workload_strategy(): void
    {
        config([
            'crm.assignment.strategy' => 'load_balanced',
            'crm.assignment.max_active_leads' => 10,
        ]);

        $actor = $this->crmUser();
        $busy = $this->crmUser();
        $free = $this->crmUser();

        Lead::factory()->count(2)->create([
            'owner_id' => $actor->id,
            'assigned_to_id' => $actor->id,
            'status' => LeadStatus::New,
        ]);
        Lead::factory()->count(2)->create([
            'owner_id' => $busy->id,
            'assigned_to_id' => $busy->id,
            'status' => LeadStatus::New,
        ]);

        $this->actingAs($actor)->post('/crm/leads', [
            'entry_mode' => 'new_person',
            'assignment_mode' => 'automatic',
            'first_name' => 'Auto',
            'last_name' => 'Lead',
            'email' => 'auto.lead@test.local',
            'phone' => '+1555000222',
            'source_id' => $this->source->id,
            'owner_id' => $busy->id,
        ])->assertRedirect();

        $lead = Lead::query()->where('email', 'auto.lead@test.local')->firstOrFail();
        $this->assertSame($free->id, $lead->owner_id);
        $this->assertSame($free->id, $lead->assigned_to_id);
        $this->assertSame('load_balanced', LeadAssignmentHistory::query()->where('lead_id', $lead->id)->value('assignment_strategy'));
    }
}
