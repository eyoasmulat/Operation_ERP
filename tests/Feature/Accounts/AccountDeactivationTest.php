<?php

namespace Tests\Feature\Accounts;

use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AccountDeactivationTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_a_deactivated_account_cannot_sign_in_and_gets_the_generic_error(): void
    {
        $user = User::factory()->create(['deactivated_at' => now()]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertGuest();
    }

    public function test_a_live_session_ends_on_the_next_request_after_deactivation(): void
    {
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('dashboard'))->assertOk();

        app(AccountService::class)->deactivate(User::query()->findOrFail($user->id));
        $this->app['auth']->forgetGuards();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivation_invalidates_remember_me_cookies(): void
    {
        $user = User::factory()->create(['remember_token' => null]);
        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => true]);

        $recallerName = $this->app['auth']->guard('web')->getRecallerName();
        $recallerValue = $response->getCookie($recallerName)->getValue();

        app(AccountService::class)->deactivate(User::query()->findOrFail($user->id));

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withCookie($recallerName, $recallerValue)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivation_keeps_the_employee_record_and_the_role_history(): void
    {
        $user = $this->userWithPermissions(['employees.view']);
        $profile = EmployeeProfile::factory()->create(['user_id' => $user->id]);

        app(AccountService::class)->deactivate($user);

        $this->assertSame($user->id, $profile->fresh()->user_id);
        $this->assertSame(1, $user->roles()->count());
        $this->assertNotNull($user->fresh()->deactivated_at);
        $this->assertFalse($user->fresh()->can('employees.view'));
    }

    public function test_reactivation_restores_sign_in_and_access(): void
    {
        $user = $this->userWithPermissions(['employees.view']);
        $service = app(AccountService::class);

        $service->deactivate($user);
        $service->reactivate($user);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertTrue($user->fresh()->can('employees.view'));
    }

    public function test_only_users_with_permission_can_deactivate_accounts(): void
    {
        $target = User::factory()->create();

        $this->actingAs(User::factory()->create())->post("/accounts/{$target->id}/deactivate")->assertForbidden();
        $this->assertNull($target->fresh()->deactivated_at);

        $actor = $this->userWithPermissions(['accounts.view', 'accounts.deactivate']);
        $this->actingAs($actor)->post("/accounts/{$target->id}/deactivate")->assertSessionHas('status');

        $this->assertNotNull($target->fresh()->deactivated_at);
        $this->assertSame($actor->id, $target->fresh()->deactivated_by);
    }

    public function test_nobody_can_deactivate_their_own_account(): void
    {
        $actor = $this->userWithPermissions(['accounts.deactivate']);

        $this->actingAs($actor)->post("/accounts/{$actor->id}/deactivate")->assertForbidden();

        $this->assertNull($actor->fresh()->deactivated_at);
    }

    public function test_the_last_administrator_cannot_be_deactivated_through_the_web_either(): void
    {
        $admin = $this->administrator();
        $actor = $this->userWithPermissions(['accounts.deactivate']);

        $this->actingAs($actor)
            ->post("/accounts/{$admin->id}/deactivate")
            ->assertSessionHasErrors('account');

        $this->assertNull($admin->fresh()->deactivated_at);
    }

    public function test_accounts_can_be_reactivated_through_the_web(): void
    {
        $target = User::factory()->create(['deactivated_at' => now()]);
        $actor = $this->userWithPermissions(['accounts.deactivate']);

        $this->actingAs($actor)->post("/accounts/{$target->id}/reactivate")->assertSessionHas('status');

        $this->assertNull($target->fresh()->deactivated_at);
    }
}
