<?php

namespace Tests\Feature;

use App\Authorization\DataScope;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class YajraWorkTablesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    /**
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

    private function taskColumns(): array
    {
        return [['task_number'], ['title'], ['project', false], ['assignee', false], ['status', false], ['priority', false], ['due_date', false], ['progress', false, false], ['actions', false, false]];
    }

    private function ticketColumns(): array
    {
        return [['ticket_number'], ['title'], ['type', false], ['project', false], ['owner', false], ['status', false], ['priority', false], ['actions', false, false]];
    }

    private function projectColumns(): array
    {
        return [['project_number'], ['name'], ['unit', false], ['owner', false], ['lead', false], ['status', false], ['priority', false], ['progress', false, false], ['planned_end_date', false], ['actions', false, false]];
    }

    /** Every sortable column sorts, both directions, without an error. */
    private function assertEverySortableColumnWorks(string $url, array $columns, User $viewer): void
    {
        foreach ($columns as $index => $column) {
            if (($column[2] ?? true) === false) {
                continue;
            }

            foreach (['asc', 'desc'] as $dir) {
                $this->actingAs($viewer)->getJson($url.'?'.$this->tableQuery($columns, orderColumn: $index, dir: $dir))
                    ->assertOk();
            }
        }
    }

    /**
     * The table must show exactly the records the list page shows each kind of viewer.
     *
     * @param  list<User>  $viewers
     */
    private function assertSameVisibilityAsListPage(string $pageUrl, string $dataUrl, string $prop, string $numberKey, array $columns, array $viewers): void
    {
        foreach ($viewers as $viewer) {
            $page = $this->actingAs($viewer)->get($pageUrl)->assertOk()->viewData('page')['props'][$prop];
            $data = $this->actingAs($viewer)->getJson($dataUrl.'?'.$this->tableQuery($columns))->assertOk();

            $data->assertJsonPath('recordsTotal', $page['total']);
            $html = implode(' ', array_column($data->json('data'), $numberKey));

            foreach ($page['data'] as $row) {
                $this->assertStringContainsString($row[$numberKey], $html);
            }
        }
    }

    // ---------------------------------------------------------------- tasks

    public function test_the_tasks_endpoint_is_protected_and_matches_the_list_page(): void
    {
        $url = '/tasks/data?'.$this->tableQuery($this->taskColumns());

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();

        $own = $this->userWithPermissions(['tasks.view'], DataScope::Own);
        Task::factory()->count(2)->create(['assignee_user_id' => $own->id]);
        Task::factory()->count(3)->create();

        $this->assertSameVisibilityAsListPage('/tasks', '/tasks/data', 'tasks', 'task_number', $this->taskColumns(), [
            $this->userWithPermissions(['tasks.view'], DataScope::All),
            $own,
        ]);
    }

    public function test_tasks_search_filters_sorting_and_allow_list(): void
    {
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::All);
        Task::factory()->create(['title' => 'Quarterly audit', 'priority' => 'high', 'assignee_user_id' => $viewer->id]);
        Task::factory()->count(2)->create();

        $get = fn (array $extra = [], string $search = '') => $this->actingAs($viewer)
            ->getJson('/tasks/data?'.$this->tableQuery($this->taskColumns(), search: $search, extra: $extra))->assertOk();

        $this->assertCount(1, $get(search: 'quarterly')->json('data'));
        $this->assertCount(1, $get(['priority' => 'high'])->json('data'));
        $this->assertCount(1, $get(['mine' => '1'])->json('data'));
        $this->assertCount(0, $get(['status' => 'no-such-status'])->json('data'));

        $this->assertEverySortableColumnWorks('/tasks/data', $this->taskColumns(), $viewer);

        $row = $get(search: 'quarterly')->json('data.0');
        $this->assertEqualsCanonicalizing(['task_number', 'title', 'project', 'assignee', 'status', 'priority', 'due_date', 'progress', 'actions'], array_keys($row));
    }

    public function test_tasks_table_orders_subtasks_under_parent_and_renders_subtask_hierarchy(): void
    {
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $parentA = Task::factory()->create(['title' => 'Parent Task A']);
        $subtaskA1 = Task::factory()->create(['title' => 'Subtask A1', 'parent_task_id' => $parentA->id]);
        $subtaskA1_1 = Task::factory()->create(['title' => 'Subtask A1.1 Deep', 'parent_task_id' => $subtaskA1->id]);
        $subtaskA2 = Task::factory()->create(['title' => 'Subtask A2', 'parent_task_id' => $parentA->id]);

        $parentB = Task::factory()->create(['title' => 'Parent Task B']);

        $res = $this->actingAs($viewer)
            ->getJson('/tasks/data?'.$this->tableQuery($this->taskColumns()))
            ->assertOk();

        $rows = $res->json('data');
        $titlesHtml = array_column($rows, 'title');

        // Verify parent A appears before its subtasks
        $parentAIndex = null;
        $subA1Index = null;
        $subA1_1Index = null;
        $subA2Index = null;

        foreach ($titlesHtml as $i => $html) {
            if (str_contains($html, 'Parent Task A')) {
                $parentAIndex = $i;
            } elseif (str_contains($html, 'Subtask A1.1 Deep')) {
                $subA1_1Index = $i;
            } elseif (str_contains($html, 'Subtask A1')) {
                $subA1Index = $i;
            } elseif (str_contains($html, 'Subtask A2')) {
                $subA2Index = $i;
            }
        }

        $this->assertNotNull($parentAIndex);
        $this->assertNotNull($subA1Index);
        $this->assertNotNull($subA1_1Index);
        $this->assertNotNull($subA2Index);

        // Subtasks must come directly in hierarchical order: Parent A -> Subtask A1 -> Sub-subtask A1.1
        $this->assertGreaterThan($parentAIndex, $subA1Index);
        $this->assertGreaterThan($subA1Index, $subA1_1Index);

        // Subtask rendering includes indentation, tree branch connector, badge, and parent link
        $this->assertStringContainsString('Subtask', $titlesHtml[$subA1Index]);
        $this->assertStringContainsString('└─', $titlesHtml[$subA1Index]);
        $this->assertStringContainsString('border-l-2', $titlesHtml[$subA1Index]);
        $this->assertStringContainsString('part of', $titlesHtml[$subA1Index]);
        $this->assertStringContainsString((string) $parentA->task_number, $titlesHtml[$subA1Index]);

        // Sub-subtask (nested) includes deeper indentation, Sub-subtask badge, and lineage to both parent and root
        $this->assertStringContainsString('Sub-subtask', $titlesHtml[$subA1_1Index]);
        $this->assertStringContainsString('ml-7', $titlesHtml[$subA1_1Index]);
        $this->assertStringContainsString((string) $subtaskA1->task_number, $titlesHtml[$subA1_1Index]);
        $this->assertStringContainsString((string) $parentA->task_number, $titlesHtml[$subA1_1Index]);

        // Parent task includes subtasks summary badge
        $this->assertStringContainsString('0/2 subtasks', $titlesHtml[$parentAIndex]);
    }

    // ---------------------------------------------------------------- tickets

    public function test_the_tickets_endpoint_is_protected_and_matches_the_list_page(): void
    {
        $url = '/tickets/data?'.$this->tableQuery($this->ticketColumns());

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();

        $own = $this->userWithPermissions(['tickets.view'], DataScope::Own);
        Ticket::factory()->count(2)->create(['owner_user_id' => $own->id]);
        Ticket::factory()->count(3)->create();

        $this->assertSameVisibilityAsListPage('/tickets', '/tickets/data', 'tickets', 'ticket_number', $this->ticketColumns(), [
            $this->userWithPermissions(['tickets.view'], DataScope::All),
            $own,
        ]);
    }

    public function test_tickets_search_filters_sorting_and_allow_list(): void
    {
        $viewer = $this->userWithPermissions(['tickets.view'], DataScope::All);
        Ticket::factory()->create(['title' => 'Printer on fire', 'priority' => 'critical', 'owner_user_id' => $viewer->id]);
        Ticket::factory()->count(2)->create();

        $get = fn (array $extra = [], string $search = '') => $this->actingAs($viewer)
            ->getJson('/tickets/data?'.$this->tableQuery($this->ticketColumns(), search: $search, extra: $extra))->assertOk();

        $this->assertCount(1, $get(search: 'printer')->json('data'));
        $this->assertCount(1, $get(['priority' => 'critical'])->json('data'));
        $this->assertCount(1, $get(['mine' => '1'])->json('data'));
        $this->assertCount(0, $get(['severity' => 'no-such-severity'])->json('data'));

        $this->assertEverySortableColumnWorks('/tickets/data', $this->ticketColumns(), $viewer);

        $row = $get(search: 'printer')->json('data.0');
        $this->assertEqualsCanonicalizing([
            'ticket_number', 'title', 'reporter', 'category', 'type', 'project', 'owner', 'status', 'priority', 'created_at', 'actions',
            'field_territory', 'field_route', 'field_outlet_name',
        ], array_keys($row));
    }

    // ---------------------------------------------------------------- projects

    public function test_the_projects_endpoint_is_protected_and_matches_the_list_page(): void
    {
        $url = '/projects/data?'.$this->tableQuery($this->projectColumns());

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();

        $own = $this->userWithPermissions(['projects.view'], DataScope::Own);
        Project::factory()->count(2)->create(['owner_user_id' => $own->id]);
        Project::factory()->count(2)->create();
        Project::factory()->restricted()->create();

        $this->assertSameVisibilityAsListPage('/projects', '/projects/data', 'projects', 'project_number', $this->projectColumns(), [
            $this->userWithPermissions(['projects.view'], DataScope::All),
            $own,
        ]);
    }

    public function test_projects_search_filters_sorting_and_allow_list(): void
    {
        $viewer = $this->userWithPermissions(['projects.view'], DataScope::All);
        Project::factory()->create(['name' => 'Website relaunch', 'priority' => 'high', 'owner_user_id' => $viewer->id]);
        Project::factory()->count(2)->create();

        $get = fn (array $extra = [], string $search = '') => $this->actingAs($viewer)
            ->getJson('/projects/data?'.$this->tableQuery($this->projectColumns(), search: $search, extra: $extra))->assertOk();

        $this->assertCount(1, $get(search: 'relaunch')->json('data'));
        $this->assertCount(1, $get(['priority' => 'high'])->json('data'));
        $this->assertCount(1, $get(['mine' => '1'])->json('data'));

        // Archived rows are hidden unless the viewer may see them (no projects.archive here).
        $this->assertSame($get()->json('recordsTotal'), $get(['archived' => '1'])->json('recordsTotal'));

        $this->assertEverySortableColumnWorks('/projects/data', $this->projectColumns(), $viewer);

        $row = $get(search: 'relaunch')->json('data.0');
        $this->assertEqualsCanonicalizing(['project_number', 'name', 'unit', 'owner', 'lead', 'status', 'priority', 'progress', 'planned_end_date', 'actions'], array_keys($row));
    }
}
