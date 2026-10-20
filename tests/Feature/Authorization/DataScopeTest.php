<?php

namespace Tests\Feature\Authorization;

use App\Authorization\AccessControlled;
use App\Authorization\DataScope;
use App\Authorization\PermissionRegistry;
use App\Authorization\ScopedByAccess;
use App\Authorization\ScopeRegistry;
use App\Authorization\ScopeResolver;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\ResourceShare;
use App\Models\User;
use App\Services\Access\AccessGrantService;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Organizational-unit access, cross-department access, record sharing and
 * project-style scopes. Every scenario checks the single-record answer
 * (can) AND the list-query answer (accessibleBy) and requires them to match.
 */
class DataScopeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OrganizationalUnit $root;

    private OrganizationalUnit $sales;

    private OrganizationalUnit $east;

    private OrganizationalUnit $finance;

    private EmployeeProfile $inSales;

    private EmployeeProfile $inEast;

    private EmployeeProfile $inFinance;

    private EmployeeProfile $noUnit;

    private AccessGrantService $grants;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->grants = app(AccessGrantService::class);

        $this->root = $this->unit('Company');
        $this->sales = $this->unit('Sales', $this->root);
        $this->east = $this->unit('Sales East', $this->sales);
        $this->finance = $this->unit('Finance', $this->root);

        $this->inSales = $this->profile($this->sales);
        $this->inEast = $this->profile($this->east);
        $this->inFinance = $this->profile($this->finance);
        $this->noUnit = $this->profile(null);
    }

    private function unit(string $name, ?OrganizationalUnit $parent = null): OrganizationalUnit
    {
        return OrganizationalUnit::factory()->create(['name' => $name, 'parent_id' => $parent?->id]);
    }

    private function profile(?OrganizationalUnit $unit, ?User $user = null): EmployeeProfile
    {
        return EmployeeProfile::factory()->create(['organizational_unit_id' => $unit?->id, 'user_id' => $user?->id]);
    }

    /** A person whose own employee record sits in $unit, holding one role. */
    private function member(?OrganizationalUnit $unit, DataScope $scope, array $permissions = ['employees.view']): array
    {
        $user = $this->userWithPermissions($permissions, $scope);
        $profile = $this->profile($unit, $user);

        return [$user, $profile];
    }

    /** @return list<int> */
    private function byRecordCheck(User $user, string $permission = 'employees.view'): array
    {
        return EmployeeProfile::query()->get()
            ->filter(fn (EmployeeProfile $p) => $user->can($permission, $p))
            ->pluck('id')->sort()->values()->all();
    }

    /** @return list<int> */
    private function byQuery(User $user, string $permission = 'employees.view'): array
    {
        return EmployeeProfile::query()->accessibleBy($user, $permission)->pluck('id')->sort()->values()->all();
    }

    /** @param list<int> $expected */
    private function assertVisible(User $user, array $expected, string $permission = 'employees.view'): void
    {
        sort($expected);
        $this->flushAccess();

        $this->assertSame($expected, $this->byRecordCheck($user, $permission), 'single-record checks');
        $this->assertSame($expected, $this->byQuery($user, $permission), 'list query');
    }

    public function test_own_scope_only_reaches_the_users_own_record(): void
    {
        [$user, $mine] = $this->member($this->sales, DataScope::Own);

        $this->assertVisible($user, [$mine->id]);
    }

    public function test_unit_scope_reaches_the_users_unit_but_not_units_below_it(): void
    {
        [$user, $mine] = $this->member($this->sales, DataScope::Unit);

        $this->assertVisible($user, [$mine->id, $this->inSales->id]);
    }

    public function test_unit_tree_scope_reaches_the_unit_and_everything_below_it(): void
    {
        [$user, $mine] = $this->member($this->sales, DataScope::UnitTree);

        $this->assertVisible($user, [$mine->id, $this->inSales->id, $this->inEast->id]);
    }

    public function test_all_scope_reaches_every_record(): void
    {
        [$user, $mine] = $this->member($this->sales, DataScope::All);

        $this->assertVisible($user, [$mine->id, $this->inSales->id, $this->inEast->id, $this->inFinance->id, $this->noUnit->id]);
    }

    public function test_extra_memberships_extend_unit_scope_until_they_end(): void
    {
        [$user, $mine] = $this->member($this->sales, DataScope::Unit);

        $membership = OrganizationalMembership::create([
            'organizational_unit_id' => $this->finance->id,
            'employee_profile_id' => $mine->id,
        ]);

        $this->assertVisible($user, [$mine->id, $this->inSales->id, $this->inFinance->id]);

        $membership->update(['ended_at' => now()]);

        $this->assertVisible($user, [$mine->id, $this->inSales->id]);
    }

    public function test_a_user_without_an_employee_record_reaches_nothing_through_unit_scope(): void
    {
        $user = $this->userWithPermissions(['employees.view'], DataScope::Unit);

        $this->assertVisible($user, []);
        $this->assertTrue($user->can('employees.view'));
    }

    public function test_a_direct_grant_can_be_limited_to_one_unit_tree(): void
    {
        $user = User::factory()->create();

        $this->grants->grant($user, 'employees.view', 'covering Sales', scope: ['type' => 'organizational_unit', 'id' => $this->sales->id]);

        $this->assertVisible($user, [$this->inSales->id, $this->inEast->id]);
    }

    public function test_cross_department_access_extends_reach_for_a_permission_already_held(): void
    {
        [$user, $mine] = $this->member($this->sales, DataScope::Unit);

        $this->assertVisible($user, [$mine->id, $this->inSales->id]);

        $grant = $this->grants->allowCrossUnitAccess($this->sales, $this->finance, 'employees.view', 'joint reporting');

        $this->assertVisible($user, [$mine->id, $this->inSales->id, $this->inFinance->id]);

        $this->grants->revokeCrossUnitAccess($grant);

        $this->assertVisible($user, [$mine->id, $this->inSales->id]);
    }

    public function test_cross_department_access_can_include_or_exclude_sub_units(): void
    {
        [$user] = $this->member($this->finance, DataScope::Unit);

        $this->grants->allowCrossUnitAccess($this->finance, $this->sales, 'employees.view', 'exact unit only', includeDescendants: false);
        $this->flushAccess();

        $this->assertTrue($user->can('employees.view', $this->inSales));
        $this->assertFalse($user->can('employees.view', $this->inEast));
    }

    public function test_cross_department_access_expires(): void
    {
        [$user] = $this->member($this->sales, DataScope::Unit);

        $this->grants->allowCrossUnitAccess($this->sales, $this->finance, 'employees.view', 'one-off audit', expiresAt: now()->addDay());
        $this->flushAccess();
        $this->assertTrue($user->can('employees.view', $this->inFinance));

        $this->travel(2)->days();
        $this->flushAccess();

        $this->assertFalse($user->can('employees.view', $this->inFinance));
    }

    public function test_cross_department_access_does_not_create_a_permission_the_user_does_not_hold(): void
    {
        $user = User::factory()->create();
        $own = $this->profile($this->sales, $user);

        $this->grants->allowCrossUnitAccess($this->sales, $this->finance, 'employees.view', 'no role though');

        // Only the baseline right to one's own record remains; Finance stays closed.
        $this->assertVisible($user, [$own->id]);
        $this->assertFalse($user->can('employees.view'));
    }

    public function test_cross_department_access_cannot_carry_critical_or_sensitive_permissions(): void
    {
        $this->expectException(DomainException::class);

        $this->grants->allowCrossUnitAccess($this->sales, $this->finance, 'employees.view_sensitive', 'should be refused');
    }

    public function test_sharing_one_record_gives_access_to_that_record_only(): void
    {
        $user = User::factory()->create();

        $this->grants->share($this->inFinance, $user, 'employees.view');

        $this->assertVisible($user, [$this->inFinance->id]);
        $this->assertFalse($user->can('employees.view'), 'a share is not a general permission');
    }

    public function test_sharing_with_a_unit_reaches_all_its_members(): void
    {
        $user = User::factory()->create();
        $own = $this->profile($this->sales, $user);

        $this->grants->share($this->inFinance, $this->sales, 'employees.view');

        $this->assertVisible($user, [$own->id, $this->inFinance->id]);
    }

    public function test_a_share_stops_working_when_it_expires_or_is_revoked(): void
    {
        $user = User::factory()->create();

        $this->grants->share($this->inFinance, $user, 'employees.view', expiresAt: now()->addDay());
        $revocable = $this->grants->share($this->inSales, $user, 'employees.view');
        $this->assertVisible($user, [$this->inSales->id, $this->inFinance->id]);

        $this->grants->revokeShare($revocable);
        $this->travel(2)->days();

        $this->assertVisible($user, []);
    }

    public function test_critical_and_sensitive_permissions_cannot_be_shared(): void
    {
        $user = User::factory()->create();

        foreach (['employees.view_sensitive', 'roles.assign'] as $permission) {
            try {
                $this->grants->share($this->inFinance, $user, $permission);
                $this->fail("{$permission} should not be shareable");
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_share_row_for_a_sensitive_permission_is_ignored_even_if_inserted_directly(): void
    {
        $user = User::factory()->create();

        ResourceShare::create([
            'shareable_type' => $this->inFinance->getMorphClass(),
            'shareable_id' => $this->inFinance->id,
            'grantee_type' => ResourceShare::GRANTEE_USER,
            'grantee_id' => $user->id,
            'permission_id' => Permission::query()->where('name', 'employees.view_sensitive')->value('id'),
        ]);

        $this->flushAccess();

        $this->assertFalse($user->can('employees.view_sensitive', $this->inFinance));
    }

    public function test_project_style_scopes_plug_in_without_changing_the_authorization_system(): void
    {
        Schema::create('test_documents', function ($table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('organizational_unit_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        app(ScopeRegistry::class)->register(new class implements ScopeResolver
        {
            public function type(): string
            {
                return 'project';
            }

            public function userScopeIds(User $user): array
            {
                return [7];
            }

            public function impliedPermissions(): array
            {
                return ['test_docs.view'];
            }
        });
        app(PermissionRegistry::class)->module('test_docs', ['view']);
        $this->syncPermissions();

        $inProject = TestDocument::create(['project_id' => 7]);
        $otherProject = TestDocument::create(['project_id' => 8]);
        $noProject = TestDocument::create(['project_id' => null]);

        $member = User::factory()->create(); // no roles at all: access comes from project membership

        $this->flushAccess();
        $this->assertTrue($member->can('test_docs.view', $inProject));
        $this->assertFalse($member->can('test_docs.view', $otherProject));
        $this->assertFalse($member->can('test_docs.view', $noProject));
        $this->assertSame([$inProject->id], TestDocument::query()->accessibleBy($member, 'test_docs.view')->pluck('id')->all());

        // A direct grant scoped to another project adds that project only.
        $this->grants->grant($member, 'test_docs.view', 'cross-project help', scope: ['type' => 'project', 'id' => 8]);
        $this->assertEqualsCanonicalizing(
            [$inProject->id, $otherProject->id],
            TestDocument::query()->accessibleBy($member, 'test_docs.view')->pluck('id')->all(),
        );

        // A scoped denial removes one project again.
        $this->grants->deny($member, 'test_docs.view', 'wall off project 7', scope: ['type' => 'project', 'id' => 7]);
        $this->assertSame([$otherProject->id], TestDocument::query()->accessibleBy($member, 'test_docs.view')->pluck('id')->all());
        $this->assertFalse($member->can('test_docs.view', $inProject));
    }

    public function test_unknown_scope_types_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->grants->grant(User::factory()->create(), 'employees.view', 'bad scope', scope: ['type' => 'galaxy', 'id' => 1]);
    }
}

class TestDocument extends Model implements AccessControlled
{
    use ScopedByAccess;

    protected $table = 'test_documents';

    protected $guarded = [];

    public function accessOwnerUserId(): ?int
    {
        return $this->user_id === null ? null : (int) $this->user_id;
    }

    public function accessOrganizationalUnitId(): ?int
    {
        return $this->organizational_unit_id === null ? null : (int) $this->organizational_unit_id;
    }

    public function accessScopes(): array
    {
        return ['project' => $this->project_id === null ? null : (int) $this->project_id];
    }

    public static function accessColumns(): array
    {
        return ['owner' => 'user_id', 'unit' => 'organizational_unit_id', 'scopes' => ['project' => 'project_id']];
    }
}
