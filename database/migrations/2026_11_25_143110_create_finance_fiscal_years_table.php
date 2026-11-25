<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_fiscal_years', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_on', 'ends_on'], 'fin_fiscal_years_status_range_idx');
        });

        Schema::table('finance_fiscal_periods', function (Blueprint $table): void {
            $table->foreignId('fiscal_year_id')
                ->nullable()
                ->after('id')
                ->constrained('finance_fiscal_years')
                ->nullOnDelete();
        });

        Schema::table('finance_cost_center_budgets', function (Blueprint $table): void {
            $table->foreignId('fiscal_year_id')
                ->nullable()
                ->after('cost_center_id')
                ->constrained('finance_fiscal_years')
                ->cascadeOnDelete();
            $table->foreignId('fiscal_period_id')->nullable()->change();
            $table->unique(['cost_center_id', 'fiscal_year_id'], 'fin_cc_budgets_cc_year_unique');
        });

        $this->backfillExistingPeriodsAndBudgets();
    }

    public function down(): void
    {
        Schema::table('finance_cost_center_budgets', function (Blueprint $table): void {
            $table->dropUnique('fin_cc_budgets_cc_year_unique');
            $table->dropConstrainedForeignId('fiscal_year_id');
        });

        Schema::table('finance_fiscal_periods', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('fiscal_year_id');
        });

        Schema::dropIfExists('finance_fiscal_years');
    }

    private function backfillExistingPeriodsAndBudgets(): void
    {
        $periods = DB::table('finance_fiscal_periods')
            ->orderBy('starts_on')
            ->get();

        if ($periods->isEmpty()) {
            return;
        }

        $now = now();
        $grouped = [];

        foreach ($periods as $period) {
            $start = Carbon::parse($period->starts_on);
            $end = Carbon::parse($period->ends_on);
            $spanDays = $start->diffInDays($end);

            // Full-year periods each get their own fiscal year record;
            // sub-year periods (monthly/quarterly) group by fiscal_year.
            $groupKey = $spanDays >= 300
                ? 'single_'.$period->id
                : 'year_'.$period->fiscal_year;

            $grouped[$groupKey][] = $period;
        }

        $periodToYearId = [];

        foreach ($grouped as $group) {
            $startsOn = collect($group)->min('starts_on');
            $endsOn = collect($group)->max('ends_on');
            $allClosed = collect($group)->every(fn ($p) => $p->status === 'closed');
            $startYear = Carbon::parse($startsOn)->year;
            $name = count($group) === 1 && $startYear !== (int) $group[0]->fiscal_year
                ? "FY {$startYear}"
                : ($group[0]->name ?: "FY {$group[0]->fiscal_year}");

            if (count($group) > 1) {
                $name = "FY {$group[0]->fiscal_year}";
            }

            $fiscalYearId = DB::table('finance_fiscal_years')->insertGetId([
                'name' => $name,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'status' => $allClosed ? 'closed' : 'open',
                'closed_at' => $allClosed ? $now : null,
                'closed_by' => $allClosed ? ($group[0]->closed_by ?? null) : null,
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($group as $period) {
                DB::table('finance_fiscal_periods')
                    ->where('id', $period->id)
                    ->update(['fiscal_year_id' => $fiscalYearId]);

                $periodToYearId[$period->id] = $fiscalYearId;
            }
        }

        // Backfill existing period budgets with their parent fiscal_year_id
        $budgets = DB::table('finance_cost_center_budgets')
            ->whereNull('fiscal_year_id')
            ->whereNotNull('fiscal_period_id')
            ->get();

        foreach ($budgets as $budget) {
            $yearId = $periodToYearId[$budget->fiscal_period_id] ?? null;
            if ($yearId === null) {
                continue;
            }

            $alreadyExists = DB::table('finance_cost_center_budgets')
                ->where('cost_center_id', $budget->cost_center_id)
                ->where('fiscal_year_id', $yearId)
                ->exists();

            if (! $alreadyExists) {
                DB::table('finance_cost_center_budgets')
                    ->where('id', $budget->id)
                    ->update(['fiscal_year_id' => $yearId]);
            }
        }
    }
};
