<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laravel skips CSRF verification while running tests. These tests switch it back
 * on (by overriding only that one check) to prove the real behaviour: a missing or
 * stale token must never authenticate or log anyone out, and the person must be
 * sent somewhere useful instead of an error screen.
 */
class SessionExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_login_without_a_csrf_token_is_rejected_and_redirected_with_a_message(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status');
    }

    public function test_login_with_a_valid_csrf_token_succeeds(): void
    {
        $user = User::factory()->create();

        $this->withSession(['_token' => 'valid-token'])
            ->post(route('login.store'), [
                '_token' => 'valid-token',
                'email' => $user->email,
                'password' => 'password',
            ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_without_a_csrf_token_does_not_log_the_user_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertAuthenticatedAs($user);
    }

    public function test_expired_session_message_is_shown_on_the_login_page(): void
    {
        $this->withSession(['status' => 'Your session expired. Please try again.'])
            ->get(route('login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/login')
                ->where('flash.status', 'Your session expired. Please try again.')
            );
    }
}
