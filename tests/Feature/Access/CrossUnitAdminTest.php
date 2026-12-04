<?php

namespace Tests\Feature\Access;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitAccessGrant;
use App\Models\User;
use App\Services\Access\AccessGrantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class CrossUnitAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_the_page_requires_permission_and_never_offers_critical_or_sensitive_permissions(): void
    {
        $this->get('/access/cross-unit')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/access/cross-unit')->assertForbidden();

        $this->actingAs($this->userWithPermissions(['access_sharing.manage']))
            ->get('/access/cross-unit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('access/cross-unit/index')
                ->where('permissions', function ($permissions) {
                    $names = collect($permissions)->pluck('name');

                    return $names->contains('employees.view')
                        && ! $names->contains('roles.assign')
                        && ! $names->contains('employees.view_sensitive');
                })
            );
    }

    public function test_a_rule_lets_one_unit_reach_another_and_revoking_ends_it(): void
    {
        $sales = OrganizationalUnit::factory()->create();
        $finance = OrganizationalUnit::factory()->create();
        $inFinance = EmployeeProfile::factory()->create(['organizational_unit_id' => $finance->id]);

        $viewer = $this->userWithPermissions(['employees.view'], DataScope::Unit);
        EmployeeProfile::factory()->create(['user_id' => $viewer->id, 'organizational_unit_id' => $sales->id]);
        $this->flushAccess();
        $this->assertFalse($viewer->can('employees.view', $inFinance));

        $manager = $this->userWithPermissions(['access_sharing.manage']);

        $this->actingAs($manager)->post('/access/cross-unit', [
            'grantee_unit_id' => $sales->id,
            'target_unit_id' => $finance->id,
            'permission' => 'employees.view',
            'reason' => 'joint reporting',
            'include_descendants' => true,
            'expires_at' => now()->addMonth()->toIso8601String(),
        ])->assertSessionHas('status');

        $grant = OrganizationalUnitAccessGrant::query()->firstOrFail();
        $this->assertNotNull($grant->expires_at);
        $this->assertTrue($viewer->can('employees.view', $inFinance));

        $this->actingAs($manager)->post("/access/cross-unit/{$grant->id}/revoke")->assertSessionHas('status');

        $this->assertFalse($viewer->can('employees.view', $inFinance));
        $this->assertNotNull($grant->fresh()->revoked_at);
    }

    public function test_bad_rules_are_rejected(): void
    {
        $this->syncPermissions();
        $a = OrganizationalUnit::factory()->create();
        $b = OrganizationalUnit::factory()->create();
        $manager = $this->userWithPermissions(['access_sharing.manage']);
        $valid = ['grantee_unit_id' => $a->id, 'target_unit_id' => $b->id, 'permission' => 'employees.view', 'reason' => 'x'];

        $this->actingAs($manager)->post('/access/cross-unit', [...$valid, 'permission' => 'employees.view_sensitive'])->assertSessionHasErrors('permission');
        $this->actingAs($manager)->post('/access/cross-unit', [...$valid, 'permission' => 'roles.assign'])->assertSessionHasErrors('permission');
        $this->actingAs($manager)->post('/access/cross-unit', [...$valid, 'target_unit_id' => $a->id])->assertSessionHasErrors('target_unit_id');
        $this->actingAs($manager)->post('/access/cross-unit', [...$valid, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post('/access/cross-unit', [...$valid, 'expires_at' => now()->subDay()->toIso8601String()])->assertSessionHasErrors('expires_at');

        $this->assertSame(0, OrganizationalUnitAccessGrant::query()->count());
    }

    public function test_creating_and_revoking_rules_are_forbidden_without_permission(): void
    {
        $this->syncPermissions();
        $a = OrganizationalUnit::factory()->create();
        $b = OrganizationalUnit::factory()->create();
        $payload = ['grantee_unit_id' => $a->id, 'target_unit_id' => $b->id, 'permission' => 'employees.view', 'reason' => 'x'];
        $outsider = $this->userWithPermissions(['employees.view']);

        $this->actingAs($outsider)->post('/access/cross-unit', $payload)->assertForbidden();
        $this->assertSame(0, OrganizationalUnitAccessGrant::query()->count());

        $grant = app(AccessGrantService::class)->allowCrossUnitAccess($a, $b, 'employees.view', 'seed');
        $this->actingAs($outsider)->post("/access/cross-unit/{$grant->id}/revoke")->assertForbidden();
        $this->assertNull($grant->fresh()->revoked_at);
    }

    public function test_unit_leads_cannot_create_or_revoke_cross_unit_access_rules(): void
    {
        $lead = $this->userWithPermissions(['access_sharing.manage']);
        $leadProfile = EmployeeProfile::factory()->create(['user_id' => $lead->id]);
        $grantee = OrganizationalUnit::factory()->create(['lead_employee_profile_id' => $leadProfile->id]);
        $target = OrganizationalUnit::factory()->create();
        $payload = [
            'grantee_unit_id' => $grantee->id,
            'target_unit_id' => $target->id,
            'permission' => 'employees.view',
            'reason' => 'must stay in the led hierarchy',
        ];

        $this->actingAs($lead)->get('/access/cross-unit')->assertForbidden();
        $this->actingAs($lead)->post('/access/cross-unit', $payload)->assertForbidden();

        $grant = app(AccessGrantService::class)->allowCrossUnitAccess($grantee, $target, 'employees.view', 'seed');
        $this->actingAs($lead)->post("/access/cross-unit/{$grant->id}/revoke")->assertForbidden();

        $this->assertNull($grant->fresh()->revoked_at);
    }
}
