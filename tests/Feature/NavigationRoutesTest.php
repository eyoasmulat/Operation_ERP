<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NavigationRoutesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function sidebarPages(): array
    {
        return [
            'crm.leads.index' => 'crm/leads/index',
            'crm.contacts.index' => 'crm/contacts/index',
            'crm.customers.index' => 'crm/customers/index',
            'crm.opportunities.index' => 'crm/opportunities/index',
            'employees.index' => 'employees/index',
            'projects.index' => 'projects/index',
            'tasks.index' => 'tasks/index',
            'tickets.index' => 'tickets/index',
            'weekly-plans.index' => 'weekly-plans/index',
            'reports.index' => 'reports/index',
        ];
    }

    public function test_guest_is_redirected_from_sidebar_pages_to_login(): void
    {
        $this->get(route('crm.leads.index'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_open_sidebar_pages(): void
    {
        $user = User::factory()->create();

        foreach ($this->sidebarPages() as $route => $component) {
            $this->actingAs($user)
                ->get(route($route))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }
}
