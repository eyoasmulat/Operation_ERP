<?php

namespace Tests\Feature\Finance;

use App\Models\Customer;
use App\Models\FinanceBilledTimeEntry;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCostCenterBudget;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceInvoice;
use App\Models\FinanceVendor;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Services\Finance\FinanceBillService;
use App\Services\Finance\FinanceReportService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceTimeBillingAndBudgetTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_approved_billable_time_entries_convert_to_draft_invoice_and_prevent_double_billing(): void
    {
        $user = $this->userWithPermissions([
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.void',
        ]);

        $project = Project::factory()->create(['name' => 'Mobile Banking Revamp']);
        $org = Organization::factory()->create(['name' => 'Zemen Bank']);
        $customer = Customer::factory()->create(['organization_id' => $org->id, 'contact_id' => null]);

        $approvedTimesheet = Timesheet::query()->create([
            'user_id' => $user->id,
            'week_start_date' => now()->startOfWeek()->toDateString(),
            'week_end_date' => now()->endOfWeek()->toDateString(),
            'total_hours' => 10,
            'status' => Timesheet::STATUS_APPROVED,
            'created_by' => $user->id,
        ]);

        $entry1 = TimeEntry::query()->create([
            'timesheet_id' => $approvedTimesheet->id,
            'user_id' => $user->id,
            'project_id' => $project->id,
            'entry_date' => now()->toDateString(),
            'hours' => 6.0,
            'description' => 'API development',
            'is_billable' => true,
        ]);

        $entry2 = TimeEntry::query()->create([
            'timesheet_id' => $approvedTimesheet->id,
            'user_id' => $user->id,
            'project_id' => $project->id,
            'entry_date' => now()->toDateString(),
            'hours' => 4.0,
            'description' => 'Unit testing',
            'is_billable' => true,
        ]);

        // Save default project billing rate = 1,500 ETB/hr
        $this->actingAs($user)
            ->post('/finance/time-billing/rates', [
                'project_id' => $project->id,
                'hourly_rate' => 1500.00,
                'currency' => 'ETB',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)->get("/finance/time-billing?project_id={$project->id}")->assertOk();

        // Generate draft invoice (10 hours x 1,500 = 15,000 ETB)
        $this->actingAs($user)
            ->post('/finance/time-billing/generate', [
                'customer_id' => $customer->id,
                'project_id' => $project->id,
                'time_entry_ids' => [$entry1->id, $entry2->id],
                'group_by' => 'developer',
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(15)->toDateString(),
                'currency' => 'ETB',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invoice = FinanceInvoice::query()->firstOrFail();
        $this->assertEqualsWithDelta(15000.00, (float) $invoice->total, 0.01);
        $this->assertSame(2, FinanceBilledTimeEntry::query()->where('invoice_id', $invoice->id)->count());

        // Attempting to bill the same entries again is blocked
        $this->actingAs($user)
            ->post('/finance/time-billing/generate', [
                'customer_id' => $customer->id,
                'project_id' => $project->id,
                'time_entry_ids' => [$entry1->id],
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(15)->toDateString(),
            ])
            ->assertSessionHasErrors('time_entry_ids');

        // Voiding the draft invoice releases those time entries so they can be re-billed
        $this->actingAs($user)
            ->post("/finance/invoices/{$invoice->id}/void", ['reason' => 'Re-grouping lines'])
            ->assertRedirect();

        $this->assertSame(0, FinanceBilledTimeEntry::query()->count());
    }

    public function test_cost_center_budget_vs_actual_report_tracks_spend_and_over_budget_status(): void
    {
        $user = $this->userWithPermissions(['finance_accounts.view', 'finance_payables.create', 'finance_payables.post']);

        $cc = FinanceCostCenter::factory()->create([
            'code' => 'CC-ENG',
            'name' => 'Engineering',
            'annual_budget' => 10000.00,
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        $period = FinanceFiscalPeriod::query()
            ->where('status', 'open')
            ->whereDate('starts_on', '<=', now()->toDateString())
            ->whereDate('ends_on', '>=', now()->toDateString())
            ->firstOrFail();
        FinanceCostCenterBudget::query()->create([
            'cost_center_id' => $cc->id,
            'fiscal_year_id' => $period->fiscal_year_id,
            'fiscal_period_id' => $period->id,
            'budget_amount' => 10000.00,
            'currency' => 'ETB',
            'created_by' => $user->id,
        ]);

        $vendor = FinanceVendor::query()->create([
            'vendor_number' => 'VND-99001',
            'name' => 'Cloud Provider',
            'currency' => 'ETB',
            'is_active' => true,
        ]);

        /** @var FinanceBillService $billService */
        $billService = app(FinanceBillService::class);
        $bill = $billService->createDraft([
            'vendor_id' => $vendor->id,
            'cost_center_id' => $cc->id,
            'bill_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'items' => [
                ['description' => 'Servers', 'quantity' => 1, 'unit_price' => 12000.00],
            ],
        ], $user);

        $billService->post($bill, $user);

        $report = app(FinanceReportService::class)->budgetVsActual();
        $row = collect($report['rows'])->firstWhere('code', 'CC-ENG');

        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(10000.00, $row['annual_budget'], 0.01);
        $this->assertEqualsWithDelta(12000.00, $row['actual_expense'], 0.01);
        $this->assertEqualsWithDelta(-2000.00, $row['remaining_budget'], 0.01);
        $this->assertSame('over_budget', $row['status']);
        $this->assertSame(1, $report['over_budget_count']);
    }
}
