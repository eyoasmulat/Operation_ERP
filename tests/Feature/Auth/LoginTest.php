<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_available_to_guests(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('auth.user', null)
            );
    }

    public function test_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard'));
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_login_fails_with_unknown_email(): void
    {
        $response = $this->post(route('login.store'), [
            'email' => 'nobody@example.com',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_unknown_email_and_wrong_password_return_the_same_error(): void
    {
        $user = User::factory()->create();

        $wrongPasswordResponse = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong',
        ]);

        $wrongPasswordResponse->assertSessionHasErrors([
            'email' => trans('auth.failed'),
        ]);

        $unknownEmailResponse = $this->post(route('login.store'), [
            'email' => 'nobody@example.com',
            'password' => 'wrong',
        ]);

        $unknownEmailResponse->assertSessionHasErrors([
            'email' => trans('auth.failed'),
        ]);
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->post(route('login.store'), [])
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_login_requires_a_valid_email_format(): void
    {
        $this->post(route('login.store'), ['email' => 'not-an-email', 'password' => 'password'])
            ->assertSessionHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_login_rejects_non_string_password_and_non_boolean_remember(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => ['password'],
            'remember' => 'maybe',
        ])->assertSessionHasErrors(['password', 'remember']);

        $this->assertGuest();
    }

    public function test_password_is_never_flashed_back_to_the_form(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionMissing('_old_input.password');
    }

    public function test_session_id_is_regenerated_on_login(): void
    {
        $user = User::factory()->create();
        $oldSessionId = Str::random(40);
        $cookie = config('session.cookie');

        // Control: the harness really does present our session id to the app.
        $this->withCookie($cookie, $oldSessionId)->get(route('login'));
        $this->assertSame($oldSessionId, session()->getId());

        $this->withCookie($cookie, $oldSessionId)->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_csrf_token_is_regenerated_on_login(): void
    {
        $user = User::factory()->create();

        $this->withSession(['_token' => 'token-before-login']);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame('token-before-login', session()->token());
    }

    public function test_login_redirects_to_the_originally_requested_protected_page(): void
    {
        Route::middleware(['web', 'auth'])->get('/_test/protected', fn () => 'ok');
        $user = User::factory()->create();

        $this->get('/_test/protected')->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(url('/_test/protected'));
    }

    public function test_login_ignores_user_supplied_redirect_targets(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store').'?redirect=https://evil.example&next=https://evil.example', [
            'email' => $user->email,
            'password' => 'password',
            'redirect' => 'https://evil.example',
            'intended' => 'https://evil.example',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_remember_me_sets_a_long_lived_cookie_and_stores_a_token(): void
    {
        $user = User::factory()->create(['remember_token' => null]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ]);

        $cookie = $response->getCookie(Auth::guard('web')->getRecallerName(), false);

        $this->assertNotNull($cookie, 'Remember cookie was not issued.');
        $this->assertGreaterThan(time() + 60 * 60 * 24 * 30, $cookie->getExpiresTime());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertNotEmpty($user->fresh()->remember_token);
    }

    public function test_login_without_remember_me_sets_no_remember_cookie_or_token(): void
    {
        $user = User::factory()->create(['remember_token' => null]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => false,
        ]);

        $this->assertAuthenticatedAs($user);
        $this->assertNull($response->getCookie(Auth::guard('web')->getRecallerName(), false));
        $this->assertNull($user->fresh()->remember_token);
    }

    public function test_remember_cookie_restores_the_login_when_the_session_is_gone(): void
    {
        $user = User::factory()->create(['remember_token' => null]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ]);

        $recallerName = Auth::guard('web')->getRecallerName();
        $recallerValue = $response->getCookie($recallerName)->getValue();

        // Simulate a browser restart: no session, fresh guard, only the remember cookie.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withCookie($recallerName, $recallerValue)
            ->get(route('dashboard'))
            ->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Auth::guard('web')->viaRemember());
    }
}
