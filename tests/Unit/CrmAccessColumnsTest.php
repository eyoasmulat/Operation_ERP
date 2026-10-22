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
        $this->assertSame(['owner' => 'owner_id', 'scopes' => ['crm_assignee' => 'assigned_to_id']], Lead::accessColumns());
        $this->assertSame(['owner' => 'owner_id'], Organization::accessColumns());   // no assigned_to_id column
        $this->assertSame(['owner' => 'created_by', 'scopes' => ['crm_assignee' => 'assigned_to_id']], CrmTicket::accessColumns());
    }

    public function test_record_exposes_owner_and_assignee(): void
    {
        $lead = (new Lead)->setRawAttributes(['owner_id' => 4, 'assigned_to_id' => 9]);

        $this->assertSame(4, $lead->accessOwnerUserId());
        $this->assertSame(['crm_assignee' => 9], $lead->accessScopes());
        $this->assertNull($lead->accessOrganizationalUnitId());
        $this->assertSame([], (new Organization)->accessScopes());
    }
}
