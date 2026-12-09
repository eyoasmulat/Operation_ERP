<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceTaxRate;
use App\Models\FinanceTaxType;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceConfigurationAdminTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    public function test_chart_of_accounts_crud_and_invariants(): void
    {
        $viewer = $this->userWithPermissions(['finance_accounts.view']);
        $manager = $this->userWithPermissions([
            'finance_accounts.view',
            'finance_accounts.create',
            'finance_accounts.update',
            'finance_accounts.deactivate',
        ]);

        $this->actingAs($viewer)
            ->get('/finance/accounts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('finance/accounts/index')
                ->where('can.create', false)
            );

        $this->actingAs($viewer)
            ->post('/finance/accounts', ['code' => '5100', 'name' => 'Travel', 'type' => 'expense'])
            ->assertForbidden();

        // Create account.
        $this->actingAs($manager)
            ->post('/finance/accounts', [
                'code' => '5100',
                'name' => 'Travel Expense',
                'type' => 'expense',
                'currency' => 'ETB',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $account = FinanceAccount::query()->where('code', '5100')->firstOrFail();
        $this->assertSame('debit', $account->normal_balance);

        // Create child account of same type.
        $this->actingAs($manager)
            ->post('/finance/accounts', [
                'code' => '5110',
                'name' => 'Flight Tickets',
                'type' => 'expense',
                'parent_id' => $account->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $child = FinanceAccount::query()->where('code', '5110')->firstOrFail();

        // Reject circular parent hierarchy.
        $this->actingAs($manager)
            ->put("/finance/accounts/{$account->id}", [
                'code' => '5100',
                'name' => 'Travel Expense',
                'type' => 'expense',
                'parent_id' => $child->id,
            ])
            ->assertSessionHasErrors('parent_id');

        // System account cannot be deactivated.
        $systemAccount = FinanceAccount::factory()->system()->create(['code' => '1000', 'type' => AccountType::Asset->value]);
        $this->actingAs($manager)
            ->post("/finance/accounts/{$systemAccount->id}/deactivate")
            ->assertSessionHasErrors('account');

        // Non-system account can be deactivated and reactivated.
        $this->actingAs($manager)
            ->post("/finance/accounts/{$child->id}/deactivate")
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertFalse($child->fresh()->is_active);

        $this->actingAs($manager)
            ->post("/finance/accounts/{$child->id}/activate")
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertTrue($child->fresh()->is_active);
    }

    public function test_tax_rates_crud_and_default_uniqueness_per_type(): void
    {
        // Non-allowlisted finance routes require a complete setup.
        $this->seed(FinanceFoundationSeeder::class);

        $manager = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage']);
        $taxAccount = FinanceAccount::query()->where('code', '2100')->firstOrFail();

        // Create a custom dynamic tax type.
        $this->actingAs($manager)->get('/finance/tax-types')->assertOk();

        $this->actingAs($manager)
            ->post('/finance/tax-types', [
                'code' => 'TOT',
                'name' => 'Turnover Tax (TOT)',
                'description' => 'Applied to non-VAT registered sales.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $totType = FinanceTaxType::query()->where('code', 'TOT')->firstOrFail();

        $this->actingAs($manager)
            ->post('/finance/tax-rates', [
                'code' => 'TOT2',
                'name' => 'Turnover Tax 2%',
                'rate' => 2,
                'tax_type_id' => $totType->id,
                'tax_account_id' => $taxAccount->id,
                'is_default' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $first = FinanceTaxRate::query()->where('code', 'TOT2')->firstOrFail();
        $this->assertTrue($first->is_default);
        $this->assertSame($totType->id, $first->tax_type_id);

        // Creating another default rate of the same tax type clears the previous default.
        $this->actingAs($manager)
            ->post('/finance/tax-rates', [
                'code' => 'TOT10',
                'name' => 'Turnover Tax 10%',
                'rate' => 10,
                'tax_type_id' => $totType->id,
                'is_default' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertFalse($first->fresh()->is_default);

        // Deactivating a tax type blocks using it on new tax rates.
        $this->actingAs($manager)
            ->post("/finance/tax-types/{$totType->id}/deactivate")
            ->assertRedirect();
        $this->assertFalse($totType->fresh()->is_active);

        $this->actingAs($manager)
            ->post('/finance/tax-rates', [
                'code' => 'TOT99',
                'name' => 'Blocked Rate',
                'rate' => 5,
                'tax_type_id' => $totType->id,
            ])
            ->assertSessionHasErrors('tax_type_id');

        $second = FinanceTaxRate::query()->where('code', 'TOT10')->firstOrFail();
        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->is_default);

        // Deactivating clears default flag.
        $this->actingAs($manager)
            ->post("/finance/tax-rates/{$second->id}/deactivate")
            ->assertRedirect();
        $this->assertFalse($second->fresh()->is_active);
        $this->assertFalse($second->fresh()->is_default);
    }

    public function test_fiscal_periods_prevent_overlap_and_support_close_and_reopen(): void
    {
        $manager = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage']);

        $this->actingAs($manager)
            ->post('/finance/fiscal-periods/years', [
                'name' => 'FY 2026 H1',
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-06-30',
                'period_structure' => 'yearly',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $period = FinanceFiscalPeriod::query()->where('name', 'FY 2026 H1')->firstOrFail();

        // Overlapping fiscal year is rejected.
        $this->actingAs($manager)
            ->post('/finance/fiscal-periods/years', [
                'name' => 'Overlap',
                'starts_on' => '2026-06-15',
                'ends_on' => '2026-12-31',
                'period_structure' => 'yearly',
            ])
            ->assertSessionHasErrors('starts_on');

        // Close period.
        $this->actingAs($manager)
            ->post("/finance/fiscal-periods/{$period->id}/close")
            ->assertRedirect();

        $period->refresh();
        $this->assertSame(FiscalPeriodStatus::Closed, $period->status);
        $this->assertSame($manager->id, $period->closed_by);

        // Closed period cannot be edited.
        $this->actingAs($manager)
            ->put("/finance/fiscal-periods/{$period->id}", [
                'name' => 'Renamed',
                'fiscal_year' => 2026,
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-06-30',
            ])
            ->assertSessionHasErrors('period');

        // Reopen requires a reason.
        $this->actingAs($manager)
            ->post("/finance/fiscal-periods/{$period->id}/reopen", [])
            ->assertSessionHasErrors('reason');

        // Reopen period with valid reason.
        $this->actingAs($manager)
            ->post("/finance/fiscal-periods/{$period->id}/reopen", [
                'reason' => 'Post late supplier VAT invoice approved by Finance Director',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(FiscalPeriodStatus::Open, $period->fresh()->status);
    }

    public function test_cost_centers_crud_links_unit_project_and_manager(): void
    {
        // Cost center routes are outside the setup allow-list.
        $this->seed(FinanceFoundationSeeder::class);

        $manager = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage']);
        $unit = OrganizationalUnit::factory()->create();
        $project = Project::factory()->create(['organizational_unit_id' => $unit->id]);
        $owner = User::factory()->create();

        $this->actingAs($manager)
            ->post('/finance/cost-centers', [
                'code' => 'CC-OPS',
                'name' => 'Operations Cost Center',
                'organizational_unit_id' => $unit->id,
                'project_id' => $project->id,
                'manager_user_id' => $owner->id,
                'annual_budget' => 350000,
                'currency' => 'ETB',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $costCenter = FinanceCostCenter::query()->where('code', 'CC-OPS')->firstOrFail();
        $this->assertSame($unit->id, $costCenter->organizational_unit_id);
        $this->assertSame($project->id, $costCenter->project_id);
        $this->assertSame($owner->id, $costCenter->manager_user_id);

        $this->actingAs($manager)
            ->post("/finance/cost-centers/{$costCenter->id}/deactivate")
            ->assertRedirect();
        $this->assertFalse($costCenter->fresh()->is_active);
    }
}
