<?php

namespace Tests\Feature\Finance;

use App\Authorization\PermissionRegistry;
use App\Enums\Finance\AccountType;
use App\Enums\Finance\FiscalPeriodStatus;
use App\Models\AuditLog;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceTaxRate;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\FinanceFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FinanceFoundationSchemaTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncPermissions();
    }

    public function test_finance_foundation_models_and_relationships_work(): void
    {
        $parent = FinanceAccount::factory()->create([
            'code' => '1000',
            'type' => AccountType::Asset->value,
            'normal_balance' => AccountType::Asset->normalBalance(),
        ]);

        $child = FinanceAccount::factory()->create([
            'code' => '1010',
            'type' => AccountType::Asset->value,
            'parent_id' => $parent->id,
            'normal_balance' => AccountType::Asset->normalBalance(),
        ]);

        $this->assertSame($parent->id, $child->parent->id);
        $this->assertTrue($parent->children->contains($child));
        $this->assertSame('ETB', $child->currency);

        $taxAccount = FinanceAccount::factory()->create([
            'code' => '2100',
            'type' => AccountType::Liability->value,
            'normal_balance' => AccountType::Liability->normalBalance(),
        ]);

        $taxRate = FinanceTaxRate::factory()->create([
            'code' => 'VAT15',
            'rate' => 15.0000,
            'tax_account_id' => $taxAccount->id,
        ]);

        $this->assertSame($taxAccount->id, $taxRate->taxAccount->id);

        $period = FinanceFiscalPeriod::factory()->create([
            'fiscal_year' => 2026,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => FiscalPeriodStatus::Open->value,
        ]);

        $this->assertFalse($period->isClosed());
        $this->assertTrue($period->coversDate(Carbon::parse('2026-06-15')));
        $this->assertFalse($period->coversDate(Carbon::parse('2027-01-01')));
        $this->assertSame(1, FinanceFiscalPeriod::query()->open()->count());

        $unit = OrganizationalUnit::factory()->create();
        $project = Project::factory()->create(['organizational_unit_id' => $unit->id]);
        $manager = User::factory()->create();

        $costCenter = FinanceCostCenter::factory()->create([
            'organizational_unit_id' => $unit->id,
            'project_id' => $project->id,
            'manager_user_id' => $manager->id,
        ]);

        $this->assertSame($unit->id, $costCenter->organizationalUnit->id);
        $this->assertSame($project->id, $costCenter->project->id);
        $this->assertSame($manager->id, $costCenter->manager->id);
        $this->assertSame('ETB', $costCenter->currency);
    }

    public function test_finance_foundation_seeder_is_idempotent(): void
    {
        $this->seed(FinanceFoundationSeeder::class);

        $accountsCount = FinanceAccount::query()->count();
        $taxRatesCount = FinanceTaxRate::query()->count();
        $periodsCount = FinanceFiscalPeriod::query()->count();

        $this->assertGreaterThanOrEqual(9, $accountsCount);
        $this->assertSame(3, $taxRatesCount);
        $this->assertSame(24, $periodsCount);

        // Running a second time must not duplicate records.
        $this->seed(FinanceFoundationSeeder::class);

        $this->assertSame($accountsCount, FinanceAccount::query()->count());
        $this->assertSame($taxRatesCount, FinanceTaxRate::query()->count());
        $this->assertSame($periodsCount, FinanceFiscalPeriod::query()->count());
    }

    public function test_finance_permissions_and_policies_are_registered(): void
    {
        $registry = app(PermissionRegistry::class);

        foreach ([
            'finance_accounts.view',
            'finance_accounts.create',
            'finance_accounts.update',
            'finance_accounts.deactivate',
            'finance_settings.view',
            'finance_settings.manage',
            'finance_invoices.view',
            'finance_invoices.create',
            'finance_invoices.send',
            'finance_invoices.record_payment',
            'finance_expenses.view',
            'finance_expenses.approve',
        ] as $permission) {
            $this->assertTrue($registry->has($permission), "Permission [{$permission}] was not registered.");
        }

        $viewer = $this->userWithPermissions(['finance_accounts.view', 'finance_settings.view']);
        $manager = $this->userWithPermissions([
            'finance_accounts.view',
            'finance_accounts.create',
            'finance_accounts.update',
            'finance_accounts.deactivate',
            'finance_settings.view',
            'finance_settings.manage',
        ]);

        $account = FinanceAccount::factory()->create();
        $taxRate = FinanceTaxRate::factory()->create();
        $period = FinanceFiscalPeriod::factory()->create();
        $costCenter = FinanceCostCenter::factory()->create();

        $this->assertTrue($viewer->can('view', $account));
        $this->assertFalse($viewer->can('create', FinanceAccount::class));
        $this->assertFalse($viewer->can('update', $taxRate));
        $this->assertFalse($viewer->can('update', $period));
        $this->assertFalse($viewer->can('update', $costCenter));

        $this->assertTrue($manager->can('create', FinanceAccount::class));
        $this->assertTrue($manager->can('deactivate', $account));
        $this->assertTrue($manager->can('update', $taxRate));
        $this->assertTrue($manager->can('update', $period));
        $this->assertTrue($manager->can('update', $costCenter));
    }

    public function test_finance_models_record_audit_entries(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);

        $account = FinanceAccount::factory()->create(['name' => 'Initial Cash']);
        $account->update(['name' => 'Primary Cash']);
        $account->delete();

        $this->assertTrue(AuditLog::query()->where('event', 'finance_account.created')->where('subject_id', $account->id)->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'finance_account.updated')->where('subject_id', $account->id)->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'finance_account.deleted')->where('subject_id', $account->id)->exists());
    }
}
