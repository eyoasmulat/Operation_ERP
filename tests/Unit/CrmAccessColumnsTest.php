<?php

namespace Tests\Unit;

use App\Authorization\AccessControlled;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CrmTicket;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use Tests\TestCase;

class CrmAccessColumnsTest extends TestCase
{
    public function test_every_crm_model_is_access_controlled(): void
    {
        foreach ([Lead::class, Contact::class, Organization::class, Customer::class, Opportunity::class, Activity::class, CrmTicket::class] as $model) {
            $this->assertInstanceOf(AccessControlled::class, new $model, $model);
        }
    }

    public function test_columns_match_the_tables(): void
    {
        // Assignee scopes use the record id (like tasks), not the assigned_to_id user id.
        $this->assertSame(['owner' => 'owner_id', 'scopes' => ['crm_lead_assignee' => 'id']], Lead::accessColumns());
        $this->assertSame(['owner' => 'owner_id'], Organization::accessColumns());
        $this->assertSame(['owner' => 'created_by', 'scopes' => ['crm_ticket_assignee' => 'id']], CrmTicket::accessColumns());
        $this->assertSame(['owner' => 'owner_id', 'scopes' => ['crm_contact_assignee' => 'id']], Contact::accessColumns());
        $this->assertSame(['owner' => 'owner_id', 'scopes' => ['crm_customer_assignee' => 'id']], Customer::accessColumns());
        $this->assertSame(['owner' => 'owner_id', 'scopes' => ['crm_opportunity_assignee' => 'id']], Opportunity::accessColumns());
        $this->assertSame(['owner' => 'owner_id', 'scopes' => ['crm_activity_assignee' => 'id']], Activity::accessColumns());
    }

    public function test_record_exposes_owner_and_assignee_scope(): void
    {
        $lead = (new Lead)->setRawAttributes(['id' => 17, 'owner_id' => 4, 'assigned_to_id' => 9]);

        $this->assertSame(4, $lead->accessOwnerUserId());
        $this->assertSame(['crm_lead_assignee' => 17], $lead->accessScopes());
        $this->assertNull($lead->accessOrganizationalUnitId());
        $this->assertSame([], (new Organization)->accessScopes());
    }
}
