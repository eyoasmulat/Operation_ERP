<?php

use App\Enums\Finance\FiscalPeriodStatus;
use App\Support\EthiopianCalendar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('finance_fiscal_years') || ! Schema::hasTable('finance_fiscal_periods')) {
            return;
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // Only run conversion if an auto-seeded Gregorian FY (Jan 1 -> Dec 31) exists
        $gregorianYears = DB::table('finance_fiscal_years')
            ->whereRaw("DATE_FORMAT(starts_on, '%m-%d') = '01-01'")
            ->whereRaw("DATE_FORMAT(ends_on, '%m-%d') = '12-31'")
            ->get();

        if ($gregorianYears->isEmpty()) {
            return;
        }

        $now = now();
        $ecNow = EthiopianCalendar::toEthiopian($now);
        $currentEfy = $ecNow['month'] >= 11 ? $ecNow['year'] + 1 : $ecNow['year'];

        $efyIds = [];
        $allEthiopianPeriods = [];

        foreach ([$currentEfy - 1, $currentEfy] as $efy) {
            $range = EthiopianCalendar::fiscalYearRange($efy);

            $existingFy = DB::table('finance_fiscal_years')
                ->where('starts_on', $range['starts_on'])
                ->where('ends_on', $range['ends_on'])
                ->first();

            $fyId = $existingFy
                ? (int) $existingFy->id
                : (int) DB::table('finance_fiscal_years')->insertGetId([
                    'name' => $range['name'],
                    'starts_on' => $range['starts_on'],
                    'ends_on' => $range['ends_on'],
                    'status' => FiscalPeriodStatus::Open->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

            $efyIds[] = ['id' => $fyId, 'starts_on' => $range['starts_on'], 'ends_on' => $range['ends_on']];

            $slices = EthiopianCalendar::buildMonthlySlices($range['starts_on'], $range['ends_on']);
            foreach ($slices as $slice) {
                $existingPeriod = DB::table('finance_fiscal_periods')
                    ->where('starts_on', $slice['starts_on'])
                    ->where('ends_on', $slice['ends_on'])
                    ->first();

                $periodId = $existingPeriod
                    ? (int) $existingPeriod->id
                    : (int) DB::table('finance_fiscal_periods')->insertGetId([
                        'fiscal_year_id' => $fyId,
                        'name' => $slice['name'],
                        'fiscal_year' => $efy,
                        'starts_on' => $slice['starts_on'],
                        'ends_on' => $slice['ends_on'],
                        'status' => FiscalPeriodStatus::Open->value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                $allEthiopianPeriods[] = [
                    'id' => $periodId,
                    'starts_on' => $slice['starts_on'],
                    'ends_on' => $slice['ends_on'],
                ];
            }
        }

        // Re-map existing journal entries to the Ethiopian period covering their entry_date
        if (Schema::hasTable('finance_journal_entries')) {
            $journals = DB::table('finance_journal_entries')->get(['id', 'entry_date', 'fiscal_period_id']);
            foreach ($journals as $journal) {
                $entryDate = substr((string) $journal->entry_date, 0, 10);
                foreach ($allEthiopianPeriods as $period) {
                    if ($entryDate >= $period['starts_on'] && $entryDate <= $period['ends_on']) {
                        DB::table('finance_journal_entries')
                            ->where('id', $journal->id)
                            ->update(['fiscal_period_id' => $period['id']]);
                        break;
                    }
                }
            }
        }

        // Re-map budget batches and revenue target batches by starts_on
        foreach (['finance_budget_batches', 'revenue_target_batches'] as $batchTable) {
            if (! Schema::hasTable($batchTable)) {
                continue;
            }
            $batches = DB::table($batchTable)->whereNotNull('fiscal_year_id')->get(['id', 'starts_on']);
            foreach ($batches as $batch) {
                $startDate = substr((string) $batch->starts_on, 0, 10);
                foreach ($efyIds as $fy) {
                    if ($startDate >= $fy['starts_on'] && $startDate <= $fy['ends_on']) {
                        DB::table($batchTable)->where('id', $batch->id)->update(['fiscal_year_id' => $fy['id']]);
                        break;
                    }
                }
            }
        }

        // Remove old Gregorian fiscal years & periods only if no journals still reference them
        $gregorianYearIds = $gregorianYears->pluck('id')->all();
        $oldPeriodIds = DB::table('finance_fiscal_periods')
            ->whereIn('fiscal_year_id', $gregorianYearIds)
            ->pluck('id')
            ->all();

        $stillReferenced = $oldPeriodIds !== [] && Schema::hasTable('finance_journal_entries')
            ? DB::table('finance_journal_entries')->whereIn('fiscal_period_id', $oldPeriodIds)->exists()
            : false;

        if (! $stillReferenced) {
            if ($oldPeriodIds !== []) {
                DB::table('finance_fiscal_periods')->whereIn('id', $oldPeriodIds)->delete();
            }
            DB::table('finance_fiscal_years')->whereIn('id', $gregorianYearIds)->delete();
        }
    }

    public function down(): void
    {
        // Non-destructive: do not drop Ethiopian fiscal years on rollback.
    }
};
