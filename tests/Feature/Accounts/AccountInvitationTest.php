<?php

namespace Tests\Feature\Accounts;

use App\Models\EmployeeProfile;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AccountInvitationTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const STRONG_PASSWORD = 'a-long-private-passphrase';

    private function creator(): User
    {
        return $this->userWithPermissions(['accounts.view', 'accounts.create']);
    }

    /** Invite someone and return [user, token]. */
    private function invite(string $email = 'new.person@example.com', array $extra = []): array
    {
        Notification::fake();

        $this->actingAs($this->creator())
            ->post('/accounts', ['name' => 'New Person', 'email' => $email, ...$extra]);

        $user = User::query()->where('email', strtolower($email))->firstOrFail();
        $token = null;

        Notification::assertSentTo($user, AccountInvitation::class, function (AccountInvitation $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        // The person opening the invitation is not signed in as the administrator.
        auth()->logout();

        return [$user, $token];
    }

    private function setPassword(User $user, string $token, string $password = self::STRONG_PASSWORD, ?string $confirmation = null)
    {
        return $this->post('/account/setup', [
            'token' => $token,
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ]);
    }

    public function test_guests_and_users_without_permission_cannot_create_accounts(): void
    {
        $this->post('/accounts', ['name' => 'X', 'email' => 'x@example.com'])->assertRedirect(route('login'));

        $this->actingAs($this->userWithPermissions(['accounts.view']))
            ->post('/accounts', ['name' => 'X', 'email' => 'x@example.com'])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_an_authorized_user_invites_a_pending_account_without_assigning_any_access(): void
    {
        [$user] = $this->invite('New.Person@Example.com');

        $this->assertSame('new.person@example.com', $user->email);
        $this->assertSame('pending', $user->accountStatus());
        $this->assertNotNull($user->invited_at);
        $this->assertNull($user->invitation_accepted_at);
        $this->assertSame(0, $user->roles()->count());
        $this->assertSame(0, $user->permissionGrants()->count());
    }

    public function test_the_invited_account_has_no_usable_password_until_the_person_sets_one(): void
    {
        [$user] = $this->invite();

        foreach (['password', 'Password1!', '', self::STRONG_PASSWORD] as $guess) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => $guess]);
            $this->assertGuest();
        }
    }

    public function test_the_person_chooses_their_own_password_and_can_then_sign_in(): void
    {
        [$user, $token] = $this->invite();

        $this->get(route('account.setup', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/set-password')->where('email', $user->email)->where('token', $token));

        $this->setPassword($user, $token)->assertRedirect(route('login'));

        $fresh = $user->fresh();
        $this->assertSame('active', $fresh->accountStatus());
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertTrue(Hash::check(self::STRONG_PASSWORD, $fresh->password));
        $this->assertNotSame(self::STRONG_PASSWORD, $fresh->password);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => self::STRONG_PASSWORD]);
        $this->assertAuthenticatedAs($fresh);
    }

    public function test_an_invitation_link_works_only_once(): void
    {
        [$user, $token] = $this->invite();

        $this->setPassword($user, $token)->assertRedirect(route('login'));
        $this->setPassword($user, $token, 'another-long-passphrase')->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check(self::STRONG_PASSWORD, $user->fresh()->password));
    }

    public function test_weak_or_mismatched_passwords_are_rejected(): void
    {
        [$user, $token] = $this->invite();

        $this->setPassword($user, $token, 'short')->assertSessionHasErrors('password');
        $this->setPassword($user, $token, self::STRONG_PASSWORD, 'something-different-entirely')->assertSessionHasErrors('password');

        $this->assertSame('pending', $user->fresh()->accountStatus());
    }

    public function test_a_wrong_token_is_rejected(): void
    {
        [$user] = $this->invite();

        $this->setPassword($user, 'not-the-real-token')->assertSessionHasErrors('email');

        $this->assertSame('pending', $user->fresh()->accountStatus());
    }

    public function test_an_expired_invitation_is_rejected(): void
    {
        [$user, $token] = $this->invite();

        $this->travel(73)->hours();

        $this->setPassword($user, $token)->assertSessionHasErrors('email');
        $this->assertSame('pending', $user->fresh()->accountStatus());
    }

    public function test_a_deactivated_account_cannot_complete_its_invitation(): void
    {
        [$user, $token] = $this->invite();
        $user->forceFill(['deactivated_at' => now()])->save();

        $this->setPassword($user, $token)->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check(self::STRONG_PASSWORD, $user->fresh()->password));
    }

    public function test_duplicate_emails_are_rejected_regardless_of_letter_case(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($this->creator())
            ->post('/accounts', ['name' => 'Copycat', 'email' => 'TAKEN@example.com'])
            ->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->where('email', 'taken@example.com')->count());
    }

    public function test_an_account_can_be_linked_to_an_existing_employee_record(): void
    {
        $profile = EmployeeProfile::factory()->create();

        [$user] = $this->invite('linked@example.com', ['employee_profile_id' => $profile->id]);

        $this->assertSame($user->id, $profile->fresh()->user_id);
        $this->assertSame($profile->id, $user->employeeProfile->id);
    }

    public function test_an_employee_record_that_already_has_a_login_cannot_be_linked_again(): void
    {
        $owner = User::factory()->create();
        $profile = EmployeeProfile::factory()->create(['user_id' => $owner->id]);
        $before = User::query()->count();

        $this->actingAs($this->creator())
            ->post('/accounts', ['name' => 'Second', 'email' => 'second@example.com', 'employee_profile_id' => $profile->id])
            ->assertSessionHasErrors('employee_profile_id');

        $this->assertSame($before + 1, User::query()->count(), 'only the creator exists besides the owner; no new account was left behind');
        $this->assertSame($owner->id, $profile->fresh()->user_id);
    }

    public function test_pending_invitations_can_be_resent_but_active_accounts_cannot(): void
    {
        [$pending] = $this->invite();
        $active = User::factory()->create();
        $creator = $this->creator();

        Notification::fake();

        $this->actingAs($creator)->post("/accounts/{$pending->id}/resend-invitation");
        $this->actingAs($creator)->post("/accounts/{$active->id}/resend-invitation");

        Notification::assertSentToTimes($pending, AccountInvitation::class, 1);
        Notification::assertNotSentTo($active, AccountInvitation::class);
    }

    public function test_resending_requires_permission(): void
    {
        [$pending] = $this->invite();

        $this->actingAs($this->userWithPermissions(['accounts.view']))
            ->post("/accounts/{$pending->id}/resend-invitation")
            ->assertForbidden();
    }

    public function test_the_accounts_page_requires_permission_and_never_exposes_secrets(): void
    {
        $this->actingAs(User::factory()->create())->get('/accounts')->assertForbidden();

        $viewer = $this->userWithPermissions(['accounts.view']);
        $viewer->forceFill(['remember_token' => 'visible-secret-token'])->save();

        $response = $this->actingAs($viewer)->get('/accounts')->assertOk();
        $page = $response->inertiaPage();

        foreach ($page['props']['accounts']['data'] as $row) {
            $this->assertSame(['id', 'name', 'email', 'status'], array_keys($row));
        }

        $json = json_encode($page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($viewer->password, $json);
        $this->assertStringNotContainsString('visible-secret-token', $json);
    }
}
