<?php

namespace Tests\Feature;

use App\Authorization\DataScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class NavigationRoutesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    /**
     * Sidebar pages that are wired today (CRM and Reports are listed in the nav UI but not registered yet).
     *
     * @return array<string, string>
     */
    private function sidebarPages(): array
    {
        return [
            'employees.index' => 'employees/index',
            'projects.index' => 'projects/index',
            'tasks.index' => 'tasks/index',
            'tickets.index' => 'tickets/index',
            'weekly-plans.index' => 'weekly-plans/index',
        ];
    }

    public function test_guest_is_redirected_from_sidebar_pages_to_login(): void
    {
        $this->get(route('projects.index'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_open_sidebar_pages(): void
    {
        $this->syncPermissions();
        $user = $this->userWithPermissions([
            'employees.view',
            'projects.view',
            'tasks.view',
            'tickets.view',
            'weekly_plans.view',
        ], DataScope::All);

        foreach ($this->sidebarPages() as $route => $component) {
            $this->actingAs($user)
                ->get(route($route))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }
}
