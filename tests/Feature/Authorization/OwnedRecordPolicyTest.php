<?php

namespace Tests\Feature\Authorization;

use App\Authorization\PermissionRegistry;
use App\Models\User;
use App\Policies\OwnedRecordPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class OwnedRecordPolicyTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private OwnedRecordPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncPermissions();

        $this->policy = new class extends OwnedRecordPolicy {};
    }

    private function dummyRecord(array $attributes = []): Model
    {
        return new class($attributes) extends Model
        {
            protected $guarded = [];
        };
    }

    public function test_owner_can_view_update_and_delete_record(): void
    {
        $owner = User::factory()->create();
        $record = $this->dummyRecord(['owner_id' => $owner->id]);

        $this->assertTrue($this->policy->view($owner, $record));
        $this->assertTrue($this->policy->update($owner, $record));
        $this->assertTrue($this->policy->delete($owner, $record));
    }

    public function test_non_owner_without_permissions_is_denied(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $record = $this->dummyRecord(['owner_id' => $owner->id]);

        $this->assertFalse($this->policy->view($other, $record));
        $this->assertFalse($this->policy->update($other, $record));
        $this->assertFalse($this->policy->delete($other, $record));
    }

    public function test_administrator_has_widened_access(): void
    {
        $owner = User::factory()->create();
        $admin = $this->makeRole(
            (string) config('authorization.initial_administrator_role'),
            app(PermissionRegistry::class)->names(),
        );
        $adminUser = User::factory()->create();
        $adminUser->assignRole($admin);

        $record = $this->dummyRecord(['owner_id' => $owner->id]);

        $this->assertTrue($this->policy->view($adminUser, $record));
        $this->assertTrue($this->policy->update($adminUser, $record));
        $this->assertTrue($this->policy->delete($adminUser, $record));
    }

    public function test_user_with_management_permission_has_widened_access(): void
    {
        $owner = User::factory()->create();
        $manager = $this->userWithPermissions(['crm_settings.manage']);

        $record = $this->dummyRecord(['owner_user_id' => $owner->id]);

        $this->assertTrue($this->policy->view($manager, $record));
        $this->assertTrue($this->policy->update($manager, $record));
        $this->assertTrue($this->policy->delete($manager, $record));
    }
}
