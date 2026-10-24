<?php

namespace Tests\Feature;

use App\Authorization\DataScope;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class YajraPlansLeaveTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime();
        $this->syncPermissions();
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    /**
     * The query string jQuery DataTables sends in server-side mode.
     *
     * @param  list<array{0: string, 1?: bool, 2?: bool}>  $columns  [name, searchable = true, orderable = true]
     * @param  array<string, string>  $extra  extra params (filters)
     */
    private function tableQuery(array $columns, string $search = '', ?int $orderColumn = null, string $dir = 'asc', array $extra = []): string
    {
        $query = [
            'draw' => 1,
            'start' => 0,
            'length' => 50,
            'columns' => array_map(fn (array $c) => [
                'data' => $c[0],
                'name' => $c[0],
                'searchable' => ($c[1] ?? true) ? 'true' : 'false',
                'orderable' => ($c[2] ?? true) ? 'true' : 'false',
                'search' => ['value' => '', 'regex' => 'false'],
            ], $columns),
            'search' => ['value' => $search, 'regex' => 'false'],
        ] + $extra;

        if ($orderColumn !== null) {
            $query['order'] = [['column' => $orderColumn, 'dir' => $dir]];
        }

        return http_build_query($query);
    }

    private function planColumns(): array
    {
        return [['plan_number'], ['period', false], ['scope', false, false], ['owner', false], ['status', false], ['commitments_count', false], ['actions', false, false]];
    }

    private function leaveColumns(): array
    {
        return [['employee'], ['type', false], ['start_date', false], ['end_date', false], ['days', false], ['status', false], ['actions', false, false]];
    }

    private function assertEverySortableColumnWorks(string $url, array $columns, User $viewer): void
    {
        foreach ($columns as $index => $column) {
            if (($column[2] ?? true) === false) {
                continue;
            }

            foreach (['asc', 'desc'] as $dir) {
                $this->actingAs($viewer)->getJson($url.'?'.$this->tableQuery($columns, orderColumn: $index, dir: $dir))->assertOk();
            }
        }
    }

    // ---------------------------------------------------------------- weekly plans

    public function test_the_plans_endpoint_is_protected_and_matches_the_list_page(): void
    {
        $url = '/weekly-plans/data?'.$this->tableQuery($this->planColumns());

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();

        $own = $this->userWithPermissions(['weekly_plans.view'], DataScope::Own);
        WeeklyPlan::factory()->count(2)->create(['owner_user_id' => $own->id]);
        WeeklyPlan::factory()->count(3)->create();

        foreach ([$this->userWithPermissions(['weekly_plans.view'], DataScope::All), $own] as $viewer) {
            $page = $this->actingAs($viewer)->get('/weekly-plans')->assertOk()->viewData('page')['props']['plans'];
            $data = $this->actingAs($viewer)->getJson($url)->assertOk();

            $data->assertJsonPath('recordsTotal', $page['total']);
            $html = implode(' ', array_column($data->json('data'), 'plan_number'));

            foreach ($page['data'] as $row) {
                $this->assertStringContainsString($row['plan_number'], $html);
            }
        }
    }

    public function test_plans_search_filters_sorting_and_allow_list(): void
    {
        $viewer = $this->userWithPermissions(['weekly_plans.view'], DataScope::All);
        WeeklyPlan::factory()->create(['title' => 'Launch week', 'owner_user_id' => $viewer->id]);
        WeeklyPlan::factory()->count(2)->create();

        $get = fn (array $extra = [], string $search = '') => $this->actingAs($viewer)
            ->getJson('/weekly-plans/data?'.$this->tableQuery($this->planColumns(), search: $search, extra: $extra))->assertOk();

        $this->assertCount(1, $get(search: 'launch')->json('data'));
        $this->assertCount(1, $get(['mine' => '1'])->json('data'));
        $this->assertCount(0, $get(['status' => 'no-such-status'])->json('data'));

        $this->assertEverySortableColumnWorks('/weekly-plans/data', $this->planColumns(), $viewer);

        $row = $get(search: 'launch')->json('data.0');
        $this->assertEqualsCanonicalizing(['plan_number', 'period', 'scope', 'owner', 'status', 'commitments_count', 'actions'], array_keys($row));
    }

    // ---------------------------------------------------------------- leave

    public function test_the_leave_endpoint_is_protected_and_matches_the_list_page(): void
    {
        $url = '/leave/data?'.$this->tableQuery($this->leaveColumns());

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();

        $unitA = OrganizationalUnit::factory()->create();
        $unitB = OrganizationalUnit::factory()->create();
        $type = LeaveType::factory()->create(['annual_days' => 10]);

        $alice = $this->staff(['leave.view', 'leave.request'], DataScope::Own, $unitA);
        $bob = $this->staff(['leave.view', 'leave.request'], DataScope::Own, $unitB);
        $manager = $this->staff(['leave.view', 'leave.approve'], DataScope::Unit, $unitA);
        $everyone = $this->staff(['leave.view', 'leave.approve'], DataScope::All);

        $this->leaveFor($alice->employeeProfile, $type);
        $this->leaveFor($bob->employeeProfile, $type);

        foreach ([$alice, $manager, $everyone] as $viewer) {
            $listed = collect($this->actingAs($viewer)->get('/leave')->assertOk()->inertiaProps('requests.data'))->count();
            $this->actingAs($viewer)->getJson($url)->assertOk()->assertJsonPath('recordsTotal', $listed);
        }
    }

    public function test_leave_search_filters_sorting_and_allow_list(): void
    {
        $type = LeaveType::factory()->create(['annual_days' => 10]);
        $viewer = $this->staff(['leave.view', 'leave.approve'], DataScope::All);
        $person = $this->staff(['leave.view', 'leave.request'], DataScope::Own);
        $person->employeeProfile->update(['full_name' => 'Zed Unique']);
        $this->leaveFor($person->employeeProfile, $type);

        $get = fn (array $extra = [], string $search = '') => $this->actingAs($viewer)
            ->getJson('/leave/data?'.$this->tableQuery($this->leaveColumns(), search: $search, extra: $extra))->assertOk();

        $this->assertCount(1, $get(search: 'zed')->json('data'));
        $this->assertCount(1, $get(search: $person->employeeProfile->employee_number)->json('data'));
        $this->assertCount(0, $get(search: 'nobody-by-this-name')->json('data'));
        $this->assertCount(0, $get(['status' => 'rejected'])->json('data'));

        $this->assertEverySortableColumnWorks('/leave/data', $this->leaveColumns(), $viewer);

        $row = $get(search: 'zed')->json('data.0');
        $this->assertEqualsCanonicalizing(['employee', 'type', 'start_date', 'end_date', 'days', 'status', 'actions', 'cal'], array_keys($row));
        $this->assertIsString($row['start_date']); // date tile HTML for the table
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $row['cal']['start_date']); // raw date for the calendar
    }
}
