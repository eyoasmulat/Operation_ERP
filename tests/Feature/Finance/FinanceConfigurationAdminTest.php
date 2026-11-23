<?php

namespace Tests\Feature\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceTaxRate;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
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
        $manager = $this->userWithPermissions(['finance_settings.view', 'finance_settings.manage']);
        $taxAccount = FinanceAccount::factory()->create(['code' => '2100', 'type' => AccountType::Liability->value]);

        $this->actingAs($manager)
            ->post('/finance/tax-rates', [
                'code' => 'VAT15',
                'name' => 'Standard VAT',
                'rate' => 15,
                'type' => 'vat',
                'tax_account_id' => $taxAccount->id,
                'is_default' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $first = FinanceTaxRate::query()->where('code', 'VAT15')->firstOrFail();
        $this->assertTrue($first->is_default);

        // Creating another default VAT rate clears the previous default.
        $this->actingAs($manager)
            ->post('/finance/tax-rates', [
                'code' => 'VAT0',
                'name' => 'Zero Rated VAT',
                'rate' => 0,
                'type' => 'vat',
                'is_default' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $second = FinanceTaxRate::query()->where('code', 'VAT0')->firstOrFail();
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
            ->post('/finance/fiscal-periods', [
                'name' => 'FY 2026 H1',
                'fiscal_year' => 2026,
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-06-30',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $period = FinanceFiscalPeriod::query()->where('name', 'FY 2026 H1')->firstOrFail();

        // Overlapping period is rejected.
        $this->actingAs($manager)
            ->post('/finance/fiscal-periods', [
                'name' => 'Overlap',
                'fiscal_year' => 2026,
                'starts_on' => '2026-06-15',
                'ends_on' => '2026-12-31',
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

        // Reopen period.
        $this->actingAs($manager)
            ->post("/finance/fiscal-periods/{$period->id}/reopen")
            ->assertRedirect();

        $this->assertSame(FiscalPeriodStatus::Open, $period->fresh()->status);
    }

    public function test_cost_centers_crud_links_unit_project_and_manager(): void
    {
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
