<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SensitiveDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_passwords_are_stored_hashed(): void
    {
        $user = User::factory()->create(['password' => 'plain-text-secret']);

        $this->assertNotSame('plain-text-secret', $user->password);
        $this->assertTrue(Hash::isHashed($user->password));
        $this->assertTrue(Hash::check('plain-text-secret', $user->password));
    }

    public function test_user_serialization_hides_password_and_remember_token(): void
    {
        $array = User::factory()->create(['remember_token' => 'secret-remember-token'])->toArray();

        $this->assertArrayNotHasKey('password', $array);
        $this->assertArrayNotHasKey('remember_token', $array);
    }

    public function test_only_safe_user_fields_are_shared_with_the_frontend(): void
    {
        $user = User::factory()->create(['remember_token' => 'secret-remember-token']);

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $page = $response->inertiaPage();

        $this->assertSame(['id', 'name', 'email'], array_keys($page['props']['auth']['user']));

        $json = json_encode($page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($user->password, $json);
        $this->assertStringNotContainsString('secret-remember-token', $json);
        $this->assertStringNotContainsString('"password"', $json);
        $this->assertStringNotContainsString('remember_token', $json);
    }

    public function test_login_page_exposes_no_user_data_to_guests(): void
    {
        $response = $this->get(route('login'))->assertOk();

        $this->assertNull($response->inertiaProps('auth.user'));
    }

    public function test_submitted_passwords_are_never_written_to_the_log(): void
    {
        $secret = 'Zx9-never-log-this-password';
        $logged = [];

        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.' '.json_encode($event->context);
        });

        $user = User::factory()->create(['password' => $secret]);

        $responses = [
            $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'wrong-'.$secret,
            ]),
            $this->post(route('login.store'), [
                'email' => 'nobody@example.com',
                'password' => $secret,
            ]),
            $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'still-wrong-'.$secret,
            ]),
        ];

        foreach ($logged as $line) {
            $this->assertStringNotContainsString($secret, $line);
        }

        foreach ($responses as $response) {
            $response->assertSessionMissing('password');
        }

        $this->assertGuest();
    }

    public function test_session_cookie_settings_are_safe(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertSame('json', config('session.serialization'));
        $this->assertGreaterThan(0, config('session.lifetime'));

        $cookie = $this->get(route('login'))->getCookie(config('session.cookie'), false);

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }
}
