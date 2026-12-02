<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\BudgetBatchStatus;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceBudgetBatch;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalYear;
use App\Services\Finance\FinanceReportService;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceBudgetBatchTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
        $this->seed(FinanceFoundationSeeder::class);
    }

    public function test_dynamic_duration_budget_draft_post_immutability_and_overlap_guard(): void
    {
        $admin = $this->userWithPermissions([
            'finance_settings.view',
            'finance_settings.manage',
            'finance_journals.view',
        ]);

        $fy = FinanceFiscalYear::query()->create([
            'name' => 'FY 2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => FiscalPeriodStatus::Open->value,
        ]);

        $cc = FinanceCostCenter::query()->create([
            'code' => 'CC-IT',
            'name' => 'IT Department',
            'currency' => 'ETB',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        // 1. Create a 3-month (Q1) Draft budget
        $this->actingAs($admin)->get('/finance/budgets')->assertOk();
        $this->actingAs($admin)->get('/finance/budgets/create')->assertOk();

        $this->actingAs($admin)
            ->post('/finance/budgets', [
                'name' => 'Q1 2026 Operating Budget',
                'fiscal_year_id' => $fy->id,
                'duration_months' => 3,
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-03-31',
                'currency' => 'ETB',
                'allocations' => [
                    ['cost_center_id' => $cc->id, 'budget_amount' => 120000],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $q1 = FinanceBudgetBatch::query()->with('allocations')->firstOrFail();
        $this->assertSame(BudgetBatchStatus::Draft, $q1->status);
        $this->assertEquals(120000.00, (float) $q1->total_amount);

        // 2. While Draft, editing succeeds
        $this->actingAs($admin)
            ->put("/finance/budgets/{$q1->id}", [
                'name' => 'Q1 2026 Operating Budget (Final)',
                'fiscal_year_id' => $fy->id,
                'duration_months' => 3,
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-03-31',
                'currency' => 'ETB',
                'allocations' => [
                    ['cost_center_id' => $cc->id, 'budget_amount' => 150000],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $q1->refresh();
        $this->assertEquals(150000.00, (float) $q1->total_amount);

        // 3. Post & Lock Q1
        $this->actingAs($admin)
            ->post("/finance/budgets/{$q1->id}/post")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $q1->refresh();
        $this->assertSame(BudgetBatchStatus::Posted, $q1->status);
        $this->assertSame($admin->id, $q1->posted_by);
        $this->assertNotNull($q1->posted_at);

        // 4. Immutability: Posted budget CANNOT be updated or deleted
        $this->actingAs($admin)
            ->put("/finance/budgets/{$q1->id}", [
                'name' => 'Tampered Budget',
                'fiscal_year_id' => $fy->id,
                'duration_months' => 3,
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-03-31',
                'currency' => 'ETB',
                'allocations' => [
                    ['cost_center_id' => $cc->id, 'budget_amount' => 999999],
                ],
            ])
            ->assertSessionHasErrors('budget');

        $this->actingAs($admin)
            ->delete("/finance/budgets/{$q1->id}")
            ->assertSessionHasErrors('budget');

        $q1->refresh();
        $this->assertEquals(150000.00, (float) $q1->total_amount);

        // 5. Overlap Guard: Posting an overlapping budget for the same Cost Center fails
        $this->actingAs($admin)
            ->post('/finance/budgets', [
                'name' => 'Overlapping Feb-Apr Budget',
                'fiscal_year_id' => $fy->id,
                'duration_months' => 3,
                'starts_on' => '2026-02-01',
                'ends_on' => '2026-04-30',
                'currency' => 'ETB',
                'allocations' => [
                    ['cost_center_id' => $cc->id, 'budget_amount' => 50000],
                ],
            ])
            ->assertRedirect();

        $overlap = FinanceBudgetBatch::query()->where('name', 'Overlapping Feb-Apr Budget')->firstOrFail();
        $this->actingAs($admin)
            ->post("/finance/budgets/{$overlap->id}/post")
            ->assertSessionHasErrors('budget');

        // Draft can still be deleted
        $this->actingAs($admin)->delete("/finance/budgets/{$overlap->id}")->assertRedirect();

        // 6. Non-overlapping Q2 (3 months) posts cleanly and sums into Budget vs. Actual
        $this->actingAs($admin)
            ->post('/finance/budgets', [
                'name' => 'Q2 2026 Operating Budget',
                'fiscal_year_id' => $fy->id,
                'duration_months' => 3,
                'starts_on' => '2026-04-01',
                'ends_on' => '2026-06-30',
                'currency' => 'ETB',
                'allocations' => [
                    ['cost_center_id' => $cc->id, 'budget_amount' => 200000],
                ],
            ])
            ->assertRedirect();

        $q2 = FinanceBudgetBatch::query()->where('name', 'Q2 2026 Operating Budget')->firstOrFail();
        $this->actingAs($admin)->post("/finance/budgets/{$q2->id}/post")->assertSessionHasNoErrors();

        $reportYear = app(FinanceReportService::class)->budgetVsActual(null, null, null, $fy->id, 'year');
        $rowYear = collect($reportYear['rows'])->firstWhere('cost_center_id', $cc->id);
        $this->assertEquals(350000.00, $rowYear['annual_budget']);

        // Period / Window scope for Jan 2026 returns strictly Q1's 150,000 budget (not Q1+Q2)
        $reportQ1Window = app(FinanceReportService::class)->budgetVsActual(null, '2026-01-01', '2026-01-31', $fy->id, 'period');
        $rowQ1 = collect($reportQ1Window['rows'])->firstWhere('cost_center_id', $cc->id);
        $this->assertEquals(150000.00, $rowQ1['annual_budget']);

        // 7. DataTable, Show & Exports
        $this->actingAs($admin)->get("/finance/budgets/{$q1->id}")->assertOk();
        $this->actingAs($admin)->get('/finance/budgets/data')->assertOk();
        $this->actingAs($admin)->get('/finance/budgets/export?format=csv')->assertOk();
        $this->actingAs($admin)->get('/finance/budgets/export?format=xlsx')->assertOk();
    }
}
