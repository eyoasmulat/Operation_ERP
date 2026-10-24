<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\OperationalAlert;
use App\Services\Access\AccessGrantService;
use App\Services\Access\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class NotificationAccessTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_assigning_a_role_notifies_the_user(): void
    {
        Notification::fake();

        $this->syncPermissions();
        $actor = User::factory()->create();
        $subject = User::factory()->create();
        $role = $this->makeRole('Ops Lead', ['employees.view']);

        app(RoleService::class)->assignRole($subject, $role, $actor);

        Notification::assertSentTo($subject, OperationalAlert::class, function (OperationalAlert $n): bool {
            return $n->eventKey === 'access.granted'
                && str_contains($n->body, 'Ops Lead');
        });
    }

    public function test_removing_a_role_notifies_the_user(): void
    {
        Notification::fake();

        $this->syncPermissions();
        $actor = User::factory()->create();
        $subject = User::factory()->create();
        $role = $this->makeRole('Ops Lead', ['employees.view']);
        $subject->assignRole($role);

        app(RoleService::class)->removeRole($subject, $role, $actor);

        Notification::assertSentTo($subject, OperationalAlert::class, function (OperationalAlert $n): bool {
            return $n->eventKey === 'access.revoked'
                && str_contains($n->body, 'Ops Lead');
        });
    }

    public function test_direct_permission_grant_notifies_the_user(): void
    {
        Notification::fake();

        $this->syncPermissions();
        $actor = User::factory()->create();
        $subject = User::factory()->create();

        app(AccessGrantService::class)->grant(
            $subject,
            'employees.view',
            'Needed for coverage',
            actor: $actor,
        );

        Notification::assertSentTo($subject, OperationalAlert::class, function (OperationalAlert $n): bool {
            return $n->eventKey === 'access.granted'
                && str_contains($n->body, 'employees.view');
        });
    }

    public function test_self_grant_does_not_notify(): void
    {
        Notification::fake();

        $this->syncPermissions();
        $user = User::factory()->create();

        app(AccessGrantService::class)->grant(
            $user,
            'employees.view',
            'Self',
            actor: $user,
        );

        Notification::assertNothingSent();
    }
}
