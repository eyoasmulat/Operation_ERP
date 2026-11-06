<?php

namespace Tests\Feature\Crm;

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Enums\CustomerPartyType;
use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\ActivityLink;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\OpportunityLineItem;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Models\PipelineStageTransition;
use App\Models\Product;
use Database\Seeders\CrmReferenceSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class CrmDds001AlignmentTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(LookupSeeder::class);
        $this->seed(CrmReferenceSeeder::class);
    }

    public function test_activity_fillable_persists_outcome_duration_and_location(): void
    {
        $user = $this->crmUser();

        $activity = Activity::create([
            'number' => 'ACT-999999',
            'type' => ActivityType::Call,
            'subject' => 'Executive Alignment Call',
            'status' => ActivityStatus::Completed,
            'related_type' => 'lead',
            'related_id' => 1,
            'outcome' => 'Agreed on custom SLA terms',
            'duration_minutes' => 45,
            'location' => 'Zoom Room 101',
            'owner_id' => $user->id,
        ]);

        $fresh = $activity->fresh();
        $this->assertSame('Agreed on custom SLA terms', $fresh->outcome);
        $this->assertSame(45, (int) $fresh->duration_minutes);
        $this->assertSame('Zoom Room 101', $fresh->location);
    }

    public function test_activity_links_supports_multi_entity_associations(): void
    {
        $user = $this->crmUser();

        $org = Organization::factory()->create(['owner_id' => $user->id]);
        $contact = Contact::factory()->create(['organization_id' => $org->id, 'owner_id' => $user->id]);
        $lead = Lead::factory()->create(['owner_id' => $user->id]);

        $activity = Activity::create([
            'number' => 'ACT-999998',
            'type' => ActivityType::Meeting,
            'subject' => 'Multi-Stakeholder Sync',
            'status' => ActivityStatus::Open,
            'related_type' => 'lead',
            'related_id' => $lead->id,
            'owner_id' => $user->id,
        ]);

        $link1 = ActivityLink::create([
            'activity_id' => $activity->id,
            'organization_id' => $org->id,
            'link_type' => 'primary',
        ]);

        $link2 = ActivityLink::create([
            'activity_id' => $activity->id,
            'contact_id' => $contact->id,
            'link_type' => 'attendee',
        ]);

        $link3 = ActivityLink::create([
            'activity_id' => $activity->id,
            'lead_id' => $lead->id,
            'link_type' => 'referenced',
        ]);

        $this->assertCount(3, $activity->fresh()->links);
        $this->assertCount(1, $org->fresh()->activityLinks);
        $this->assertCount(1, $contact->fresh()->activityLinks);
        $this->assertCount(1, $lead->fresh()->activityLinks);
    }

    public function test_opportunity_identity_alignment_rejects_mismatched_customer_and_organization(): void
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

        $response = $this->actingAs($user)->post('/crm/opportunities', [
            'name' => 'Invalid Opp Alignment',
            'customer_id' => $customerA->id,
            'organization_id' => $orgB->id, // Mismatched org
        ]);

        $response->assertSessionHasErrors('organization_id');
    }

    public function test_opportunity_identity_alignment_rejects_employer_org_for_individual_customer(): void
    {
        $user = $this->crmUser();

        $employerOrg = Organization::factory()->create(['owner_id' => $user->id]);
        $indContact = Contact::factory()->create([
            'organization_id' => $employerOrg->id,
            'owner_id' => $user->id,
        ]);

        $indCustomer = Customer::factory()->create([
            'party_type' => CustomerPartyType::Individual,
            'contact_id' => $indContact->id,
            'organization_id' => null,
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->post('/crm/opportunities', [
            'name' => 'Individual Customer Deal',
            'customer_id' => $indCustomer->id,
            'organization_id' => $employerOrg->id, // Cannot attach employer to individual customer's opportunity
        ]);

        $response->assertSessionHasErrors('organization_id');
    }

    public function test_lead_conversion_with_shared_or_existing_contact_email_succeeds_without_hard_blocking(): void
    {
        $user = $this->crmUser();

        $existingContact = Contact::factory()->create([
            'first_name' => 'Shared',
            'last_name' => 'Inbox',
            'email' => 'sales@company.test',
            'owner_id' => $user->id,
        ]);

        $lead = Lead::factory()->create([
            'first_name' => 'New',
            'last_name' => 'Buyer',
            'email' => 'sales@company.test',
            'company_name' => 'Prospect Co',
            'status' => LeadStatus::Qualified,
            'owner_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", [
            'party_type' => 'organization',
            'organization_name' => 'Prospect Co',
            'confirm_create_organization' => true,
            'confirm_duplicate_contact' => true,
        ]);

        $response->assertRedirect();
        $this->assertTrue($lead->fresh()->isConverted());
    }

    public function test_opportunity_line_items_snapshot_product_data_and_compute_totals(): void
    {
        $user = $this->crmUser();

        $product = Product::factory()->create([
            'name' => 'Enterprise License Pack',
            'unit_price' => 12000.00,
            'currency' => 'USD',
        ]);

        $stage = PipelineStage::query()->first();
        $opportunity = Opportunity::factory()->create([
            'pipeline_stage_id' => $stage->id,
            'owner_id' => $user->id,
            'currency' => 'USD',
        ]);

        $response = $this->actingAs($user)->put("/crm/opportunities/{$opportunity->id}", [
            'name' => $opportunity->name,
            'owner_id' => $user->id,
            'line_items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'discount_amount' => 1500.00,
                ],
            ],
        ]);

        $response->assertRedirect();

        $lineItem = OpportunityLineItem::where('opportunity_id', $opportunity->id)->firstOrFail();
        $this->assertSame('Enterprise License Pack', $lineItem->description);
        $this->assertEquals(12000.00, $lineItem->unit_price);
        $this->assertEquals(1500.00, $lineItem->discount_amount);
        // (2 * 12000) - 1500 = 22500
        $this->assertEquals(22500.00, $lineItem->line_total);
    }

    public function test_customer_document_upload_computes_sha256_checksum(): void
    {
        Storage::fake('local');
        $user = $this->crmUser();
        $customer = Customer::factory()->create(['owner_id' => $user->id]);

        $content = 'Sample confidential contract contents for checksum verification.';
        $file = UploadedFile::fake()->createWithContent('contract.pdf', $content);

        $response = $this->actingAs($user)->post("/crm/customers/{$customer->id}/documents", [
            'file' => $file,
        ]);

        $response->assertRedirect();

        $document = CustomerDocument::where('customer_id', $customer->id)->firstOrFail();
        $this->assertNotNull($document->checksum);
        $this->assertSame(hash('sha256', $content), $document->checksum);
    }

    public function test_opportunity_pipeline_transition_sets_actual_close_date_and_status(): void
    {
        $user = $this->crmUser();

        $fromStage = PipelineStage::create([
            'name' => 'Discovery Stage',
            'slug' => 'discovery-stage',
            'sort_order' => 10,
            'is_won' => false,
            'is_lost' => false,
            'is_active' => true,
            'win_probability' => 20.0,
        ]);

        $wonStage = PipelineStage::create([
            'name' => 'Won Custom Stage',
            'slug' => 'won-custom-stage',
            'sort_order' => 11,
            'is_won' => true,
            'is_lost' => false,
            'is_active' => true,
            'win_probability' => 100.0,
        ]);

        PipelineStageTransition::create([
            'from_stage_id' => $fromStage->id,
            'to_stage_id' => $wonStage->id,
        ]);

        $opportunity = Opportunity::factory()->create([
            'pipeline_stage_id' => $fromStage->id,
            'owner_id' => $user->id,
            'probability' => 20.0,
        ]);

        $this->actingAs($user)->post("/crm/opportunities/{$opportunity->id}/transition", [
            'pipeline_stage_id' => $wonStage->id,
        ]);

        $fresh = $opportunity->fresh();
        $this->assertSame('won', $fresh->opportunity_status);
        $this->assertSame(now()->toDateString(), $fresh->actual_close_date?->toDateString());
        $this->assertEquals(100.0, (float) $fresh->probability);
    }

    public function test_organization_create_and_update_with_extended_spec_fields(): void
    {
        $user = $this->crmUser();

        $response = $this->actingAs($user)->post('/crm/organizations', [
            'name' => 'Acme Global Corp',
            'legal_name' => 'Acme Global Corporation LLC',
            'tax_identifier' => 'TAX-US-998877',
            'country_code' => 'US',
            'address_line_1' => '100 Silicon Way',
            'address_line_2' => 'Suite 500',
            'city' => 'San Francisco',
            'region' => 'California',
            'postal_code' => '94107',
            'country' => 'United States',
            'email' => 'contact@acmeglobal.com',
            'phone' => '+1 555 123 4567',
            'website' => 'https://acmeglobal.com',
            'is_active' => true,
        ]);

        $response->assertRedirect();
        $org = Organization::query()->where('name', 'Acme Global Corp')->first();
        $this->assertNotNull($org);
        $this->assertSame('Acme Global Corporation LLC', $org->legal_name);
        $this->assertSame('TAX-US-998877', $org->tax_identifier);
        $this->assertSame('US', $org->country_code);
        $this->assertSame('100 Silicon Way', $org->address_line_1);
        $this->assertSame('Suite 500', $org->address_line_2);
        $this->assertSame('San Francisco', $org->city);
        $this->assertSame('California', $org->region);
        $this->assertSame('94107', $org->postal_code);
        $this->assertSame('United States', $org->country);
        $this->assertTrue((bool) $org->is_active);

        // Update
        $updateResponse = $this->actingAs($user)->put("/crm/organizations/{$org->id}", [
            'name' => 'Acme Global Corp (Updated)',
            'legal_name' => 'Acme Global Corporation Holdings LLC',
            'tax_identifier' => 'TAX-US-998877-REV',
            'country_code' => 'US',
            'address_line_1' => '200 Market Street',
            'address_line_2' => 'Floor 12',
            'city' => 'San Francisco',
            'region' => 'California',
            'postal_code' => '94105',
            'country' => 'United States',
            'owner_id' => $user->id,
            'is_active' => false,
        ]);

        $updateResponse->assertRedirect();
        $fresh = $org->fresh();
        $this->assertSame('Acme Global Corp (Updated)', $fresh->name);
        $this->assertSame('Acme Global Corporation Holdings LLC', $fresh->legal_name);
        $this->assertSame('TAX-US-998877-REV', $fresh->tax_identifier);
        $this->assertSame('200 Market Street', $fresh->address_line_1);
        $this->assertSame('Floor 12', $fresh->address_line_2);
        $this->assertSame('94105', $fresh->postal_code);
        $this->assertFalse((bool) $fresh->is_active);
    }
}
