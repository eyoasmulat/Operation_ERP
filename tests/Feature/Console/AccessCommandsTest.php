<?php

namespace Tests\Feature\Console;

use App\Authorization\LastAdministratorGuard;
use App\Authorization\PermissionRegistry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AccessCommandsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const SECRET = 'very-long-setup-passphrase';

    public function test_permissions_sync_command_copies_the_catalogue(): void
    {
        $this->artisan('permissions:sync')
            ->expectsOutputToContain('Permissions synced:')
            ->assertSuccessful();

        $this->assertSame(count(app(PermissionRegistry::class)->names()), Permission::query()->count());
    }

    public function test_the_first_administrator_is_created_safely(): void
    {
        $this->artisan('access:create-first-admin', ['--name' => 'Ada Admin', '--email' => 'Ada@Example.test'])
            ->expectsQuestion('Password', self::SECRET)
            ->expectsQuestion('Confirm password', self::SECRET)
            ->doesntExpectOutputToContain(self::SECRET)
            ->assertSuccessful();

        $user = User::query()->where('email', 'ada@example.test')->firstOrFail();

        $this->assertNotSame(self::SECRET, $user->password);
        $this->assertTrue(Hash::check(self::SECRET, $user->password));
        $this->assertSame('active', $user->accountStatus());

        $role = $user->roles()->firstOrFail();
        $this->assertTrue($role->is_active);
        $this->assertEqualsCanonicalizing(
            app(PermissionRegistry::class)->names(),
            $role->permissions()->pluck('name')->all(),
        );
        $this->assertSame(1, app(LastAdministratorGuard::class)->administratorCount());
        $this->assertTrue($user->can('roles.assign'));

        $this->post(route('login.store'), ['email' => 'ada@example.test', 'password' => self::SECRET]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_it_refuses_to_run_when_an_administrator_already_exists(): void
    {
        $this->administrator();
        $users = User::query()->count();

        $this->artisan('access:create-first-admin', ['--name' => 'Eve', '--email' => 'eve@example.test'])
            ->assertFailed();

        $this->assertSame($users, User::query()->count());
    }

    public function test_it_refuses_an_email_that_already_has_an_account(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->artisan('access:create-first-admin', ['--name' => 'Eve', '--email' => 'taken@example.test'])
            ->assertFailed();

        $this->assertSame(0, Role::query()->count());
    }

    public function test_it_rejects_weak_or_mismatched_passwords_and_creates_nothing(): void
    {
        $this->artisan('access:create-first-admin', ['--name' => 'Ada', '--email' => 'ada@example.test'])
            ->expectsQuestion('Password', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->assertFailed();

        $this->artisan('access:create-first-admin', ['--name' => 'Ada', '--email' => 'ada@example.test'])
            ->expectsQuestion('Password', self::SECRET)
            ->expectsQuestion('Confirm password', self::SECRET.'-different')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }
}
