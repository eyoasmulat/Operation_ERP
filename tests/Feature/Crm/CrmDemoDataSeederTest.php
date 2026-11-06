<?php

namespace Tests\Feature\Crm;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Ticket;
use Database\Seeders\CrmDemoDataSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmDemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_populates_relationally_consistent_crm_and_erp_data_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(8, Organization::count());
        $this->assertSame(18, Contact::count());
        $this->assertSame(4, Contact::whereNull('organization_id')->count());
        $this->assertSame(6, Customer::count());
        $this->assertSame(4, Customer::where('party_type', 'organization')->count());
        $this->assertSame(2, Customer::where('party_type', 'individual')->count());
        $this->assertSame(12, Lead::count());
        $this->assertSame(8, Opportunity::count());
        $this->assertGreaterThanOrEqual(20, Activity::count());
        $this->assertGreaterThanOrEqual(3, Project::count());
        $this->assertGreaterThanOrEqual(5, Ticket::count());

        // Customer XOR identity invariant
        $invalidCustomers = Customer::whereRaw(
            '(organization_id IS NOT NULL AND contact_id IS NOT NULL) OR (organization_id IS NULL AND contact_id IS NULL)'
        )->count();
        $this->assertSame(0, $invalidCustomers);

        // Converted leads have valid references
        $convertedLeads = Lead::where('status', 'converted')->get();
        $this->assertCount(4, $convertedLeads);
        foreach ($convertedLeads as $lead) {
            $this->assertNotNull($lead->converted_at);
            $this->assertNotNull($lead->converted_contact_id);
            $this->assertNotNull($lead->converted_customer_id);
            $this->assertNotNull($lead->converted_opportunity_id);
            $this->assertNotNull($lead->first_response_at);
        }

        // Opportunity customer/organization alignment
        $oppMismatches = Opportunity::whereNotNull('customer_id')
            ->whereNotNull('organization_id')
            ->with('customer')
            ->get()
            ->filter(fn (Opportunity $opp) => $opp->customer->organization_id !== $opp->organization_id)
            ->count();
        $this->assertSame(0, $oppMismatches);

        // Idempotency check when run a second time
        $this->seed(CrmDemoDataSeeder::class);
        $this->assertSame(8, Organization::count());
        $this->assertSame(18, Contact::count());
        $this->assertSame(6, Customer::count());
        $this->assertSame(12, Lead::count());
        $this->assertSame(8, Opportunity::count());
    }
}
