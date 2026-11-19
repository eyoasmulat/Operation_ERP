<?php

namespace Tests\Feature\Crm;

use App\Enums\LeadStatus;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use Database\Seeders\CrmReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCrmUsers;
use Tests\TestCase;

class CrmYajraTablesTest extends TestCase
{
    use CreatesCrmUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CrmReferenceSeeder::class);
    }

    /**
     * @param  list<array{0: string, 1?: bool, 2?: bool}>  $columns
     * @param  array<string, string>  $extra
     */
    private function tableQuery(array $columns, string $search = '', array $extra = []): string
    {
        return http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 15,
            'columns' => array_map(fn (array $c) => [
                'data' => $c[0],
                'name' => $c[0],
                'searchable' => ($c[1] ?? true) ? 'true' : 'false',
                'orderable' => ($c[2] ?? true) ? 'true' : 'false',
                'search' => ['value' => '', 'regex' => 'false'],
            ], $columns),
            'order' => [['column' => 0, 'dir' => 'asc']],
            'search' => ['value' => $search, 'regex' => 'false'],
        ] + $extra);
    }

    public function test_lead_data_endpoint_returns_datatables_rows(): void
    {
        $user = $this->crmUser();
        Lead::factory()->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::New,
            'first_name' => 'Zed',
            'last_name' => 'Unique',
            'company_name' => 'Unique Co',
        ]);
        Lead::factory()->count(2)->create(['owner_id' => $user->id, 'status' => LeadStatus::New]);

        $columns = [
            ['number'],
            ['name'],
            ['source', false],
            ['status', false],
            ['created_at', false],
            ['actions', false, false],
        ];

        $this->actingAs($user)
            ->getJson('/crm/leads/data?'.$this->tableQuery($columns))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 3)
            ->assertJsonCount(3, 'data');

        $this->actingAs($user)
            ->getJson('/crm/leads/data?'.$this->tableQuery($columns, 'Unique Co'))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        $this->actingAs($user)
            ->getJson('/crm/leads/data?'.$this->tableQuery($columns, extra: ['status' => LeadStatus::Converted->value]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 0);
    }

    public function test_contact_customer_activity_opportunity_and_organization_data_endpoints_respond(): void
    {
        $user = $this->crmUser();
        Contact::factory()->create(['owner_id' => $user->id]);
        Customer::factory()->create(['owner_id' => $user->id]);
        Activity::factory()->create(['owner_id' => $user->id]);
        Opportunity::factory()->create(['owner_id' => $user->id]);
        Organization::factory()->create(['owner_id' => $user->id]);

        $this->actingAs($user)->getJson('/crm/contacts/data?'.$this->tableQuery([
            ['name'], ['organization', false], ['title'], ['email'], ['phone'], ['actions', false, false],
        ]))->assertOk()->assertJsonPath('recordsTotal', 1);

        $this->actingAs($user)->getJson('/crm/customers/data?'.$this->tableQuery([
            ['number'], ['party'], ['party_type', false], ['status', false], ['created_at', false], ['actions', false, false],
        ]))->assertOk()->assertJsonPath('recordsTotal', 1);

        $this->actingAs($user)->getJson('/crm/activities/data?'.$this->tableQuery([
            ['number'], ['type', false], ['subject'], ['status', false], ['due_at', false],
        ]))->assertOk()->assertJsonPath('recordsTotal', 1);

        $this->actingAs($user)->getJson('/crm/opportunities/data?'.$this->tableQuery([
            ['number'], ['name'], ['stage', false], ['amount', false], ['customer', false],
        ]))->assertOk()->assertJsonPath('recordsTotal', 1);

        $this->actingAs($user)->getJson('/crm/organizations/data?'.$this->tableQuery([
            ['number'], ['name'], ['city'], ['email'], ['customer', false, false],
        ]))->assertOk()->assertJsonPath('recordsTotal', Organization::query()->count());
    }

    public function test_opportunity_open_status_filter_excludes_won_and_lost_deals(): void
    {
        $user = $this->crmUser();

        Opportunity::factory()->create([
            'owner_id' => $user->id,
            'opportunity_status' => 'open',
            'won_at' => null,
            'lost_at' => null,
        ]);
        Opportunity::factory()->create([
            'owner_id' => $user->id,
            'opportunity_status' => 'open',
            'won_at' => now(),
            'lost_at' => null,
        ]);
        Opportunity::factory()->create([
            'owner_id' => $user->id,
            'opportunity_status' => 'open',
            'won_at' => null,
            'lost_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson('/crm/opportunities/data?'.$this->tableQuery(
                [['number'], ['name'], ['stage', false], ['amount', false], ['customer', false]],
                extra: ['status' => 'open'],
            ))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_data_endpoints_require_authentication(): void
    {
        $this->getJson('/crm/leads/data')->assertUnauthorized();
        $this->getJson('/crm/contacts/data')->assertUnauthorized();
        $this->getJson('/crm/customers/data')->assertUnauthorized();
        $this->getJson('/crm/activities/data')->assertUnauthorized();
        $this->getJson('/crm/opportunities/data')->assertUnauthorized();
        $this->getJson('/crm/organizations/data')->assertUnauthorized();
    }
}
