<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Restores two checks that were weakened or dropped from the earlier auth tests.
 */
class AuthRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_expired_session_during_an_in_app_visit_redirects_to_login_with_a_message(): void
    {
        $version = (string) (new HandleInertiaRequests)->version(request());

        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your session expired. Please sign in again.');
    }

    public function test_a_plain_guest_visit_shows_no_expiry_message(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('status');
    }

    public function test_passwords_are_never_logged_including_on_successful_login(): void
    {
        $secret = 'Zx9-never-log-this-password';
        $logged = [];

        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.' '.json_encode($event->context);
        });

        $user = User::factory()->create(['password' => $secret]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-'.$secret]);
        $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => $secret]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => $secret]);

        $this->assertAuthenticatedAs($user);

        foreach ($logged as $line) {
            $this->assertStringNotContainsString(
                $secret,
                $line,
                'A log entry contains a submitted password: '.str_replace($secret, '[SECRET]', mb_substr($line, 0, 300)),
            );
        }
    }

    public function test_throttled_forms_redirect_back_with_a_message_instead_of_an_error_screen(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/account/setup', ['token' => 'x', 'email' => 'a@example.com', 'password' => 'y']);
        }

        $this->post('/account/setup', ['token' => 'x', 'email' => 'a@example.com', 'password' => 'y'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Too many attempts. Please wait a moment and try again.');
    }
}
