<?php

namespace Tests\Feature\Finance;

use App\Models\FinanceAccount;
use App\Services\Finance\FinanceSystemAccounts;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceSetupGuardTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    public function test_finance_pages_redirect_to_setup_checklist_until_foundation_exists(): void
    {
        $viewer = $this->userWithPermissions(['finance_invoices.view']);

        $this->actingAs($viewer)
            ->get('/finance/invoices')
            ->assertRedirect(route('finance.setup.index'));

        $this->actingAs($viewer)
            ->get(route('finance.setup.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('finance/setup/index')
                ->where('status.ready', false)
                ->where('status.missing_accounts', fn ($accounts) => count($accounts) > 0));
    }

    public function test_setup_accounts_and_fiscal_period_pages_stay_reachable_while_incomplete(): void
    {
        $admin = $this->userWithPermissions([
            'finance_accounts.view',
            'finance_settings.view',
        ]);

        $this->actingAs($admin)->get('/finance/accounts')->assertOk();
        $this->actingAs($admin)->get('/finance/fiscal-periods')->assertOk();
    }

    public function test_no_redirect_once_system_accounts_and_open_period_exist(): void
    {
        $this->seed(FinanceFoundationSeeder::class);

        $viewer = $this->userWithPermissions(['finance_invoices.view']);

        $this->actingAs($viewer)
            ->get('/finance/invoices')
            ->assertOk();
    }

    public function test_setup_initialize_provisions_foundation_idempotently_and_unlocks_finance(): void
    {
        $manager = $this->userWithPermissions([
            'finance_invoices.view',
            'finance_settings.view',
            'finance_settings.manage',
        ]);

        $this->actingAs($manager)
            ->post(route('finance.setup.initialize'))
            ->assertRedirect(route('finance.setup.index'))
            ->assertSessionHas('success');

        $accounts = FinanceAccount::query()->where('is_system', true)->count();
        $this->assertGreaterThan(0, $accounts);

        // Re-running must not duplicate system accounts.
        $this->actingAs($manager)
            ->post(route('finance.setup.initialize'))
            ->assertRedirect(route('finance.setup.index'));

        $this->assertSame($accounts, FinanceAccount::query()->where('is_system', true)->count());

        $this->actingAs($manager)->get('/finance/invoices')->assertOk();
    }

    public function test_setup_initialize_requires_finance_settings_manage(): void
    {
        $viewer = $this->userWithPermissions(['finance_invoices.view']);

        $this->actingAs($viewer)
            ->post(route('finance.setup.initialize'))
            ->assertForbidden();
    }

    public function test_setup_page_shows_open_period_and_warnings_after_provisioning(): void
    {
        $this->seed(FinanceFoundationSeeder::class);

        $user = $this->userWithPermissions(['finance_invoices.view']);

        $this->actingAs($user)
            ->get(route('finance.setup.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('finance/setup/index')
                ->where('status.ready', true)
                ->where('status.has_open_period_for_today', true)
                ->where('status.warnings', []));
    }

    public function test_account_resolver_points_missing_accounts_at_the_setup_page(): void
    {
        $resolver = app(FinanceSystemAccounts::class);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(route('finance.setup.index'));

        $resolver->account('cash');
    }
}
