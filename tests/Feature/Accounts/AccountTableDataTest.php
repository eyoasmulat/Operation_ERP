<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AccountTableDataTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    /** The query string jQuery DataTables sends in server-side mode. */
    private function tableQuery(string $search = '', int $start = 0, int $length = 15): string
    {
        $column = fn (string $name, bool $searchable = true, bool $orderable = true) => [
            'data' => $name,
            'name' => $name,
            'searchable' => $searchable ? 'true' : 'false',
            'orderable' => $orderable ? 'true' : 'false',
            'search' => ['value' => '', 'regex' => 'false'],
        ];

        return http_build_query([
            'draw' => 1,
            'start' => $start,
            'length' => $length,
            'columns' => [
                $column('name'),
                $column('email'),
                $column('status', false, false),
                $column('actions', false, false),
            ],
            'order' => [['column' => 0, 'dir' => 'asc']],
            'search' => ['value' => $search, 'regex' => 'false'],
        ]);
    }

    public function test_it_returns_a_page_of_rows_in_datatables_format(): void
    {
        $admin = $this->administrator();
        User::factory()->count(20)->create();

        $response = $this->actingAs($admin)->getJson('/accounts/data?'.$this->tableQuery())->assertOk();

        $response->assertJsonPath('draw', 1)
            ->assertJsonPath('recordsTotal', User::query()->count())
            ->assertJsonCount(15, 'data');
    }

    public function test_it_pages_through_results(): void
    {
        $admin = $this->administrator();
        User::factory()->count(20)->create();
        $total = User::query()->count();

        $this->actingAs($admin)->getJson('/accounts/data?'.$this->tableQuery(start: 15))
            ->assertOk()
            ->assertJsonCount($total - 15, 'data');
    }

    public function test_it_searches_across_all_pages_not_just_the_current_one(): void
    {
        $admin = $this->administrator();
        User::factory()->count(20)->create();
        User::factory()->create(['name' => 'Zed Unique', 'email' => 'zed-unique@example.test']);

        $this->actingAs($admin)->getJson('/accounts/data?'.$this->tableQuery('zed-unique'))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.email', 'zed-unique@example.test');
    }

    public function test_it_never_exposes_fields_outside_the_allow_list(): void
    {
        $admin = $this->administrator();

        $rows = $this->actingAs($admin)->getJson('/accounts/data?'.$this->tableQuery())->assertOk()->json('data');

        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            $this->assertEqualsCanonicalizing(['name', 'email', 'status', 'actions'], array_keys($row));
        }
    }

    public function test_the_data_endpoint_is_protected_like_the_page(): void
    {
        $this->getJson('/accounts/data?'.$this->tableQuery())->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->getJson('/accounts/data?'.$this->tableQuery())
            ->assertForbidden();

        $this->actingAs($this->userWithPermissions(['accounts.view']))
            ->getJson('/accounts/data?'.$this->tableQuery())
            ->assertOk();
    }

    public function test_the_data_endpoint_never_exposes_secrets(): void
    {
        $viewer = $this->userWithPermissions(['accounts.view']);
        $viewer->forceFill(['remember_token' => 'visible-secret-token'])->save();

        $json = $this->actingAs($viewer)->getJson('/accounts/data?'.$this->tableQuery())->assertOk()->getContent();

        $this->assertStringNotContainsString($viewer->password, $json);
        $this->assertStringNotContainsString('visible-secret-token', $json);
    }

    public function test_action_buttons_follow_the_viewers_permissions(): void
    {
        $viewer = $this->userWithPermissions(['accounts.view']); // can look, cannot deactivate/invite
        User::factory()->create();

        $json = $this->actingAs($viewer)->getJson('/accounts/data?'.$this->tableQuery())->assertOk()->getContent();

        $this->assertStringNotContainsString('data-inertia-post', $json);
    }
}
