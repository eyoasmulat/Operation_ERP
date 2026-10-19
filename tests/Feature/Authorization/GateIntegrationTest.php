<?php

namespace Tests\Feature\Authorization;

use App\Authorization\DataScope;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class GateIntegrationTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_registered_permissions_are_gate_abilities(): void
    {
        $user = $this->userWithPermissions(['employees.view']);

        $this->assertTrue(Gate::forUser($user)->allows('employees.view'));
        $this->assertFalse(Gate::forUser($user)->allows('employees.update'));
        $this->assertTrue($user->hasPermissionTo('employees.view'));
        $this->assertFalse($user->hasPermissionTo('employees.update'));
    }

    public function test_guests_are_denied(): void
    {
        $this->syncPermissions();

        $this->assertFalse(Gate::forUser(null)->allows('employees.view'));
    }

    public function test_unknown_abilities_are_denied_by_default(): void
    {
        $user = $this->administrator();

        $this->assertFalse(Gate::forUser($user)->allows('totally.unknown'));
    }

    public function test_policies_delegate_to_the_central_decision(): void
    {
        $user = $this->userWithPermissions(['employees.view', 'employees.update'], DataScope::Own);
        $mine = EmployeeProfile::factory()->create(['user_id' => $user->id]);
        $theirs = EmployeeProfile::factory()->create();

        $this->assertTrue($user->can('viewAny', EmployeeProfile::class));
        $this->assertTrue($user->can('view', $mine));
        $this->assertFalse($user->can('view', $theirs));
        $this->assertTrue($user->can('update', $mine));
        $this->assertFalse($user->can('update', $theirs));
        $this->assertFalse($user->can('delete', $mine));
        $this->assertFalse($user->can('create', EmployeeProfile::class));
    }

    public function test_sensitive_fields_need_their_own_permission(): void
    {
        $viewer = $this->userWithPermissions(['employees.view']);
        $hr = $this->userWithPermissions(['employees.view', 'employees.view_sensitive']);
        $record = EmployeeProfile::factory()->create();

        $this->assertTrue($viewer->can('view', $record));
        $this->assertFalse($viewer->can('viewSensitive', $record));
        $this->assertTrue($hr->can('viewSensitive', $record));
    }

    public function test_route_middleware_enforces_permissions_on_the_server(): void
    {
        Route::middleware(['web', 'auth', 'can:employees.export'])->get('/_test/export', fn () => 'exported');

        $this->get('/_test/export')->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get('/_test/export')->assertForbidden();

        $this->actingAs($this->userWithPermissions(['employees.export']))->get('/_test/export')->assertOk();
    }
}
