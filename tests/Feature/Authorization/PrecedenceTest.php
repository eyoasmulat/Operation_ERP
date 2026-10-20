<?php

namespace Tests\Feature\Authorization;

use App\Authorization\AccessResolver;
use App\Authorization\DataScope;
use App\Authorization\MandatoryRestriction;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Access\AccessGrantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The documented order, strongest first:
 *   mandatory restrictions > explicit denials > allows > default deny.
 */
class PrecedenceTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private AccessGrantService $grants;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->grants = app(AccessGrantService::class);
    }

    public function test_a_role_permission_allows_and_everything_else_is_denied_by_default(): void
    {
        $user = $this->userWithPermissions(['employees.view']);

        $this->assertTrue($user->can('employees.view'));
        $this->assertFalse($user->can('employees.update'));
        $this->assertFalse(User::factory()->create()->can('employees.view'));
    }

    public function test_an_explicit_denial_beats_a_role_permission(): void
    {
        $user = $this->userWithPermissions(['employees.view']);

        $this->grants->deny($user, 'employees.view', 'under investigation');

        $this->assertFalse($user->can('employees.view'));
    }

    public function test_an_explicit_denial_beats_a_direct_allow_even_when_the_allow_is_newer(): void
    {
        $user = User::factory()->create();

        $this->grants->deny($user, 'employees.export', 'policy');
        $this->grants->grant($user, 'employees.export', 'asked nicely');

        $this->assertFalse($user->can('employees.export'));
    }

    public function test_an_explicit_denial_beats_a_record_share(): void
    {
        $user = User::factory()->create();
        $record = EmployeeProfile::factory()->create();

        $this->grants->share($record, $user, 'employees.view');
        $this->assertTrue($user->can('employees.view', $record));

        $this->grants->deny($user, 'employees.view', 'revoked trust');

        $this->assertFalse($user->can('employees.view', $record));
    }

    public function test_a_deactivated_account_loses_everything_a_mandatory_restriction(): void
    {
        $user = $this->userWithPermissions(['employees.view']);
        $this->grants->grant($user, 'employees.export', 'direct');
        $record = EmployeeProfile::factory()->create();
        $this->grants->share($record, $user, 'employees.view');

        $this->assertTrue($user->can('employees.export'));

        $user->forceFill(['deactivated_at' => now()])->save();

        $this->assertFalse($user->can('employees.view'));
        $this->assertFalse($user->can('employees.export'));
        $this->assertFalse($user->can('employees.view', $record));
    }

    public function test_a_custom_mandatory_restriction_beats_every_allow(): void
    {
        $user = $this->userWithPermissions(['employees.export', 'employees.view']);
        $this->grants->grant($user, 'employees.export', 'direct as well');

        app(AccessResolver::class)->addRestriction(new class implements MandatoryRestriction
        {
            public function denialReason(User $user, string $permission): ?string
            {
                return $permission === 'employees.export' ? 'exports are frozen' : null;
            }
        });

        $this->assertFalse($user->can('employees.export'));
        $this->assertTrue($user->can('employees.view'));
    }

    public function test_a_temporary_grant_works_until_it_expires(): void
    {
        $user = User::factory()->create();

        $this->grants->grant($user, 'employees.export', 'covering for a colleague', expiresAt: now()->addHour());
        $this->assertTrue($user->can('employees.export'));

        $this->travel(2)->hours();
        $this->flushAccess();

        $this->assertFalse($user->can('employees.export'));
    }

    public function test_a_grant_with_a_future_start_is_not_active_yet(): void
    {
        $user = User::factory()->create();

        $this->grants->grant($user, 'employees.export', 'starts later', startsAt: now()->addHour());
        $this->assertFalse($user->can('employees.export'));

        $this->travel(2)->hours();
        $this->flushAccess();

        $this->assertTrue($user->can('employees.export'));
    }

    public function test_a_revoked_grant_stops_counting_but_the_row_is_kept(): void
    {
        $user = User::factory()->create();

        $grant = $this->grants->grant($user, 'employees.export', 'temporary need');
        $this->assertTrue($user->can('employees.export'));

        $this->grants->revoke($grant);

        $this->assertFalse($user->can('employees.export'));
        $this->assertDatabaseHas('user_permission_grants', ['id' => $grant->id]);
    }

    public function test_a_temporary_denial_lifts_when_it_expires(): void
    {
        $user = $this->userWithPermissions(['employees.view']);

        $this->grants->deny($user, 'employees.view', 'cooling-off period', expiresAt: now()->addHour());
        $this->assertFalse($user->can('employees.view'));

        $this->travel(2)->hours();
        $this->flushAccess();

        $this->assertTrue($user->can('employees.view'));
    }

    public function test_a_deactivated_role_grants_nothing(): void
    {
        $user = User::factory()->create();
        $user->assignRole($this->makeRole('Dormant', ['employees.view'], active: false));
        $this->flushAccess();

        $this->assertFalse($user->can('employees.view'));
    }

    public function test_multiple_roles_combine_and_the_widest_data_scope_wins(): void
    {
        $unit = OrganizationalUnit::factory()->create();
        $mine = EmployeeProfile::factory()->create(['organizational_unit_id' => $unit->id]);
        $other = EmployeeProfile::factory()->create();

        $user = User::factory()->create();
        EmployeeProfile::factory()->create(['user_id' => $user->id, 'organizational_unit_id' => $unit->id]);

        $user->assignRole($this->makeRole('Narrow', ['employees.view'], DataScope::Unit));
        $user->assignRole($this->makeRole('Exports', ['employees.export'], DataScope::Own));
        $this->flushAccess();

        $this->assertTrue($user->can('employees.view', $mine));
        $this->assertFalse($user->can('employees.view', $other));
        $this->assertTrue($user->can('employees.export'));

        $user->assignRole($this->makeRole('Wide', ['employees.view'], DataScope::All));
        $this->flushAccess();

        $this->assertTrue($user->can('employees.view', $other));
    }

    public function test_a_scoped_denial_removes_access_only_inside_its_scope(): void
    {
        $sales = OrganizationalUnit::factory()->create();
        $finance = OrganizationalUnit::factory()->create();
        $inSales = EmployeeProfile::factory()->create(['organizational_unit_id' => $sales->id]);
        $inFinance = EmployeeProfile::factory()->create(['organizational_unit_id' => $finance->id]);

        $user = $this->userWithPermissions(['employees.view'], DataScope::All);

        $this->grants->deny($user, 'employees.view', 'conflict of interest', scope: ['type' => 'organizational_unit', 'id' => $finance->id]);

        $this->assertTrue($user->can('employees.view'));
        $this->assertTrue($user->can('employees.view', $inSales));
        $this->assertFalse($user->can('employees.view', $inFinance));

        $visible = EmployeeProfile::query()->accessibleBy($user, 'employees.view')->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$inSales->id], $visible);
    }
}
