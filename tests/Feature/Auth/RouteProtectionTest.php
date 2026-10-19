<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_the_dashboard_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_see_the_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/index')
                ->where('auth.user.id', $user->id)
                ->where('auth.user.email', $user->email)
            );
    }

    public function test_authenticated_user_is_redirected_away_from_the_login_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_authenticated_user_cannot_post_to_the_login_route(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('login.store'), ['email' => 'x@example.com', 'password' => 'x'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_root_redirects_guests_to_login_and_users_to_dashboard(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }

    public function test_request_with_an_expired_or_unknown_session_is_treated_as_a_guest(): void
    {
        $this->withCookie(config('session.cookie'), Str::random(40))
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_csrf_protection_is_part_of_the_middleware_for_state_changing_auth_routes(): void
    {
        $router = $this->app['router'];

        $middlewareGroups = app(Kernel::class)
            ->getMiddlewareGroups();

        $this->assertContains(
            PreventRequestForgery::class,
            $middlewareGroups['web'],
            'The web middleware group is missing CSRF protection.',
        );

        foreach (['login.store', 'logout'] as $name) {
            $route = $router->getRoutes()->getByName($name);

            $this->assertContains(
                'web',
                $route->middleware(),
                "Route [{$name}] is missing the web middleware group.",
            );
        }
    }

    public function test_expired_session_during_an_inertia_request_redirects_to_login_with_a_message(): void
    {
        $this->app->bind(
            PreventRequestForgery::class,
            fn ($app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
            {
                protected function runningUnitTests()
                {
                    return false;
                }
            },
        );

        $this->withHeaders(['X-Inertia' => 'true'])
            ->post(route('login.store'), [
                'email' => 'x@example.com',
                'password' => 'x',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHas(
                'status',
                'Your session expired. Please sign in again.',
            );
    }

    public function test_plain_guest_visit_to_a_protected_page_shows_no_expiry_message(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('status');
    }
}
