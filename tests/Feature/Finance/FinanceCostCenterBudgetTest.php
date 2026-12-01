<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\User;
use App\Services\Finance\FinanceReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceCostCenterBudgetTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    private function financeAdmin(): User
    {
        return $this->userWithPermissions([
            'finance_settings.view',
            'finance_settings.manage',
            'finance_journals.view',
        ]);
    }

    public function test_fiscal_period_closing_enforces_end_date_and_chronological_order(): void
    {
        $admin = $this->financeAdmin();

        $period2024 = FinanceFiscalPeriod::query()->create([
            'name' => 'FY 2024',
            'fiscal_year' => 2024,
            'starts_on' => '2024-01-01',
            'ends_on' => '2024-12-31',
            'status' => FiscalPeriodStatus::Open->value,
        ]);

        $period2025 = FinanceFiscalPeriod::query()->create([
            'name' => 'FY 2025',
            'fiscal_year' => 2025,
            'starts_on' => '2025-01-01',
            'ends_on' => '2025-12-31',
            'status' => FiscalPeriodStatus::Open->value,
        ]);

        $futurePeriod = FinanceFiscalPeriod::query()->create([
            'name' => 'FY 2030',
            'fiscal_year' => 2030,
            'starts_on' => '2030-01-01',
            'ends_on' => '2030-12-31',
            'status' => FiscalPeriodStatus::Open->value,
        ]);

        // Cannot close a future/unfinished period
        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.close', $futurePeriod))
            ->assertSessionHasErrors('period');
        $this->assertFalse($futurePeriod->fresh()->isClosed());

        // Cannot close FY 2025 while FY 2024 is still open
        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.close', $period2025))
            ->assertSessionHasErrors('period');
        $this->assertFalse($period2025->fresh()->isClosed());

        // Closing FY 2024 succeeds, then FY 2025 succeeds
        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.close', $period2024))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertTrue($period2024->fresh()->isClosed());

        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.close', $period2025))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertTrue($period2025->fresh()->isClosed());
    }

    public function test_fiscal_year_auto_generates_monthly_periods_owns_annual_budgets_and_enforces_close_rules(): void
    {
        $admin = $this->financeAdmin();

        $cc = FinanceCostCenter::query()->create([
            'code' => 'CC-ENG',
            'name' => 'Engineering',
            'currency' => 'ETB',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        // Create FY 2025 with 12 monthly periods
        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.years.store'), [
                'name' => 'FY 2025',
                'starts_on' => '2025-01-01',
                'ends_on' => '2025-12-31',
                'period_structure' => 'monthly',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fy2025 = FinanceFiscalYear::query()->where('name', 'FY 2025')->with('periods')->firstOrFail();
        $this->assertCount(12, $fy2025->periods);
        $this->assertSame('Jan 2025', $fy2025->periods->first()->name);
        $this->assertSame('Dec 2025', $fy2025->periods->last()->name);

        // Set annual budget on FY 2025
        $this->actingAs($admin)
            ->put(route('finance.fiscal-periods.years.budgets.update', $fy2025), [
                'budgets' => [
                    ['cost_center_id' => $cc->id, 'budget_amount' => 120000],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Create FY 2026 with 4 quarterly periods & copy annual budgets from FY 2025
        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.years.store'), [
                'name' => 'FY 2026',
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-12-31',
                'period_structure' => 'quarterly',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fy2026 = FinanceFiscalYear::query()->where('name', 'FY 2026')->with('periods')->firstOrFail();
        $this->assertCount(4, $fy2026->periods);

        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.years.budgets.copy-previous', $fy2026))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Update FY 2026 budget to 300,000 — FY 2025 stays at 120,000
        $this->actingAs($admin)
            ->put(route('finance.fiscal-periods.years.budgets.update', $fy2026), [
                'budgets' => [
                    ['cost_center_id' => $cc->id, 'budget_amount' => 300000],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        /** @var FinanceReportService $reports */
        $reports = app(FinanceReportService::class);
        $row2025 = collect($reports->budgetVsActual(null, null, null, $fy2025->id)['rows'])->firstWhere('cost_center_id', $cc->id);
        $row2026 = collect($reports->budgetVsActual(null, null, null, $fy2026->id)['rows'])->firstWhere('cost_center_id', $cc->id);

        $this->assertSame(120000.0, $row2025['annual_budget']);
        $this->assertSame(300000.0, $row2026['annual_budget']);

        // Cannot close FY 2025 while monthly periods are still open
        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.years.close', $fy2025))
            ->assertSessionHasErrors('period');

        // Close all 12 monthly periods chronologically, then close FY 2025
        foreach ($fy2025->periods as $month) {
            $this->actingAs($admin)
                ->post(route('finance.fiscal-periods.close', $month))
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.years.close', $fy2025))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue($fy2025->fresh()->isClosed());

        // Cannot edit budgets of closed FY 2025
        $this->actingAs($admin)
            ->put(route('finance.fiscal-periods.years.budgets.update', $fy2025), [
                'budgets' => [
                    ['cost_center_id' => $cc->id, 'budget_amount' => 999999],
                ],
            ])
            ->assertSessionHasErrors('period');

        // Cannot reopen a child month while parent FY 2025 is closed
        $this->actingAs($admin)
            ->post(route('finance.fiscal-periods.reopen', $fy2025->periods->last()), [
                'reason' => 'Audit adjustment check',
            ])
            ->assertSessionHasErrors('period');
    }
}
