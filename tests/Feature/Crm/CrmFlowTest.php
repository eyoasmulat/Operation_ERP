<?php

namespace Tests\Feature\Crm;

use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Enums\LeadStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class CrmFlowTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
    }

    private function makeLead(User $owner, array $overrides = []): Lead
    {
        return Lead::factory()->create(array_merge([
            'owner_id' => $owner->id,
            'status' => LeadStatus::New,
        ], $overrides));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/crm/leads')->assertRedirect('/login');
        $this->get('/crm/contacts')->assertRedirect('/login');
        $this->get('/crm/customers')->assertRedirect('/login');
        $this->get('/crm/organizations')->assertRedirect('/login');
        $this->post('/crm/leads', ['first_name' => 'x', 'last_name' => 'y'])->assertRedirect('/login');
    }

    public function test_a_user_can_create_a_lead_with_a_unique_number_and_initial_status(): void
    {
        $user = $this->crmUser();

        $this->actingAs($user)
            ->post('/crm/leads', [
                'first_name' => 'Acme',
                'last_name' => 'Inquiry',
                'email' => 'buyer@acme.test',
                'company_name' => 'Acme',
            ])
            ->assertRedirect();

        $lead = Lead::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^LEAD-\d{6}$/', $lead->number);
        $this->assertSame(LeadStatus::New, $lead->status);
        $this->assertSame($user->id, $lead->owner_id);

        $this->actingAs($user)->post('/crm/leads', [
            'first_name' => 'Second',
            'last_name' => 'Lead',
            'email' => 'second.lead@acme.test',
        ])->assertRedirect();

        $numbers = Lead::query()->orderBy('id')->pluck('number')->all();
        $this->assertCount(2, array_unique($numbers));
        $this->assertMatchesRegularExpression('/^LEAD-\d{6}$/', $numbers[1]);
        $this->assertNotSame($numbers[0], $numbers[1]);
    }

    public function test_lead_validation_errors_are_returned(): void
    {
        $user = $this->crmUser();

        $this->actingAs($user)
            ->post('/crm/leads', ['first_name' => '', 'last_name' => '', 'email' => 'not-an-email'])
            ->assertSessionHasErrors(['first_name', 'last_name', 'email']);

        $this->assertSame(0, Lead::query()->count());
    }

    public function test_a_user_can_list_leads(): void
    {
        $user = $this->crmUser();
        $this->makeLead($user);
        $this->makeLead(User::factory()->create());

        $this->actingAs($user)->get('/crm/leads')->assertInertia(fn (Assert $page) => $page
            ->component('crm/leads/index')
            ->has('statuses')
            ->has('filters.status'));

        $this->actingAs($user)
            ->getJson('/crm/leads/data?'.http_build_query([
                'draw' => 1,
                'start' => 0,
                'length' => 15,
                'columns' => [
                    ['data' => 'number', 'name' => 'number', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                    ['data' => 'name', 'name' => 'name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                    ['data' => 'source', 'name' => 'source', 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                    ['data' => 'status', 'name' => 'status', 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                    ['data' => 'created_at', 'name' => 'created_at', 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                    ['data' => 'actions', 'name' => 'actions', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
                ],
                'order' => [['column' => 0, 'dir' => 'asc']],
                'search' => ['value' => '', 'regex' => 'false'],
            ]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_the_owner_can_edit_a_lead(): void
    {
        $user = $this->crmUser();
        $lead = $this->makeLead($user);

        $this->actingAs($user)
            ->put("/crm/leads/{$lead->id}", [
                'first_name' => 'Renamed',
                'last_name' => 'Lead',
                'phone' => '0911000000',
                'status' => LeadStatus::Contacted->value,
                'owner_id' => $user->id,
            ])
            ->assertRedirect("/crm/leads/{$lead->id}");

        $lead->refresh();
        $this->assertSame('Renamed', $lead->first_name);
        $this->assertSame(LeadStatus::Contacted, $lead->status);
        $this->assertSame($user->id, $lead->owner_id);
    }

    public function test_a_blocked_status_change_is_rejected(): void
    {
        $user = $this->crmUser();
        $lead = $this->makeLead($user);

        $this->actingAs($user)
            ->put("/crm/leads/{$lead->id}", [
                'first_name' => $lead->first_name,
                'last_name' => $lead->last_name,
                'status' => LeadStatus::Converted->value,
                'owner_id' => $user->id,
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(LeadStatus::New, $lead->fresh()->status);
    }

    public function test_a_lead_can_be_converted_into_a_customer(): void
    {
        $user = $this->crmUser();
        $lead = $this->makeLead($user, [
            'company_name' => 'Acme Trading',
            'status' => LeadStatus::Qualified,
        ]);

        $this->actingAs($user)
            ->post("/crm/leads/{$lead->id}/convert", [
                'party_type' => CustomerPartyType::Organization->value,
                'organization_name' => 'Acme Trading',
            ])
            ->assertRedirect();

        $this->assertSame(1, Customer::query()->count());
        $this->assertSame(LeadStatus::Converted, $lead->fresh()->status);
    }

    public function test_converting_a_lead_links_the_organization_contact_customer_and_lead(): void
    {
        $user = $this->crmUser();
        $lead = $this->makeLead($user, [
            'first_name' => 'Sara',
            'last_name' => 'Bekele',
            'email' => 'sara@acme.test',
            'company_name' => 'Acme Trading',
            'status' => LeadStatus::Qualified,
        ]);

        $this->actingAs($user)
            ->post("/crm/leads/{$lead->id}/convert", [
                'party_type' => CustomerPartyType::Organization->value,
                'organization_name' => 'Acme Trading',
                'create_customer' => true,
            ])
            ->assertRedirect();

        $lead->refresh();
        $this->assertSame(LeadStatus::Converted, $lead->status);
        $this->assertNotNull($lead->converted_customer_id);
        $this->assertNotNull($lead->converted_contact_id);

        $customer = Customer::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^CUS-\d{6}$/', $customer->number);
        $this->assertSame('Acme Trading', $customer->organization->name);
        $this->assertSame(CustomerPartyType::Organization, $customer->party_type);
        $this->assertSame($user->id, $customer->owner_id);
        $this->assertSame(CustomerStatus::Active, $customer->status);
        $this->assertTrue($customer->leads->contains($lead));
        $this->assertSame('Sara Bekele', $lead->contact->fullName());
    }

    public function test_a_converted_lead_cannot_be_converted_twice(): void
    {
        $user = $this->crmUser();
        $lead = $this->makeLead($user, [
            'status' => LeadStatus::Qualified,
            'company_name' => 'Acme',
        ]);

        $payload = [
            'party_type' => CustomerPartyType::Organization->value,
            'organization_name' => 'Acme',
        ];

        $this->actingAs($user)->post("/crm/leads/{$lead->id}/convert", $payload);
        $this->actingAs($user)
            ->post("/crm/leads/{$lead->id}/convert", $payload)
            ->assertSessionHasErrors('lead');

        $this->assertSame(1, Customer::query()->count());
    }

    public function test_a_contact_can_be_linked_to_an_organization(): void
    {
        $user = $this->crmUser();
        $organization = Organization::factory()->create(['owner_id' => $user->id, 'name' => 'Globex']);

        $this->actingAs($user)->post('/crm/contacts', [
            'first_name' => 'Dawit',
            'last_name' => 'Hailu',
            'organization_id' => $organization->id,
        ])->assertRedirect();

        $this->actingAs($user)->post('/crm/contacts', [
            'first_name' => 'Hanna',
            'last_name' => 'Alemu',
            'organization_id' => $organization->id,
        ]);

        $this->assertSame(1, Organization::query()->where('name', 'Globex')->count());
        $this->assertSame(2, Contact::query()->where('owner_id', $user->id)->count());
        $this->assertSame($organization->id, Contact::query()->first()->organization_id);
    }

    public function test_a_customer_can_be_created_for_an_organization(): void
    {
        $user = $this->crmUser();
        $organization = Organization::factory()->create(['owner_id' => $user->id, 'name' => 'Initech']);

        $this->actingAs($user)->post('/crm/customers', [
            'party_type' => CustomerPartyType::Organization->value,
            'organization_id' => $organization->id,
        ])->assertRedirect();

        $customer = Customer::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^CUS-\d{6}$/', $customer->number);
        $this->assertSame($organization->id, $customer->organization_id);

        $this->actingAs($user)->get("/crm/customers/{$customer->id}")
            ->assertInertia(fn (Assert $page) => $page->component('crm/customers/show'));
    }

    public function test_a_customer_can_be_created_for_an_individual_contact(): void
    {
        $user = $this->crmUser();
        $contact = Contact::factory()->create(['owner_id' => $user->id]);

        $this->actingAs($user)->post('/crm/customers', [
            'party_type' => CustomerPartyType::Individual->value,
            'contact_id' => $contact->id,
        ])->assertRedirect();

        $customer = Customer::query()->firstOrFail();
        $this->assertSame($contact->id, $customer->contact_id);
        $this->assertNull($customer->organization_id);
    }

    public function test_an_organization_can_be_created_with_a_number(): void
    {
        $user = $this->crmUser();

        $this->actingAs($user)
            ->post('/crm/organizations', [
                'name' => 'Contoso Ltd',
                'email' => 'hello@contoso.test',
            ])
            ->assertRedirect();

        $organization = Organization::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^ORG-\d{6}$/', $organization->number);
        $this->assertSame('Contoso Ltd', $organization->name);
        $this->assertSame($user->id, $organization->owner_id);
    }

    public function test_converting_a_lead_rolls_back_when_the_organization_already_has_an_archived_customer(): void
    {
        $user = $this->crmUser();
        $organization = Organization::factory()->create(['owner_id' => $user->id]);
        Customer::factory()->create(['organization_id' => $organization->id, 'owner_id' => $user->id])->delete();
        $lead = $this->makeLead($user, ['status' => LeadStatus::Qualified]);

        $this->actingAs($user)
            ->post("/crm/leads/{$lead->id}/convert", [
                'party_type' => CustomerPartyType::Organization->value,
                'organization_id' => $organization->id,
            ])
            ->assertSessionHasErrors('lead');

        $this->assertSame(LeadStatus::Qualified, $lead->fresh()->status);
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_creating_a_customer_for_an_organization_with_an_archived_customer_returns_a_validation_error(): void
    {
        $user = $this->crmUser();
        $organization = Organization::factory()->create(['owner_id' => $user->id]);
        Customer::factory()->create(['organization_id' => $organization->id, 'owner_id' => $user->id])->delete();

        $this->actingAs($user)
            ->post('/crm/customers', [
                'party_type' => CustomerPartyType::Organization->value,
                'organization_id' => $organization->id,
            ])
            ->assertSessionHasErrors('organization_id');

        $this->assertSame(1, Customer::withTrashed()->count());
    }

    public function test_the_open_pipeline_card_sums_each_currency_separately(): void
    {
        $user = $this->crmUser();
        Opportunity::factory()->create(['owner_id' => $user->id, 'currency' => 'USD', 'estimated_amount' => 2000]);
        Opportunity::factory()->create(['owner_id' => $user->id, 'currency' => 'USD', 'estimated_amount' => 3000]);
        Opportunity::factory()->create(['owner_id' => $user->id, 'currency' => 'EUR', 'estimated_amount' => 7000]);

        $this->actingAs($user)
            ->get('/crm/opportunities')
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.1.label', 'Pipeline')
                ->where('stats.1.value', '7K EUR · 5K USD'));
    }

    public function test_the_open_pipeline_card_labels_a_single_currency(): void
    {
        $user = $this->crmUser();
        Opportunity::factory()->create(['owner_id' => $user->id, 'currency' => 'EUR', 'estimated_amount' => 4000]);

        $this->actingAs($user)
            ->get('/crm/opportunities')
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.1.label', 'Pipeline (EUR)')
                ->where('stats.1.value', '4K'));
    }

    public function test_the_report_groups_new_customers_by_month(): void
    {
        $user = $this->crmUser();
        Customer::factory()->count(2)->create(['owner_id' => $user->id, 'created_at' => '2026-09-10 10:00:00']);
        Customer::factory()->create(['owner_id' => $user->id, 'created_at' => '2026-10-05 10:00:00']);

        $this->actingAs($user)
            ->get('/crm/reports?from=2026-09-01&to=2026-10-31')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('crm/reports/index')
                ->where('customers.by_month', [
                    ['month' => '2026-09', 'total' => 2],
                    ['month' => '2026-10', 'total' => 1],
                ]));
    }
}
