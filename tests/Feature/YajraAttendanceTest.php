<?php

namespace Tests\Feature;

use App\Authorization\DataScope;
use App\Models\AttendanceRecord;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\Attendance\AttendanceTableQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesHrFixtures;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class YajraAttendanceTest extends TestCase
{
    use CreatesHrFixtures, InteractsWithAccessControl, RefreshDatabase;

    private User $alice;   // unit A employee

    private User $bob;     // unit B employee

    private User $manager; // manages unit A

    private User $everyone; // sees everyone

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeHrTime(); // 2026-10-19
        $this->syncPermissions();
        $this->activeDefaultSchedule();

        $unitA = OrganizationalUnit::factory()->create();
        $unitB = OrganizationalUnit::factory()->create();

        $this->alice = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, $unitA);
        $this->bob = $this->staff(['attendance.view', 'attendance.record'], DataScope::Own, $unitB);
        $this->manager = $this->staff(['attendance.view', 'attendance.record', 'attendance.manage'], DataScope::Unit, $unitA);
        $this->everyone = $this->staff(['attendance.view'], DataScope::All);
    }

    protected function tearDown(): void
    {
        $this->unfreezeTime();
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    private function recordFor(User $user, string $date = '2026-10-15', array $overrides = []): AttendanceRecord
    {
        return AttendanceRecord::query()->create($overrides + [
            'employee_profile_id' => $user->employeeProfile->id,
            'work_date' => $date,
            'check_in_at' => "{$date} 08:00:00",
            'check_out_at' => "{$date} 16:00:00",
            'status' => 'present',
            'source' => 'clock',
        ]);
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

    private function recordColumns(): array
    {
        return [['work_date'], ['employee'], ['status', false], ['check_in_at', false], ['check_out_at', false], ['break_minutes', false, false], ['worked_minutes', false, false], ['late_minutes', false], ['schedule', false, false], ['source', false], ['actions', false, false]];
    }

    // ---------------------------------------------------------------- attendance records

    public function test_the_records_endpoint_is_protected_and_matches_the_list_page(): void
    {
        $url = '/attendance/data?'.$this->tableQuery($this->recordColumns(), extra: ['month' => '2026-10']);

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();

        $this->recordFor($this->alice, '2026-10-14');
        $this->recordFor($this->alice, '2026-10-15');
        $this->recordFor($this->bob, '2026-10-15');

        foreach ([$this->alice, $this->manager, $this->everyone] as $viewer) {
            $listed = $this->actingAs($viewer)->get('/attendance?month=2026-10')->assertOk()->viewData('page')['props']['records']['total'];
            $this->actingAs($viewer)->getJson($url)->assertOk()->assertJsonPath('recordsTotal', $listed);
        }
    }

    /**
     * The server default order must only name real columns: MySQL rejects an unknown one with SQLSTATE[42S22],
     * while SQLite reads the quoted name as a literal and hides the bug from this suite.
     */
    public function test_the_default_order_names_existing_columns_and_puts_the_newest_day_first(): void
    {
        $sql = app(AttendanceTableQuery::class)->baseQuery($this->alice)->toSql();
        $this->assertMatchesRegularExpression('/order by "work_date" desc, "id" desc$/', $sql);

        preg_match('/order by (.+)$/', $sql, $matches);
        $this->assertNotEmpty($matches, 'The attendance base query must carry a default order.');

        foreach (explode(',', $matches[1]) as $term) {
            $name = str_replace('"', '', explode(' ', trim($term))[0]);
            $parts = explode('.', $name);
            $column = end($parts);

            $this->assertTrue(
                Schema::hasColumn('attendance_records', $column),
                "Unknown column [{$column}] in the default order; MySQL fails on it with SQLSTATE[42S22]."
            );
        }

        $this->recordFor($this->alice, '2026-10-14');
        $this->recordFor($this->alice, '2026-10-15');

        $days = $this->actingAs($this->everyone)
            ->getJson('/attendance/data?'.$this->tableQuery($this->recordColumns(), extra: ['month' => '2026-10']))
            ->assertOk()
            ->json('data');

        $this->assertSame(['15 Oct', '14 Oct'], array_map(fn (array $row): string => trim(strip_tags($row['work_date'])), $days));
    }

    public function test_records_search_filters_sorting_times_and_allow_list(): void
    {
        $this->alice->employeeProfile->update(['full_name' => 'Zed Unique']);
        $this->recordFor($this->alice, '2026-10-14', ['status' => 'late', 'late_minutes' => 20]);
        $this->recordFor($this->bob, '2026-10-15');

        $get = fn (array $extra = [], string $search = '') => $this->actingAs($this->everyone)
            ->getJson('/attendance/data?'.$this->tableQuery($this->recordColumns(), search: $search, extra: array_replace(['month' => '2026-10'], $extra)))->assertOk();

        $this->assertCount(2, $get()->json('data'));
        $this->assertCount(1, $get(search: 'zed')->json('data'));
        $this->assertCount(1, $get(search: $this->bob->employeeProfile->employee_number)->json('data'));
        $this->assertCount(1, $get(['status' => 'late'])->json('data'));
        $this->assertCount(1, $get(['date' => '2026-10-15'])->json('data'));
        $this->assertCount(0, $get(['date' => '2026-10-17'])->json('data'));
        $this->assertCount(0, $get(['month' => '2026-09'])->json('data'));

        foreach ($this->recordColumns() as $index => $column) {
            if (($column[2] ?? true) === false) {
                continue;
            }

            foreach (['asc', 'desc'] as $dir) {
                $this->actingAs($this->everyone)
                    ->getJson('/attendance/data?'.$this->tableQuery($this->recordColumns(), orderColumn: $index, dir: $dir, extra: ['month' => '2026-10']))
                    ->assertOk();
            }
        }

        $row = $get(search: 'zed')->json('data.0');
        $this->assertEqualsCanonicalizing(['work_date', 'employee', 'status', 'check_in_at', 'check_out_at', 'break_minutes', 'worked_minutes', 'late_minutes', 'schedule', 'source', 'actions'], array_keys($row));
        $this->assertStringContainsString('data-local-time', $row['check_in_at']); // shown in the viewer's own timezone by the browser
        $this->assertSame('20 min', $row['late_minutes']);
    }

    public function test_correction_links_follow_the_viewers_permissions(): void
    {
        $this->recordFor($this->alice, '2026-10-15');

        $viewOnly = $this->actingAs($this->everyone)
            ->getJson('/attendance/data?'.$this->tableQuery($this->recordColumns(), extra: ['month' => '2026-10']))->assertOk()->getContent();

        $this->assertStringNotContainsString('/edit', $viewOnly);
    }
}
