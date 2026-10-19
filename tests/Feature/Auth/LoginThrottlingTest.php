<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class LoginThrottlingTest extends TestCase
{
    use RefreshDatabase;

    private function failLogin(string $email, string $password = 'wrong-password')
    {
        return $this->post(route('login.store'), [
            'email' => $email,
            'password' => $password,
        ]);
    }

    private function emailError(): string
    {
        $errors = session('errors');

        if (is_array($errors)) {
            return (string) (
                $errors['default']['messages']['email'][0] ?? ''
            );
        }

        return (string) (
            $errors?->getBag('default')->first('email') ?? ''
        );
    }

    public function test_account_is_locked_after_too_many_failed_attempts_even_with_the_correct_password(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < LoginRequest::MAX_ATTEMPTS_PER_ACCOUNT; $i++) {
            $response = $this->failLogin($user->email);

            $response->assertSessionHasErrors([
                'email' => trans('auth.failed'),
            ]);
        }

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();

        $response->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'Too many login attempts',
            $response->getSession()->get('errors')->getBag('default')->first('email')
        );
    }

    public function test_lockout_event_is_dispatched_when_throttled(): void
    {
        Event::fake([Lockout::class]);
        $user = User::factory()->create();

        for ($i = 0; $i <= LoginRequest::MAX_ATTEMPTS_PER_ACCOUNT; $i++) {
            $this->failLogin($user->email);
        }

        Event::assertDispatched(Lockout::class);
    }

    public function test_throttle_key_ignores_email_letter_case(): void
    {
        $user = User::factory()->create();

        $this->failLogin('Person@Example.com');
        $this->failLogin('person@example.com');
        $this->failLogin('PERSON@EXAMPLE.COM');
        $this->failLogin('person@Example.com');
        $this->failLogin('PERSON@example.com');
        $this->failLogin('pErSoN@example.com');

        $this->assertStringContainsString('Too many login attempts', $this->emailError());
        $this->assertGuest();
    }

    public function test_locking_one_account_does_not_block_a_different_account(): void
    {
        $locked = User::factory()->create();
        $other = User::factory()->create();

        for ($i = 0; $i < LoginRequest::MAX_ATTEMPTS_PER_ACCOUNT; $i++) {
            $this->failLogin($locked->email);
        }

        $this->post(route('login.store'), ['email' => $other->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($other);
    }

    public function test_ip_wide_limit_blocks_guessing_across_many_emails(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < LoginRequest::MAX_ATTEMPTS_PER_IP; $i++) {
            $this->failLogin("guess-{$i}@example.com");
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
        $this->assertStringContainsString('Too many login attempts', $this->emailError());
    }

    public function test_successful_login_resets_the_account_counter(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < LoginRequest::MAX_ATTEMPTS_PER_ACCOUNT - 1; $i++) {
            $this->failLogin($user->email);
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));

        // A full allowance of failures is available again, none of them throttled.
        for ($i = 0; $i < LoginRequest::MAX_ATTEMPTS_PER_ACCOUNT; $i++) {
            $this->failLogin($user->email);
            $this->assertSame(trans('auth.failed'), $this->emailError());
        }
    }

    public function test_lockout_expires_after_the_decay_window(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i <= LoginRequest::MAX_ATTEMPTS_PER_ACCOUNT; $i++) {
            $this->failLogin($user->email);
        }
        $this->assertStringContainsString('Too many login attempts', $this->emailError());

        $this->travel(LoginRequest::DECAY_SECONDS + 1)->seconds();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }
}
