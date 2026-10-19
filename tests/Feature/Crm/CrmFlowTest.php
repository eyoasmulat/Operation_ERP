<?php

namespace Tests\Feature\Crm;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\IdSequenceService;
use Database\Seeders\CrmSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CrmFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmSeeder::class);
    }

    private function makeLead(User $owner, array $overrides = []): Lead
    {
        return Lead::create(array_merge([
            'lead_number' => app(IdSequenceService::class)->next('lead'),
            'name' => 'Sample lead',
            'status' => 'new',
            'owner_id' => $owner->id,
        ], $overrides));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/leads')->assertRedirect('/login');
        $this->get('/contacts')->assertRedirect('/login');
        $this->get('/customers')->assertRedirect('/login');
        $this->post('/leads', ['name' => 'x'])->assertRedirect('/login');
    }

    public function test_a_user_can_create_a_lead_with_a_unique_number_and_initial_status(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/leads', ['name' => 'Acme inquiry', 'email' => 'buyer@acme.test', 'company_name' => 'Acme'])
            ->assertRedirect();

        $lead = Lead::firstOrFail();
        $this->assertMatchesRegularExpression('/^LEAD-\d{4}-0001$/', $lead->lead_number);
        $this->assertSame('new', $lead->status);
        $this->assertSame($user->id, $lead->owner_id);

        $this->actingAs($user)->post('/leads', ['name' => 'Second lead']);

        $numbers = Lead::orderBy('id')->pluck('lead_number')->all();
        $this->assertCount(2, array_unique($numbers));
        $this->assertMatchesRegularExpression('/^LEAD-\d{4}-0002$/', $numbers[1]);
    }

    public function test_lead_validation_errors_are_returned(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/leads', ['name' => '', 'email' => 'not-an-email'])
            ->assertSessionHasErrors(['name', 'email']);

        $this->assertSame(0, Lead::count());
    }

    public function test_a_user_only_sees_their_own_leads(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $this->makeLead($alice);
        $this->makeLead($bob);

        $this->actingAs($alice)->get('/leads')->assertInertia(fn (Assert $page) => $page
            ->component('crm/leads/index')
            ->has('leads.data', 1));
    }

    public function test_another_user_cannot_view_or_edit_a_lead(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $lead = $this->makeLead($alice);

        $this->actingAs($bob)->get("/leads/{$lead->id}")->assertForbidden();
        $this->actingAs($bob)->get("/leads/{$lead->id}/edit")->assertForbidden();
        $this->actingAs($bob)->put("/leads/{$lead->id}", ['name' => 'Hijacked'])->assertForbidden();
        $this->actingAs($bob)->patch("/leads/{$lead->id}/status", ['status' => 'contacted'])->assertForbidden();
        $this->actingAs($bob)->post("/leads/{$lead->id}/convert")->assertForbidden();

        $this->assertSame('Sample lead', $lead->fresh()->name);
        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_the_owner_can_edit_a_lead(): void
    {
        $user = User::factory()->create();
        $lead = $this->makeLead($user);

        $this->actingAs($user)
            ->put("/leads/{$lead->id}", ['name' => 'Renamed lead', 'phone' => '0911000000'])
            ->assertRedirect("/leads/{$lead->id}");

        $this->assertSame('Renamed lead', $lead->fresh()->name);
        $this->assertSame($user->id, $lead->fresh()->owner_id);
    }

    public function test_an_allowed_status_change_is_saved(): void
    {
        $user = User::factory()->create();
        $lead = $this->makeLead($user);

        $this->actingAs($user)->patch("/leads/{$lead->id}/status", ['status' => 'contacted'])
            ->assertSessionHasNoErrors();

        $this->assertSame('contacted', $lead->fresh()->status);
    }

    public function test_a_blocked_status_change_is_rejected(): void
    {
        $user = User::factory()->create();
        $lead = $this->makeLead($user);

        $this->actingAs($user)->patch("/leads/{$lead->id}/status", ['status' => 'converted'])
            ->assertSessionHasErrors('status');

        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_only_a_qualified_lead_can_be_converted(): void
    {
        $user = User::factory()->create();
        $lead = $this->makeLead($user);

        $this->actingAs($user)->post("/leads/{$lead->id}/convert")->assertSessionHasErrors('status');

        $this->assertSame(0, Customer::count());
        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_converting_a_lead_links_the_organization_contact_customer_and_lead(): void
    {
        $user = User::factory()->create();
        $lead = $this->makeLead($user, [
            'name' => 'Sara Bekele',
            'email' => 'sara@acme.test',
            'company_name' => 'Acme Trading',
            'status' => 'qualified',
        ]);

        $this->actingAs($user)->post("/leads/{$lead->id}/convert")->assertRedirect();

        $lead->refresh();
        $this->assertSame('converted', $lead->status);
        $this->assertNotNull($lead->customer_id);
        $this->assertNotNull($lead->contact_id);

        $customer = Customer::firstOrFail();
        $this->assertMatchesRegularExpression('/^CUST-\d{4}-0001$/', $customer->customer_number);
        $this->assertSame('Acme Trading', $customer->organization->name);
        $this->assertSame($lead->contact_id, $customer->primary_contact_id);
        $this->assertSame($user->id, $customer->owner_id);
        $this->assertSame('active', $customer->status);
        $this->assertTrue($customer->leads->contains($lead));
        $this->assertSame('Sara Bekele', $lead->contact->name);
    }

    public function test_a_converted_lead_cannot_be_converted_twice(): void
    {
        $user = User::factory()->create();
        $lead = $this->makeLead($user, ['status' => 'qualified', 'company_name' => 'Acme']);

        $this->actingAs($user)->post("/leads/{$lead->id}/convert");
        $this->actingAs($user)->post("/leads/{$lead->id}/convert")->assertSessionHasErrors('status');

        $this->assertSame(1, Customer::count());
    }

    public function test_a_contact_reuses_an_existing_organization_by_name(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/contacts', ['name' => 'Dawit', 'organization_name' => 'Globex'])
            ->assertRedirect('/contacts');
        $this->actingAs($user)->post('/contacts', ['name' => 'Hanna', 'organization_name' => 'Globex']);

        $this->assertSame(1, Organization::where('name', 'Globex')->count());
        $this->assertSame(2, Contact::where('owner_id', $user->id)->count());
        $this->assertSame(Organization::first()->id, Contact::first()->organization_id);
    }

    public function test_another_user_cannot_edit_a_contact(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $contact = Contact::create(['name' => 'Private contact', 'owner_id' => $alice->id]);

        $this->actingAs($bob)->get("/contacts/{$contact->id}/edit")->assertForbidden();
        $this->actingAs($bob)->put("/contacts/{$contact->id}", ['name' => 'Hijacked'])->assertForbidden();
    }

    public function test_a_customer_can_be_created_with_a_number_and_a_contact(): void
    {
        $user = User::factory()->create();
        $contact = Contact::create(['name' => 'Main contact', 'owner_id' => $user->id]);

        $this->actingAs($user)->post('/customers', [
            'organization_name' => 'Initech',
            'primary_contact_id' => $contact->id,
        ])->assertRedirect();

        $customer = Customer::firstOrFail();
        $this->assertMatchesRegularExpression('/^CUST-\d{4}-0001$/', $customer->customer_number);
        $this->assertSame($contact->id, $customer->primary_contact_id);

        $this->actingAs($user)->get("/customers/{$customer->id}")
            ->assertInertia(fn (Assert $page) => $page->component('crm/customers/show')->where('can.update', true));
    }

    public function test_a_customer_cannot_use_someone_elses_contact(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $contact = Contact::create(['name' => 'Alice contact', 'owner_id' => $alice->id]);

        $this->actingAs($bob)->post('/customers', [
            'organization_name' => 'Initech',
            'primary_contact_id' => $contact->id,
        ])->assertSessionHasErrors('primary_contact_id');

        $this->assertSame(0, Customer::count());
    }

    public function test_another_user_cannot_view_a_customer(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $organization = Organization::create(['name' => 'Initech']);
        $customer = Customer::create([
            'customer_number' => app(IdSequenceService::class)->next('customer'),
            'organization_id' => $organization->id,
            'owner_id' => $alice->id,
            'status' => 'active',
        ]);

        $this->actingAs($bob)->get("/customers/{$customer->id}")->assertForbidden();
    }

    public function test_customer_status_uses_the_shared_rules(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Initech']);
        $customer = Customer::create([
            'customer_number' => app(IdSequenceService::class)->next('customer'),
            'organization_id' => $organization->id,
            'owner_id' => $user->id,
            'status' => 'active',
        ]);

        $this->actingAs($user)->patch("/customers/{$customer->id}/status", ['status' => 'inactive'])
            ->assertSessionHasNoErrors();
        $this->assertSame('inactive', $customer->fresh()->status);

        $this->actingAs($user)->patch("/customers/{$customer->id}/status", ['status' => 'nonsense'])
            ->assertSessionHasErrors('status');
    }
}
