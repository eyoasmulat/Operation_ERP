<?php

namespace Tests\Feature;

use App\Authorization\DataScope;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/** Server-side (Yajra) endpoints behind the Roles, User access and Organizational Units tables. */
class YajraAdminTablesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    /**
     * The query string jQuery DataTables sends in server-side mode.
     *
     * @param  list<array{0: string, 1?: bool, 2?: bool}>  $columns  [name, searchable = true, orderable = true]
     * @param  array<string, string>  $extra  extra params (filters)
     */
    private function tableQuery(array $columns, string $search = '', ?int $orderColumn = 0, string $dir = 'asc', int $start = 0, int $length = 25, array $extra = []): string
    {
        $cols = array_map(fn (array $c) => [
            'data' => $c[0],
            'name' => $c[0],
            'searchable' => ($c[1] ?? true) ? 'true' : 'false',
            'orderable' => ($c[2] ?? true) ? 'true' : 'false',
            'search' => ['value' => '', 'regex' => 'false'],
        ], $columns);

        $query = [
            'draw' => 1,
            'start' => $start,
            'length' => $length,
            'columns' => $cols,
            'search' => ['value' => $search, 'regex' => 'false'],
        ] + $extra;

        if ($orderColumn !== null) {
            $query['order'] = [['column' => $orderColumn, 'dir' => $dir]];
        }

        return http_build_query($query);
    }

    private function roleColumns(): array
    {
        return [['name'], ['data_scope_label', false], ['permissions_count', false], ['users_count', false], ['status', false], ['actions', false, false]];
    }

    private function userColumns(): array
    {
        return [['name'], ['email'], ['status', false, false], ['roles', false, false], ['actions', false, false]];
    }

    private function unitColumns(): array
    {
        return [['name'], ['code'], ['type_label', false], ['lead', false], ['runs', false, false], ['parent'], ['members_count', false], ['status', false], ['actions', false, false]];
    }

    // ---------------------------------------------------------------- roles

    public function test_the_roles_data_endpoint_is_protected_like_the_page(): void
    {
        $url = '/access/roles/data?'.$this->tableQuery($this->roleColumns());

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
        $this->actingAs($this->userWithPermissions(['roles.view']))->getJson($url)->assertOk();
    }

    public function test_roles_rows_show_counts_reach_and_status_and_nothing_else(): void
    {
        $this->makeRole('Visible', ['employees.view'], DataScope::Unit);

        $response = $this->actingAs($this->userWithPermissions(['roles.view']))
            ->getJson('/access/roles/data?'.$this->tableQuery($this->roleColumns(), search: 'visib'))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        $row = $response->json('data.0');

        $this->assertStringContainsString('Visible', $row['name']);
        $this->assertEquals(1, $row['permissions_count']);
        $this->assertSame(DataScope::Unit->label(), $row['data_scope_label']);
        $this->assertStringContainsString('active', $row['status']);
        $this->assertEqualsCanonicalizing(['name', 'data_scope_label', 'permissions_count', 'users_count', 'status', 'actions'], array_keys($row));
    }

    public function test_every_sortable_roles_column_sorts_without_error(): void
    {
        $this->makeRole('Alpha', ['employees.view'], DataScope::Unit);
        $viewer = $this->userWithPermissions(['roles.view']);

        foreach ([0, 1, 2, 3, 4] as $column) {
            foreach (['asc', 'desc'] as $dir) {
                $this->actingAs($viewer)
                    ->getJson('/access/roles/data?'.$this->tableQuery($this->roleColumns(), orderColumn: $column, dir: $dir))
                    ->assertOk();
            }
        }
    }

    public function test_role_action_buttons_follow_the_viewers_permissions(): void
    {
        $this->makeRole('Visible', ['employees.view'], DataScope::Unit);

        $readOnly = $this->actingAs($this->userWithPermissions(['roles.view']))
            ->getJson('/access/roles/data?'.$this->tableQuery($this->roleColumns()))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-inertia-post', $readOnly);
        $this->assertStringNotContainsString('data-action="duplicate"', $readOnly);
    }

    // ---------------------------------------------------------------- user access

    public function test_the_people_data_endpoint_is_protected_searchable_and_never_leaks(): void
    {
        $url = '/access/users/data?'.$this->tableQuery($this->userColumns());

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();

        User::factory()->create(['name' => 'Alice Smith', 'email' => 'alice@example.test']);
        User::factory()->create(['name' => 'Bob Jones', 'email' => 'bob@example.test']);
        $viewer = $this->userWithPermissions(['roles.assign']);
        $viewer->forceFill(['name' => 'Zed Operator', 'email' => 'zed.operator@example.test', 'remember_token' => 'visible-secret-token'])->save();

        $response = $this->actingAs($viewer)
            ->getJson('/access/users/data?'.$this->tableQuery($this->userColumns(), search: 'alice'))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.email', 'alice@example.test');

        $this->assertEqualsCanonicalizing(['name', 'email', 'status', 'roles', 'actions'], array_keys($response->json('data.0')));

        $everyone = $this->actingAs($viewer)->getJson('/access/users/data?'.$this->tableQuery($this->userColumns()))->assertOk()->getContent();
        $this->assertStringNotContainsString($viewer->password, $everyone);
        $this->assertStringNotContainsString('visible-secret-token', $everyone);
    }

    // ---------------------------------------------------------------- organizational units

    private function unit(string $name, ?OrganizationalUnit $parent = null): OrganizationalUnit
    {
        return OrganizationalUnit::factory()->create(['name' => $name, 'parent_id' => $parent?->id]);
    }

    public function test_the_units_data_endpoint_is_protected_and_keeps_hierarchy_order(): void
    {
        $url = '/organization/units/data?'.$this->tableQuery($this->unitColumns(), orderColumn: null);

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();

        $root = $this->unit('A Root');
        $child = $this->unit('B Child', $root);
        $this->unit('C Grandchild', $child);
        $this->unit('D Other');

        $rows = $this->actingAs($this->userWithPermissions(['organizational_units.view']))
            ->getJson($url)->assertOk()->json('data');

        $this->assertCount(4, $rows);

        foreach (['A Root', 'B Child', 'C Grandchild', 'D Other'] as $i => $name) {
            $this->assertStringContainsString($name, $rows[$i]['name']);
        }

        // Depth shows as indentation; children carry the arrow.
        $this->assertStringNotContainsString('↳', $rows[0]['name']);
        $this->assertStringContainsString('↳', $rows[1]['name']);
        $this->assertEqualsCanonicalizing(['name', 'code', 'type_label', 'lead', 'runs', 'parent', 'members_count', 'status', 'actions'], array_keys($rows[0]));
    }

    public function test_units_filter_by_type_and_status_and_search(): void
    {
        $this->unit('A Root');
        $this->unit('Grand Hall');
        $viewer = $this->userWithPermissions(['organizational_units.view']);

        $get = fn (array $extra = [], string $search = '') => $this->actingAs($viewer)
            ->getJson('/organization/units/data?'.$this->tableQuery($this->unitColumns(), search: $search, orderColumn: null, extra: $extra))
            ->assertOk();

        $this->assertCount(2, $get()->json('data'));
        $this->assertCount(2, $get(['type' => 'department', 'status' => 'active'])->json('data'));
        $this->assertCount(0, $get(['status' => 'inactive'])->json('data'));
        $this->assertCount(0, $get(['type' => 'no-such-type'])->json('data'));

        $found = $get(search: 'grand')->json('data');
        $this->assertCount(1, $found);
        $this->assertStringContainsString('Grand Hall', $found[0]['name']);
    }
}
