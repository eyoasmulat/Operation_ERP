<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('finance_cost_center_budgets')
            || ! Schema::hasTable('finance_fiscal_periods')
            || ! Schema::hasTable('finance_cost_centers')) {
            return;
        }

        $today = now()->toDateString();

        $targetPeriod = DB::table('finance_fiscal_periods')
            ->where('status', 'open')
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->orderByDesc('starts_on')
            ->first();

        if ($targetPeriod === null) {
            $targetPeriod = DB::table('finance_fiscal_periods')
                ->where('status', 'open')
                ->orderByDesc('starts_on')
                ->first();
        }

        if ($targetPeriod === null) {
            return;
        }

        $existingCostCenterIds = DB::table('finance_cost_center_budgets')
            ->where('fiscal_period_id', $targetPeriod->id)
            ->pluck('cost_center_id')
            ->all();

        $costCenters = DB::table('finance_cost_centers')
            ->whereNotNull('annual_budget')
            ->when($existingCostCenterIds !== [], fn ($q) => $q->whereNotIn('id', $existingCostCenterIds))
            ->get(['id', 'annual_budget', 'currency', 'created_by']);

        $now = now();

        foreach ($costCenters as $cc) {
            DB::table('finance_cost_center_budgets')->insert([
                'cost_center_id' => $cc->id,
                'fiscal_period_id' => $targetPeriod->id,
                'budget_amount' => $cc->annual_budget,
                'currency' => $cc->currency ?: 'ETB',
                'notes' => 'Migrated from cost center annual budget',
                'created_by' => $cc->created_by,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive: keep user-managed period budgets intact.
    }
};
