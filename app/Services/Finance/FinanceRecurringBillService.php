<?php

namespace App\Services\Finance;

use App\Enums\Finance\BillStatus;
use App\Models\FinanceBill;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class FinanceRecurringBillService
{
    public function __construct(
        private readonly FinanceBillService $bills,
    ) {}

    public function dueCount(?CarbonInterface $asOf = null): int
    {
        $cutoff = ($asOf ?? now())->toDateString();

        return FinanceBill::query()
            ->whereIn('billing_cycle', ['monthly', 'quarterly', 'yearly'])
            ->where('recurring_active', true)
            ->where('status', '!=', BillStatus::Void->value)
            ->whereNotNull('next_bill_date')
            ->whereDate('next_bill_date', '<=', $cutoff)
            ->where(function ($q): void {
                $q->whereNull('recurring_ends_on')
                    ->orWhereColumn('next_bill_date', '<=', 'recurring_ends_on');
            })
            ->count();
    }

    /**
     * Generate draft vendor bills for all active recurring bills due on or before $asOf.
     *
     * @return array{created: int, skipped: int, bill_ids: list<int>}
     */
    public function generateDueBills(User $actor, ?CarbonInterface $asOf = null): array
    {
        $cutoff = ($asOf ?? now())->toDateString();

        $dueIds = FinanceBill::query()
            ->whereIn('billing_cycle', ['monthly', 'quarterly', 'yearly'])
            ->where('recurring_active', true)
            ->where('status', '!=', BillStatus::Void->value)
            ->whereNotNull('next_bill_date')
            ->whereDate('next_bill_date', '<=', $cutoff)
            ->where(function ($q): void {
                $q->whereNull('recurring_ends_on')
                    ->orWhereColumn('next_bill_date', '<=', 'recurring_ends_on');
            })
            ->orderBy('next_bill_date')
            ->pluck('id')
            ->all();

        $created = 0;
        $skipped = 0;
        $billIds = [];

        foreach ($dueIds as $parentId) {
            try {
                $child = DB::transaction(function () use ($parentId, $cutoff, $actor): ?FinanceBill {
                    /** @var FinanceBill|null $parent */
                    $parent = FinanceBill::query()
                        ->with('items')
                        ->lockForUpdate()
                        ->find($parentId);

                    if ($parent === null
                        || ! $parent->recurring_active
                        || ! $parent->isRecurring()
                        || $parent->isVoid()
                        || $parent->next_bill_date === null
                        || $parent->next_bill_date->toDateString() > $cutoff) {
                        return null;
                    }

                    if ($parent->recurring_ends_on !== null && $parent->next_bill_date->gt($parent->recurring_ends_on)) {
                        $parent->update([
                            'next_bill_date' => null,
                            'recurring_active' => false,
                        ]);

                        return null;
                    }

                    $billDate = $parent->next_bill_date->copy();
                    $periodKey = $billDate->toDateString();

                    $alreadyGenerated = FinanceBill::query()
                        ->where('parent_bill_id', $parent->id)
                        ->where('billing_period_key', $periodKey)
                        ->exists();

                    if ($alreadyGenerated) {
                        $this->advanceNextBillDate($parent, $billDate);

                        return null;
                    }

                    $termsDays = ($parent->bill_date !== null && $parent->due_date !== null)
                        ? max(0, (int) $parent->bill_date->diffInDays($parent->due_date, false))
                        : 30;

                    $cycleLabel = ucfirst($parent->billing_cycle);
                    $notes = trim(
                        ($parent->notes ? $parent->notes."\n" : '')
                        ."Generated from recurring {$parent->billing_cycle} bill {$parent->bill_number} ({$cycleLabel} — {$billDate->format('M Y')})."
                    );

                    $child = $this->bills->createDraft([
                        'vendor_id' => $parent->vendor_id,
                        'vendor_reference' => $parent->vendor_reference
                            ? "{$parent->vendor_reference}-{$billDate->format('Ym')}"
                            : null,
                        'project_id' => $parent->project_id,
                        'cost_center_id' => $parent->cost_center_id,
                        'bill_date' => $billDate->toDateString(),
                        'due_date' => $billDate->copy()->addDays($termsDays)->toDateString(),
                        'currency' => $parent->currency ?: 'ETB',
                        'notes' => $notes,
                        'billing_cycle' => 'one_time',
                        'items' => $parent->items->map(fn ($item): array => [
                            'description' => $item->description,
                            'quantity' => (float) $item->quantity,
                            'unit_price' => (float) $item->unit_price,
                            'tax_rate_id' => $item->tax_rate_id,
                            'account_id' => $item->account_id,
                        ])->all(),
                    ], $actor);

                    $child->update([
                        'parent_bill_id' => $parent->id,
                        'billing_period_key' => $periodKey,
                    ]);

                    $this->advanceNextBillDate($parent, $billDate);

                    return $child;
                });

                if ($child !== null) {
                    $created++;
                    $billIds[] = $child->id;
                } else {
                    $skipped++;
                }
            } catch (QueryException $e) {
                if (str_contains(strtolower($e->getMessage()), 'unique') || $e->getCode() === '23000') {
                    $skipped++;

                    continue;
                }

                throw $e;
            }
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'bill_ids' => $billIds,
        ];
    }

    public static function nextDateForCycle(CarbonInterface $fromDate, string $cycle): ?string
    {
        return match ($cycle) {
            'monthly' => $fromDate->copy()->addMonthNoOverflow()->toDateString(),
            'quarterly' => $fromDate->copy()->addMonthsNoOverflow(3)->toDateString(),
            'yearly' => $fromDate->copy()->addYearNoOverflow()->toDateString(),
            default => null,
        };
    }

    private function advanceNextBillDate(FinanceBill $parent, CarbonInterface $billedDate): void
    {
        $next = self::nextDateForCycle($billedDate, $parent->billing_cycle);
        $active = true;

        if ($next === null || ($parent->recurring_ends_on !== null && $next > $parent->recurring_ends_on->toDateString())) {
            $next = null;
            $active = false;
        }

        $parent->update([
            'next_bill_date' => $next,
            'recurring_active' => $active,
        ]);
    }
}
