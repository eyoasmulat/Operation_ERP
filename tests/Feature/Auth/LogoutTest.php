<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_log_out_with_post(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_logout_invalidates_the_session_and_regenerates_the_csrf_token(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession([
            '_token' => 'token-before-logout',
            'marker' => 'must-not-survive',
        ]);

        $this->post(route('logout'));

        $this->assertNull(session('marker'));
        $this->assertNotSame('token-before-logout', session()->token());
    }

    public function test_logout_is_not_available_through_get(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/logout')
            ->assertStatus(405);

        $this->assertAuthenticatedAs($user);
    }

    public function test_guest_cannot_use_the_logout_route(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_dashboard_is_not_accessible_after_logout(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('dashboard'))->assertOk();

        $this->post(route('logout'));
        $this->app['auth']->forgetGuards();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_logout_cycles_the_remember_token_so_old_remember_cookies_stop_working(): void
    {
        $user = User::factory()->create(['remember_token' => null]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ]);

        $recallerName = Auth::guard('web')->getRecallerName();
        $oldRecallerValue = $response->getCookie($recallerName)->getValue();
        $tokenBeforeLogout = $user->fresh()->remember_token;

        $this->post(route('logout'));

        $this->assertNotSame($tokenBeforeLogout, $user->fresh()->remember_token);

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withCookie($recallerName, $oldRecallerValue)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
