<?php

namespace Tests\Feature\Dashboard;

use App\Authorization\DataScope;
use App\Enums\MovementType;
use App\Enums\Procurement\PurchaseOrderStatus;
use App\Enums\Procurement\RequisitionPriority;
use App\Enums\Procurement\RequisitionStatus;
use App\Events\DashboardInvalidated;
use App\Models\DashboardLayout;
use App\Models\EmployeeProfile;
use App\Models\FinanceVendor;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStockMovement;
use App\Models\InventoryWarehouse;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\OrganizationalMembership;
use App\Models\OrganizationalUnit;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Dashboard\DashboardContext;
use App\Services\Dashboard\DashboardRealtime;
use App\Services\Dashboard\MetricRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function task(array $overrides = []): Task
    {
        return Task::factory()->create($overrides);
    }

    private function metric(array $page, string $key): ?int
    {
        return collect($page['metrics'])->firstWhere('key', $key)['value'] ?? null;
    }

    private function dashboardOf(User $user, string $query = ''): array
    {
        return $this->actingAs($user)->get('/dashboard'.$query)->assertOk()->viewData('page')['props']['dashboard'];
    }

    /** @param  list<string>  $widgets */
    private function useWidgets(User $user, array $widgets): void
    {
        DashboardLayout::query()->create([
            'owner_type' => DashboardLayout::USER,
            'user_id' => $user->getKey(),
            'widgets' => $widgets,
            'preferences' => [],
            'updated_by' => $user->getKey(),
        ]);
    }

    public function test_a_user_without_module_permissions_gets_an_empty_but_working_dashboard(): void
    {
        $user = $this->userWithPermissions([]);

        $dashboard = $this->dashboardOf($user);

        $this->assertSame([], $dashboard['metrics']);
        $this->assertArrayHasKey('panel.notifications', $dashboard['panels']);
        $this->assertArrayNotHasKey('panel.my_work', $dashboard['panels']);
    }

    public function test_task_metrics_follow_the_viewers_data_scope(): void
    {
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::Own);
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $this->task(['assignee_user_id' => $viewer->id]);
        $this->task();
        $this->task();

        $this->assertSame(1, $this->metric($this->dashboardOf($viewer), 'tasks.active'));
        $this->assertSame(3, $this->metric($this->dashboardOf($admin), 'tasks.active'));
    }

    public function test_metrics_for_modules_the_viewer_cannot_open_are_not_returned(): void
    {
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $this->task();

        $keys = collect($this->dashboardOf($viewer)['metrics'])->pluck('key');

        $this->assertTrue($keys->contains('tasks.active'));
        $this->assertFalse($keys->contains('tickets.open'));
        $this->assertFalse($keys->contains('projects.active'));
    }

    public function test_overdue_and_blocked_counts_match_the_task_list_they_link_to(): void
    {
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $this->task(['due_date' => now()->subDays(3)->toDateString()]);
        $this->task(['due_date' => now()->subDay()->toDateString()]);
        $this->task(['due_date' => now()->subDay()->toDateString(), 'status' => 'completed']);
        $this->task(['status' => 'blocked']);
        $this->task();

        $dashboard = $this->dashboardOf($admin);

        foreach (['tasks.overdue' => 2, 'tasks.blocked' => 1, 'tasks.active' => 4, 'tasks.completed' => 1] as $key => $expected) {
            $metric = collect($dashboard['metrics'])->firstWhere('key', $key);
            $this->assertSame($expected, $metric['value'], $key);

            // The card's link opens the same records the card counted.
            $query = parse_url($metric['href'], PHP_URL_QUERY);
            $rows = $this->actingAs($admin)->getJson('/tasks/data?draw=1&start=0&length=50&'.$query)->assertOk()->json('recordsTotal');
            $this->assertSame($expected, $rows, "{$key} drill-down row count");
        }
    }

    public function test_critical_ticket_count_matches_the_ticket_list(): void
    {
        $admin = $this->userWithPermissions(['tickets.view'], DataScope::All);

        Ticket::factory()->create(['severity' => 'critical']);
        Ticket::factory()->create(['severity' => 'critical', 'status' => 'closed']);
        Ticket::factory()->create(['severity' => 'low']);

        $metric = collect($this->dashboardOf($admin)['metrics'])->firstWhere('key', 'tickets.critical');
        $this->assertSame(1, $metric['value']);

        $rows = $this->actingAs($admin)->getJson('/tickets/data?draw=1&start=0&length=50&'.parse_url($metric['href'], PHP_URL_QUERY))->assertOk()->json('recordsTotal');
        $this->assertSame(1, $rows);
    }

    public function test_only_mine_ticket_metric_includes_review_assignments_and_project_memberships(): void
    {
        $viewer = $this->userWithPermissions(['tickets.view'], DataScope::All);
        $project = Project::factory()->create();
        $project->members()->create(['user_id' => $viewer->id]);
        $other = User::factory()->create();

        Ticket::factory()->create([
            'project_id' => $project->id,
            'owner_user_id' => $other->id,
            'reporter_user_id' => $other->id,
        ]);
        Ticket::factory()->create([
            'owner_user_id' => $other->id,
            'reporter_user_id' => $other->id,
            'reviewer_user_id' => $viewer->id,
        ]);
        Ticket::factory()->create([
            'owner_user_id' => $other->id,
            'reporter_user_id' => $other->id,
        ]);

        $dashboard = $this->dashboardOf($viewer, '?scope=mine');
        $metric = collect($dashboard['metrics'])->firstWhere('key', 'tickets.open');

        $this->assertSame(2, $metric['value']);
        $this->assertStringContainsString('mine=1', $metric['href']);
    }

    public function test_unit_filter_narrows_the_counts_and_is_carried_into_the_drill_down(): void
    {
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $unit = OrganizationalUnit::factory()->create();

        $this->task(['organizational_unit_id' => $unit->id]);
        $this->task();

        $dashboard = $this->dashboardOf($admin, "?unit={$unit->id}");
        $metric = collect($dashboard['metrics'])->firstWhere('key', 'tasks.active');

        $this->assertSame(1, $metric['value']);
        $this->assertStringContainsString("unit={$unit->id}", $metric['href']);
    }

    public function test_created_date_range_filters_metrics_and_is_carried_into_the_drill_down(): void
    {
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $outsideBefore = $this->task();
        $inside = $this->task();
        $insideCompleted = $this->task(['status' => 'completed']);
        $outsideAfter = $this->task();
        $outsideBefore->forceFill(['created_at' => '2025-01-09 12:00:00'])->save();
        $inside->forceFill(['created_at' => '2025-01-10 12:00:00'])->save();
        $insideCompleted->forceFill(['created_at' => '2025-01-10 14:00:00'])->save();
        $outsideAfter->forceFill(['created_at' => '2025-01-20 12:00:00'])->save();

        $page = $this->actingAs($admin)
            ->get('/dashboard?created_from=2025-01-10&created_to=2025-01-10')
            ->assertOk()
            ->viewData('page')['props'];
        $metric = collect($page['dashboard']['metrics'])->firstWhere('key', 'tasks.active');
        $completed = collect($page['dashboard']['metrics'])->firstWhere('key', 'tasks.completed');

        $this->assertSame(1, $metric['value']);
        $this->assertSame(1, $completed['value']);
        $this->assertStringContainsString('created_from=2025-01-10', $metric['href']);
        $this->assertStringContainsString('created_to=2025-01-10', $metric['href']);
        $this->assertSame('2025-01-10', $page['filters']['created_from']);
        $this->assertSame('2025-01-10', $page['filters']['created_to']);
    }

    public function test_dashboard_defaults_to_the_current_month_and_can_be_cleared_to_all_time(): void
    {
        $this->travelTo('2026-12-08 10:00:00');
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $novemberTask = $this->task();
        $decemberTask = $this->task();
        $novemberTask->forceFill(['created_at' => '2026-11-30 15:00:00'])->save();
        $decemberTask->forceFill(['created_at' => '2026-12-05 10:00:00'])->save();

        $defaultPage = $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame('2026-12-01', $defaultPage['filters']['created_from']);
        $this->assertSame('2026-12-31', $defaultPage['filters']['created_to']);
        $this->assertSame(1, collect($defaultPage['dashboard']['metrics'])->firstWhere('key', 'tasks.active')['value']);

        $clearedPage = $this->actingAs($admin)
            ->get('/dashboard?created_from=&created_to=')
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertNull($clearedPage['filters']['created_from']);
        $this->assertNull($clearedPage['filters']['created_to']);
        $this->assertSame(2, collect($clearedPage['dashboard']['metrics'])->firstWhere('key', 'tasks.active')['value']);
    }

    public function test_featured_cards_include_a_weekly_creation_trend_and_previous_week_change(): void
    {
        $this->travelTo('2026-12-04 12:00:00');
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $this->task()->forceFill(['created_at' => '2026-10-12 09:00:00'])->save();
        $this->task()->forceFill(['created_at' => '2026-11-23 09:00:00'])->save();
        $this->task()->forceFill(['created_at' => '2026-11-23 15:00:00'])->save();
        $this->task()->forceFill(['created_at' => '2026-11-30 09:00:00'])->save();
        $this->task()->forceFill(['created_at' => '2026-12-01 09:00:00'])->save();
        $this->task()->forceFill(['created_at' => '2026-11-30 10:00:00'])->save();
        $this->task()->forceFill(['created_at' => '2026-12-02 10:00:00'])->save();
        $this->task()->forceFill(['created_at' => '2026-09-15 10:00:00'])->save();

        $metric = collect($this->dashboardOf($admin, '?created_from=&created_to=')['metrics'])->firstWhere('key', 'tasks.active');

        $this->assertSame(8, $metric['value']);
        $this->assertSame(8, $metric['trend']['window']);
        $this->assertSame('week', $metric['trend']['period']);
        $this->assertCount(8, $metric['trend']['labels']);
        $this->assertSame([1, 0, 0, 0, 0, 0, 2, 4], $metric['trend']['points']);
        $this->assertSame(100.0, $metric['trend']['change']);
    }

    public function test_card_trends_follow_the_viewers_data_scope(): void
    {
        $this->travelTo('2026-12-04 12:00:00');
        $viewer = $this->userWithPermissions(['tasks.view'], DataScope::Own);
        $other = User::factory()->create();

        $this->task(['assignee_user_id' => $viewer->id])->forceFill(['created_at' => '2026-11-30 09:00:00'])->save();
        $this->task(['assignee_user_id' => $other->id])->forceFill(['created_at' => '2026-11-30 10:00:00'])->save();
        $this->task(['assignee_user_id' => $other->id])->forceFill(['created_at' => '2026-12-01 10:00:00'])->save();

        $metric = collect($this->dashboardOf($viewer, '?created_from=&created_to=')['metrics'])->firstWhere('key', 'tasks.active');

        $this->assertSame(1, $metric['value']);
        $this->assertSame(1, array_sum($metric['trend']['points']));
    }

    public function test_card_trends_respect_the_created_date_filter(): void
    {
        $this->travelTo('2026-12-04 12:00:00');
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $inside = $this->task();
        $lastWeek = $this->task();
        $monthOld = $this->task();
        $inside->forceFill(['created_at' => '2026-12-02 10:00:00'])->save();
        $lastWeek->forceFill(['created_at' => '2026-11-30 10:00:00'])->save();
        $monthOld->forceFill(['created_at' => '2026-10-15 10:00:00'])->save();

        $metric = collect($this->dashboardOf($admin, '?created_from=2026-12-01&created_to=2026-12-04')['metrics'])->firstWhere('key', 'tasks.active');

        $this->assertSame(1, $metric['value']);
        $this->assertSame([0, 0, 0, 0, 0, 0, 0, 1], $metric['trend']['points']);
        $this->assertNull($metric['trend']['change']);
    }

    public function test_only_featured_cards_carry_a_trend(): void
    {
        config(['dashboard.featured_metric_count' => 1]);
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $metrics = $this->dashboardOf($admin)['metrics'];

        $this->assertArrayHasKey('trend', $metrics[0]);
        $this->assertNull($metrics[0]['trend']['change']);
        $this->assertSame([0, 0, 0, 0, 0, 0, 0, 0], $metrics[0]['trend']['points']);
        $this->assertArrayNotHasKey('trend', $metrics[1]);
    }

    public function test_procurement_panels_follow_the_created_date_filter(): void
    {
        $this->travelTo('2026-12-04 12:00:00');
        $user = $this->userWithPermissions([
            'procurement_requisitions.view',
            'procurement_orders.view',
        ], DataScope::All);
        $this->useWidgets($user, [
            'panel.procurement_by_status',
            'panel.procurement_orders_by_status',
            'panel.procurement_pipeline',
            'panel.procurement_this_month',
        ]);

        $oldRequisition = ProcurementRequisition::query()->create([
            'requisition_number' => 'PR-OLD-001',
            'title' => 'Old requisition',
            'requested_by_user_id' => $user->getKey(),
            'currency' => 'ETB',
            'estimated_total' => 1000,
            'status' => RequisitionStatus::Approved,
        ]);
        $oldRequisition->forceFill(['created_at' => '2026-11-10 09:00:00'])->save();

        $recentRequisition = ProcurementRequisition::query()->create([
            'requisition_number' => 'PR-NEW-001',
            'title' => 'Recent requisition',
            'requested_by_user_id' => $user->getKey(),
            'currency' => 'ETB',
            'estimated_total' => 250,
            'status' => RequisitionStatus::Approved,
        ]);
        $recentRequisition->forceFill(['created_at' => '2026-12-02 09:00:00'])->save();

        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-DASH-001',
            'name' => 'Dashboard Vendor',
            'currency' => 'ETB',
            'payment_terms_days' => 30,
            'is_active' => true,
        ]);

        $oldOrder = ProcurementOrder::query()->create([
            'po_number' => 'PO-OLD-001',
            'vendor_id' => $vendor->getKey(),
            'order_date' => '2026-11-10',
            'currency' => 'ETB',
            'total' => 800,
            'status' => PurchaseOrderStatus::Issued,
            'created_by' => $user->getKey(),
        ]);
        $oldOrder->forceFill(['created_at' => '2026-11-10 09:00:00'])->save();

        $recentOrder = ProcurementOrder::query()->create([
            'po_number' => 'PO-NEW-001',
            'vendor_id' => $vendor->getKey(),
            'order_date' => '2026-12-02',
            'currency' => 'ETB',
            'total' => 400,
            'status' => PurchaseOrderStatus::Issued,
            'created_by' => $user->getKey(),
        ]);
        $recentOrder->forceFill(['created_at' => '2026-12-02 09:00:00'])->save();

        $unfiltered = $this->dashboardOf($user, '?created_from=&created_to=')['panels'];
        $filtered = $this->dashboardOf($user, '?created_from=2026-12-01&created_to=2026-12-04')['panels'];

        $this->assertSame(2, collect($unfiltered['panel.procurement_by_status'])->firstWhere('key', RequisitionStatus::Approved->value)['value']);
        $this->assertSame(1, collect($filtered['panel.procurement_by_status'])->firstWhere('key', RequisitionStatus::Approved->value)['value']);

        $this->assertSame(2, collect($unfiltered['panel.procurement_orders_by_status'])->firstWhere('key', PurchaseOrderStatus::Issued->value)['value']);
        $this->assertSame(1, collect($filtered['panel.procurement_orders_by_status'])->firstWhere('key', PurchaseOrderStatus::Issued->value)['value']);

        $this->assertSame(2, collect($unfiltered['panel.procurement_pipeline']['stages'])->sum('count'));
        $this->assertSame(1, collect($filtered['panel.procurement_pipeline']['stages'])->sum('count'));
        $this->assertSame('250.00', $filtered['panel.procurement_pipeline']['requisition_cost']);

        // The procurement orders chart defaults to the current month but follows an explicit range.
        $this->assertSame('This month procurement', $unfiltered['panel.procurement_this_month']['title']);
        $this->assertSame('400.00', $unfiltered['panel.procurement_this_month']['month_total']);
        $this->assertCount(31, $unfiltered['panel.procurement_this_month']['days']);

        $november = $this->dashboardOf($user, '?created_from=2026-11-01&created_to=2026-11-30')['panels']['panel.procurement_this_month'];
        $this->assertSame('Procurement orders by day', $november['title']);
        $this->assertSame('Selected period', $november['period_label']);
        $this->assertSame('800.00', $november['month_total']);
        $this->assertSame(1, $november['month_orders']);
        $this->assertCount(30, $november['days']);
    }

    public function test_inventory_panels_and_stock_movement_follow_the_created_date_filter(): void
    {
        $this->travelTo('2026-12-04 12:00:00');
        $user = $this->userWithPermissions(['inventory.items_view'], DataScope::All);
        $this->useWidgets($user, [
            'panel.inventory_by_category',
            'panel.inventory_by_status',
            'panel.stock_health',
            'panel.stock_movement',
        ]);

        $category = InventoryCategory::query()->create([
            'name' => 'Office supplies',
            'code' => 'OFFC',
            'track_individually' => false,
        ]);
        $warehouse = InventoryWarehouse::query()->create([
            'code' => 'WH1',
            'name' => 'Main warehouse',
            'location' => 'Head office',
        ]);

        $oldItem = InventoryItem::query()->create([
            'name' => 'Old paper',
            'category_id' => $category->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'unit' => 'ream',
            'quantity' => 5,
        ]);
        $oldItem->forceFill(['created_at' => '2026-11-10 09:00:00'])->save();

        $recentItem = InventoryItem::query()->create([
            'name' => 'Recent paper',
            'category_id' => $category->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'unit' => 'ream',
            'quantity' => 2,
        ]);
        $recentItem->forceFill(['created_at' => '2026-12-02 09:00:00'])->save();

        InventoryStockMovement::query()->create([
            'movement_no' => 'MV-OLD-001',
            'item_id' => $oldItem->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'type' => MovementType::Receipt,
            'quantity' => 5,
            'balance_after' => 5,
            'moved_at' => '2026-11-10 09:00:00',
        ]);
        InventoryStockMovement::query()->create([
            'movement_no' => 'MV-NEW-001',
            'item_id' => $recentItem->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'type' => MovementType::Receipt,
            'quantity' => 2,
            'balance_after' => 2,
            'moved_at' => '2026-12-02 09:00:00',
        ]);

        $unfiltered = $this->dashboardOf($user, '?created_from=&created_to=')['panels'];
        $filtered = $this->dashboardOf($user, '?created_from=2026-12-01&created_to=2026-12-04')['panels'];

        $this->assertSame(7, collect($unfiltered['panel.inventory_by_category'])->firstWhere('key', 'category_'.$category->getKey())['value']);
        $this->assertSame(2, collect($filtered['panel.inventory_by_category'])->firstWhere('key', 'category_'.$category->getKey())['value']);

        $this->assertSame(2, collect($unfiltered['panel.inventory_by_status'])->firstWhere('key', 'available')['value']);
        $this->assertSame(1, collect($filtered['panel.inventory_by_status'])->firstWhere('key', 'available')['value']);

        $this->assertSame(2, $unfiltered['panel.stock_health']['total']);
        $this->assertSame(1, $filtered['panel.stock_health']['total']);

        $this->assertCount(4, $filtered['panel.stock_movement']['days']);
        $this->assertSame(2.0, array_sum(array_column($filtered['panel.stock_movement']['days'], 'in')));
    }

    public function test_created_date_range_rejects_an_end_date_before_the_start_date(): void
    {
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $this->actingAs($admin)
            ->get('/dashboard?created_from=2025-01-11&created_to=2025-01-10')
            ->assertSessionHasErrors('created_to');
    }

    public function test_every_registered_metric_has_a_permission_and_a_drill_path(): void
    {
        foreach (app(MetricRegistry::class)->all() as $metric) {
            $this->assertNotSame('', $metric->permission, $metric->key);
            $this->assertStringStartsWith('/', $metric->path, $metric->key);
            $this->assertIsInt($metric->count(new DashboardContext($this->userWithPermissions([$metric->permission]))), $metric->key);
        }
    }

    public function test_crm_metrics_need_crm_permission_and_match_the_lead_list(): void
    {
        $withoutCrm = $this->userWithPermissions(['tasks.view']);
        $this->assertNull($this->metric($this->dashboardOf($withoutCrm), 'crm.new_leads'));

        $crm = $this->userWithPermissions(['crm_leads.view'], DataScope::All);
        Lead::factory()->count(2)->create(['status' => 'new']);
        Lead::factory()->create(['status' => 'qualified']);

        $metric = collect($this->dashboardOf($crm)['metrics'])->firstWhere('key', 'crm.new_leads');
        $this->assertSame(2, $metric['value']);
        $this->assertStringNotContainsString('unit=', $metric['href']);

        $rows = $this->actingAs($crm)->getJson('/crm/leads/data?draw=1&start=0&length=50&'.parse_url($metric['href'], PHP_URL_QUERY))->assertOk()->json('recordsTotal');
        $this->assertSame(2, $rows);
    }

    public function test_open_opportunity_metric_excludes_deals_with_won_or_lost_timestamps(): void
    {
        $user = $this->userWithPermissions(['crm_opportunities.view'], DataScope::All);

        Opportunity::factory()->create([
            'owner_id' => $user->id,
            'opportunity_status' => 'open',
            'won_at' => null,
            'lost_at' => null,
        ]);
        Opportunity::factory()->create([
            'owner_id' => $user->id,
            'opportunity_status' => 'open',
            'won_at' => now(),
            'lost_at' => null,
        ]);
        Opportunity::factory()->create([
            'owner_id' => $user->id,
            'opportunity_status' => 'open',
            'won_at' => null,
            'lost_at' => now(),
        ]);

        $metric = collect($this->dashboardOf($user)['metrics'])->firstWhere('key', 'crm.opportunities_open');

        $this->assertSame(1, $metric['value']);
        $this->assertStringContainsString('status=open', $metric['href']);
    }

    public function test_layout_saving_requires_the_configure_permission(): void
    {
        $plain = $this->userWithPermissions(['tasks.view']);

        $this->actingAs($plain)->put('/dashboard/layout', ['widgets' => ['tasks.active']])->assertForbidden();
        $this->assertSame(0, DashboardLayout::query()->count());
    }

    public function test_a_saved_layout_never_stores_or_shows_widgets_the_user_may_not_see(): void
    {
        $user = $this->userWithPermissions(['dashboard.configure', 'tasks.view']);
        $this->task();

        $this->actingAs($user)->put('/dashboard/layout', [
            'widgets' => ['tasks.overdue', 'tickets.critical', 'projects.active', 'panel.chart_tickets', 'not.a.widget', 'tasks.active'],
        ])->assertRedirect();

        $this->assertSame(['tasks.overdue', 'tasks.active'], DashboardLayout::query()->firstOrFail()->widgets);

        // A forged row written straight to the table is still filtered when it is read back.
        DashboardLayout::query()->update(['widgets' => ['tickets.critical', 'tasks.active']]);
        $page = $this->actingAs($user)->get('/dashboard')->assertOk()->viewData('page')['props'];

        $this->assertSame(['tasks.active'], $page['layout']['widgets']);
        $this->assertSame(['tasks.active'], collect($page['dashboard']['metrics'])->pluck('key')->all());
    }

    public function test_dashboard_display_settings_and_default_widget_order_are_configurable(): void
    {
        config([
            'dashboard.featured_metric_count' => 1,
            'dashboard.list_limit' => 3,
            'dashboard.on_time_warning_threshold' => 75,
            'dashboard.default_widget_order' => ['tasks.completed', 'tasks.active'],
        ]);
        $user = $this->userWithPermissions(['tasks.view'], DataScope::All);

        $props = $this->actingAs($user)->get('/dashboard')->assertOk()->viewData('page')['props'];

        $this->assertSame(['tasks.completed', 'tasks.active'], $props['layout']['widgets']);
        $this->assertSame([
            'featured_metric_count' => 1,
            'list_limit' => 3,
            'on_time_warning_threshold' => 75,
        ], $props['settings']);
        $this->assertSame(['tasks.completed', 'tasks.active'], collect($props['dashboard']['metrics'])->pluck('key')->all());
    }

    public function test_tasks_without_due_dates_do_not_reduce_team_on_time_rate(): void
    {
        $admin = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $unit = OrganizationalUnit::factory()->create();

        $this->task([
            'organizational_unit_id' => $unit->id,
            'status' => 'completed',
            'completed_at' => now(),
            'due_date' => now()->addDay()->toDateString(),
        ]);
        $this->task([
            'organizational_unit_id' => $unit->id,
            'status' => 'completed',
            'completed_at' => now(),
            'due_date' => now()->subDay()->toDateString(),
        ]);
        $this->task([
            'organizational_unit_id' => $unit->id,
            'status' => 'completed',
            'completed_at' => now(),
            'due_date' => null,
        ]);

        $performance = $this->dashboardOf($admin)['panels']['panel.team_performance'];
        $row = collect($performance['rows'])->firstWhere('unit_id', $unit->id);

        $this->assertSame(3, $row['completed']);
        $this->assertSame(50, $row['on_time_rate']);
    }

    public function test_company_default_applies_until_the_user_customises_and_reset_returns_to_it(): void
    {
        $admin = $this->userWithPermissions(['dashboard.manage_defaults', 'dashboard.configure', 'tasks.view']);
        $member = $this->userWithPermissions(['dashboard.configure', 'tasks.view']);

        $this->actingAs($admin)->put('/dashboard/defaults', ['widgets' => ['tasks.blocked']])->assertRedirect();

        $this->assertSame(['tasks.blocked'], $this->actingAs($member)->get('/dashboard')->viewData('page')['props']['layout']['widgets']);

        $this->actingAs($member)->put('/dashboard/layout', ['widgets' => ['tasks.overdue']])->assertRedirect();
        $this->assertSame(['tasks.overdue'], $this->actingAs($member)->get('/dashboard')->viewData('page')['props']['layout']['widgets']);

        $this->actingAs($member)->delete('/dashboard/layout')->assertRedirect();
        $this->assertSame(['tasks.blocked'], $this->actingAs($member)->get('/dashboard')->viewData('page')['props']['layout']['widgets']);
    }

    public function test_only_people_with_manage_defaults_can_set_the_company_default(): void
    {
        $member = $this->userWithPermissions(['dashboard.configure', 'tasks.view']);

        $this->actingAs($member)->put('/dashboard/defaults', ['widgets' => ['tasks.active']])->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_live_realtime_channels_and_zero_data_invalidation_events_are_strictly_scoped(): void
    {
        $parentUnit = OrganizationalUnit::factory()->create();
        $unitA = OrganizationalUnit::factory()->create(['parent_id' => $parentUnit->id]);
        $unitB = OrganizationalUnit::factory()->create();

        $globalViewer = $this->userWithPermissions(['tasks.view'], DataScope::All);
        $unitViewer = $this->userWithPermissions(['tasks.view'], DataScope::Unit);
        $ownViewer = $this->userWithPermissions(['tasks.view'], DataScope::Own);

        $empA = EmployeeProfile::factory()->create(['user_id' => $unitViewer->id, 'organizational_unit_id' => $unitA->id]);
        OrganizationalMembership::query()->create([
            'employee_profile_id' => $empA->id,
            'organizational_unit_id' => $unitA->id,
            'is_primary' => true,
            'started_at' => now(),
        ]);

        $realtime = app(DashboardRealtime::class);

        $globalProps = $this->actingAs($globalViewer)->get('/dashboard')->assertOk()->viewData('page')['props'];
        $this->assertContains('dashboard.global', $globalProps['realtime']['channels']);
        $this->assertContains('dashboard.user.'.$globalViewer->id, $globalProps['realtime']['channels']);

        $unitProps = $this->actingAs($unitViewer)->get('/dashboard')->assertOk()->viewData('page')['props'];
        $this->assertContains('dashboard.user.'.$unitViewer->id, $unitProps['realtime']['channels']);
        $this->assertContains('dashboard.unit.'.$unitA->id, $unitProps['realtime']['channels']);
        $this->assertNotContains('dashboard.unit.'.$unitB->id, $unitProps['realtime']['channels']);
        $this->assertNotContains('dashboard.global', $unitProps['realtime']['channels']);
        $this->assertTrue($realtime->canListenUnit($unitViewer, $unitA->id));
        $this->assertFalse($realtime->canListenUnit($unitViewer, $unitB->id));
        $this->assertFalse($realtime->canListenGlobal($unitViewer));

        $ownProps = $this->actingAs($ownViewer)->get('/dashboard')->assertOk()->viewData('page')['props'];
        $this->assertSame(['dashboard.user.'.$ownViewer->id], $ownProps['realtime']['channels']);

        Event::fake([DashboardInvalidated::class]);

        $this->task([
            'title' => 'Confidential merger task',
            'organizational_unit_id' => $unitA->id,
            'assignee_user_id' => $ownViewer->id,
        ]);

        Event::assertDispatched(DashboardInvalidated::class, function (DashboardInvalidated $event) use ($parentUnit, $unitA, $ownViewer): bool {
            $payload = $event->broadcastWith();

            return $payload === ['domain' => 'tasks']
                && in_array('dashboard.global', $event->channels, true)
                && in_array('dashboard.unit.'.$unitA->id, $event->channels, true)
                && in_array('dashboard.unit.'.$parentUnit->id, $event->channels, true)
                && in_array('dashboard.user.'.$ownViewer->id, $event->channels, true);
        });
    }

    public function test_waiting_on_your_approval_panel_and_inline_actions_enforce_unit_scope_and_self_approval_guards(): void
    {
        $unitA = OrganizationalUnit::factory()->create();
        $unitB = OrganizationalUnit::factory()->create();

        $plainEmployee = $this->userWithPermissions(['tasks.view'], DataScope::Own);
        $plainProps = $this->actingAs($plainEmployee)->get('/dashboard')->assertOk()->viewData('page')['props'];
        $this->assertArrayNotHasKey('panel.approvals', $plainProps['dashboard']['panels']);
        $this->assertFalse(collect($plainProps['catalogue'])->contains('key', 'panel.approvals'));

        $approverA = $this->userWithPermissions([
            'weekly_plans.view',
            'weekly_plans.approve_plan',
            'procurement_requisitions.view',
            'procurement_requisitions.approve',
        ], DataScope::Unit);
        $empA = EmployeeProfile::factory()->create(['user_id' => $approverA->id, 'organizational_unit_id' => $unitA->id]);
        OrganizationalMembership::query()->create([
            'employee_profile_id' => $empA->id,
            'organizational_unit_id' => $unitA->id,
            'is_primary' => true,
            'started_at' => now(),
        ]);
        $this->flushAccess();

        $teammateA = User::factory()->create();
        $outsiderB = User::factory()->create();

        $planA = WeeklyPlan::factory()->create([
            'title' => 'Unit A Plan',
            'organizational_unit_id' => $unitA->id,
            'owner_user_id' => $teammateA->id,
            'status' => 'pending_approval',
        ]);
        $ownPlanA = WeeklyPlan::factory()->create([
            'title' => 'Approver Own Plan',
            'organizational_unit_id' => $unitA->id,
            'owner_user_id' => $approverA->id,
            'status' => 'pending_approval',
        ]);
        $planB = WeeklyPlan::factory()->create([
            'title' => 'Unit B Plan',
            'organizational_unit_id' => $unitB->id,
            'owner_user_id' => $outsiderB->id,
            'status' => 'pending_approval',
        ]);

        $reqA = ProcurementRequisition::query()->create([
            'requisition_number' => 'PR-UNIT-A-01',
            'title' => 'Laptops for Unit A',
            'requested_by_user_id' => $teammateA->id,
            'organizational_unit_id' => $unitA->id,
            'priority' => RequisitionPriority::Normal,
            'currency' => 'ETB',
            'estimated_total' => 25000,
            'status' => RequisitionStatus::Submitted,
            'submitted_at' => now(),
        ]);
        $reqB = ProcurementRequisition::query()->create([
            'requisition_number' => 'PR-UNIT-B-01',
            'title' => 'Servers for Unit B',
            'requested_by_user_id' => $outsiderB->id,
            'organizational_unit_id' => $unitB->id,
            'priority' => RequisitionPriority::High,
            'currency' => 'ETB',
            'estimated_total' => 90000,
            'status' => RequisitionStatus::Submitted,
            'submitted_at' => now(),
        ]);

        $approvals = $this->dashboardOf($approverA)['panels']['panel.approvals'];
        $ids = collect($approvals['items'])->pluck('id')->all();

        $this->assertSame(2, $approvals['total']);
        $this->assertContains('weekly_plan:'.$planA->id, $ids);
        $this->assertContains('requisition:'.$reqA->id, $ids);
        $this->assertNotContains('weekly_plan:'.$ownPlanA->id, $ids);
        $this->assertNotContains('weekly_plan:'.$planB->id, $ids);
        $this->assertNotContains('requisition:'.$reqB->id, $ids);

        // Cross-unit and self-approval attempts via inline dashboard actions are rejected with 403.
        $this->actingAs($approverA)->post("/dashboard/actions/weekly-plans/{$planB->id}/approve")->assertForbidden();
        $this->actingAs($approverA)->post("/dashboard/actions/weekly-plans/{$ownPlanA->id}/approve")->assertForbidden();
        $this->actingAs($approverA)->post("/dashboard/actions/requisitions/{$reqB->id}/approve")->assertForbidden();

        // Authorized inline approvals succeed and clear the queue.
        $this->actingAs($approverA)->post("/dashboard/actions/weekly-plans/{$planA->id}/approve")->assertRedirect();
        $this->actingAs($approverA)->post("/dashboard/actions/requisitions/{$reqA->id}/approve")->assertRedirect();

        $this->assertSame('active', $planA->fresh()->status);
        $this->assertSame(RequisitionStatus::Approved, $reqA->fresh()->status);
        $this->assertSame(0, $this->dashboardOf($approverA)['panels']['panel.approvals']['total']);
    }
}
