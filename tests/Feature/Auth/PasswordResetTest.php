<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC = 'If an account exists for that email, a password reset link is on its way.';

    private const NEW_PASSWORD = 'a-brand-new-passphrase';

    private function requestLink(string $email)
    {
        return $this->post('/forgot-password', ['email' => $email]);
    }

    /** Request a link for an existing user and return the emailed token. */
    private function tokenFor(User $user): string
    {
        Notification::fake();
        $this->requestLink($user->email);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        return $token;
    }

    private function reset(User $user, string $token, string $password = self::NEW_PASSWORD, ?string $confirmation = null)
    {
        return $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ]);
    }

    public function test_the_pages_are_available_to_guests_and_not_to_signed_in_users(): void
    {
        $this->get('/forgot-password')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/forgot-password'));

        $this->get('/reset-password/some-token?email=a@example.com')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/reset-password')->where('token', 'some-token')->where('email', 'a@example.com'));

        $this->actingAs(User::factory()->create())->get('/forgot-password')->assertRedirect(route('dashboard'));
    }

    public function test_an_active_account_receives_a_link_and_the_same_answer_everyone_gets(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->requestLink($user->email)->assertSessionHas('status', self::GENERIC);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_the_email_is_matched_regardless_of_letter_case(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'person@example.com']);

        $this->requestLink('  PERSON@Example.com ');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_unknown_deactivated_and_pending_accounts_get_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        $deactivated = User::factory()->create(['deactivated_at' => now()]);
        $pending = User::factory()->create(['invited_at' => now(), 'invitation_accepted_at' => null]);

        foreach (['nobody@example.com', $deactivated->email, $pending->email] as $email) {
            $this->requestLink($email)->assertSessionHas('status', self::GENERIC)->assertSessionHasNoErrors();
        }

        Notification::assertNothingSent();
    }

    public function test_the_request_form_validates_the_email(): void
    {
        $this->requestLink('')->assertSessionHasErrors('email');
        $this->requestLink('not-an-email')->assertSessionHasErrors('email');
    }

    public function test_a_password_can_be_reset_with_the_emailed_token_exactly_once(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $token = $this->tokenFor($user);

        $this->reset($user, $token)->assertRedirect(route('login'))->assertSessionHas('status');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $fresh->password));
        $this->assertNotSame('old-remember-token', $fresh->remember_token, 'remember-me cookies must stop working');

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::NEW_PASSWORD]);
        $this->assertAuthenticatedAs($fresh);

        auth()->logout();
        $this->reset($user, $token, 'another-long-passphrase')->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_weak_mismatched_wrong_and_expired_attempts_are_rejected(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->reset($user, $token, 'short')->assertSessionHasErrors('password');
        $this->reset($user, $token, self::NEW_PASSWORD, 'something-else-entirely')->assertSessionHasErrors('password');
        $this->reset($user, 'not-the-token')->assertSessionHasErrors('email');

        $this->travel(61)->minutes();
        $this->reset($user, $token)->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_an_account_deactivated_after_requesting_a_link_cannot_use_it(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $user->forceFill(['deactivated_at' => now()])->save();

        $this->reset($user, $token)->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_a_pending_invitation_cannot_be_completed_through_the_reset_flow(): void
    {
        $user = User::factory()->create(['invited_at' => now(), 'invitation_accepted_at' => null]);
        $token = Password::broker()->createToken($user);

        $this->reset($user, $token)->assertSessionHasErrors('email');

        $this->assertNull($user->fresh()->invitation_accepted_at);
    }

    public function test_the_forms_are_throttled_with_a_friendly_message(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->requestLink('someone@example.com');
        }

        $this->requestLink('someone@example.com')
            ->assertRedirect()
            ->assertSessionHas('status', 'Too many attempts. Please wait a moment and try again.');
    }
}
