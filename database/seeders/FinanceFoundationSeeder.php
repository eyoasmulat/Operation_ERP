<?php

namespace Database\Seeders;

use App\Services\Finance\FinanceFoundationProvisioner;
use Illuminate\Database\Seeder;

/**
 * Provisions the finance foundation (system accounts, tax types/rates,
 * Ethiopian fiscal years, expense categories) from config/finance.php.
 *
 * Delegates to FinanceFoundationProvisioner — the same idempotent code the
 * in-app finance setup wizard runs — so seed and wizard can never drift.
 */
class FinanceFoundationSeeder extends Seeder
{
    public function run(FinanceFoundationProvisioner $provisioner): void
    {
        $provisioner->provision();
    }
}
