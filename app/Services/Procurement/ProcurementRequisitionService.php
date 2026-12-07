<?php

namespace App\Services\Procurement;

use App\Enums\Finance\AccountType;
use App\Enums\Procurement\PurchaseOrderStatus;
use App\Enums\Procurement\RequisitionPriority;
use App\Enums\Procurement\RequisitionStatus;
use App\Models\FinanceCostCenter;
use App\Models\FinanceCostCenterBudget;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceJournalLine;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Models\ProcurementRequisitionItem;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use App\Services\Finance\FinanceBudgetService;
use App\Services\IdSequenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProcurementRequisitionService
{
    public function __construct(
        private readonly IdSequenceService $ids,
        private readonly AuditTrail $audit,
        private readonly ProcurementNotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(array $data, User $actor): ProcurementRequisition
    {
        return DB::transaction(function () use ($data, $actor): ProcurementRequisition {
            $requisition = ProcurementRequisition::query()->create([
                'requisition_number' => $this->ids->next('procurement_requisition'),
                'title' => trim((string) $data['title']),
                'requested_by_user_id' => $actor->getKey(),
                'organizational_unit_id' => ! empty($data['organizational_unit_id']) ? (int) $data['organizational_unit_id'] : null,
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'preferred_vendor_id' => ! empty($data['preferred_vendor_id']) ? (int) $data['preferred_vendor_id'] : null,
                'needed_by_date' => ! empty($data['needed_by_date']) ? $data['needed_by_date'] : null,
                'priority' => $data['priority'] ?? RequisitionPriority::Normal->value,
                'currency' => strtoupper(trim((string) ($data['currency'] ?? 'ETB'))),
                'status' => RequisitionStatus::Draft->value,
                'justification' => isset($data['justification']) ? trim((string) $data['justification']) ?: null : null,
            ]);

            $this->syncItemsAndTotals($requisition, $data['items']);

            return $requisition->fresh(['items', 'requester', 'costCenter', 'project', 'preferredVendor']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(ProcurementRequisition $requisition, array $data): ProcurementRequisition
    {
        return DB::transaction(function () use ($requisition, $data): ProcurementRequisition {
            $locked = ProcurementRequisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'requisition' => 'Only draft purchase requisitions can be edited.',
                ]);
            }

            $locked->update([
                'title' => trim((string) $data['title']),
                'organizational_unit_id' => ! empty($data['organizational_unit_id']) ? (int) $data['organizational_unit_id'] : null,
                'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'preferred_vendor_id' => ! empty($data['preferred_vendor_id']) ? (int) $data['preferred_vendor_id'] : null,
                'needed_by_date' => ! empty($data['needed_by_date']) ? $data['needed_by_date'] : null,
                'priority' => $data['priority'] ?? $locked->priority->value,
                'currency' => strtoupper(trim((string) ($data['currency'] ?? $locked->currency ?? 'ETB'))),
                'justification' => isset($data['justification']) ? trim((string) $data['justification']) ?: null : null,
            ]);

            $this->syncItemsAndTotals($locked, $data['items']);

            return $locked->fresh(['items', 'requester', 'costCenter', 'project', 'preferredVendor']);
        });
    }

    public function submit(ProcurementRequisition $requisition, User $actor): ProcurementRequisition
    {
        return DB::transaction(function () use ($requisition, $actor): ProcurementRequisition {
            $locked = ProcurementRequisition::query()->lockForUpdate()->with('items')->findOrFail($requisition->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'requisition' => 'Only draft purchase requisitions can be submitted for approval.',
                ]);
            }

            if ($locked->items->isEmpty() || (float) $locked->estimated_total <= 0) {
                throw ValidationException::withMessages([
                    'requisition' => 'Requisition must contain at least one line item with a positive estimated total.',
                ]);
            }

            $locked->update([
                'status' => RequisitionStatus::Submitted->value,
                'submitted_at' => now(),
            ]);

            $this->audit->record(
                'procurement_requisition.submitted',
                $locked,
                ['status' => RequisitionStatus::Draft->value],
                ['status' => RequisitionStatus::Submitted->value],
                null,
                $actor,
            );

            $fresh = $locked->fresh();
            DB::afterCommit(fn () => $this->notifications->notifyRequisitionSubmitted($fresh));

            return $fresh;
        });
    }

    public function approve(ProcurementRequisition $requisition, User $actor): ProcurementRequisition
    {
        return DB::transaction(function () use ($requisition, $actor): ProcurementRequisition {
            $locked = ProcurementRequisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if (! $locked->isSubmitted()) {
                throw ValidationException::withMessages([
                    'requisition' => 'Only submitted purchase requisitions can be approved.',
                ]);
            }

            if ((int) $locked->requested_by_user_id === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'requisition' => 'Requesters cannot approve their own purchase requisitions.',
                ]);
            }

            $locked->update([
                'status' => RequisitionStatus::Approved->value,
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            $this->audit->record(
                'procurement_requisition.approved',
                $locked,
                ['status' => RequisitionStatus::Submitted->value],
                ['status' => RequisitionStatus::Approved->value, 'approved_by' => $actor->getKey()],
                null,
                $actor,
            );

            $fresh = $locked->fresh();
            DB::afterCommit(fn () => $this->notifications->notifyRequisitionApproved($fresh));

            return $fresh;
        });
    }

    public function reject(ProcurementRequisition $requisition, string $reason, User $actor): ProcurementRequisition
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'A rejection reason is required.',
            ]);
        }

        return DB::transaction(function () use ($requisition, $trimmedReason, $actor): ProcurementRequisition {
            $locked = ProcurementRequisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if (! $locked->isSubmitted()) {
                throw ValidationException::withMessages([
                    'requisition' => 'Only submitted purchase requisitions can be rejected.',
                ]);
            }

            if ((int) $locked->requested_by_user_id === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'requisition' => 'Requesters cannot reject their own purchase requisitions.',
                ]);
            }

            $locked->update([
                'status' => RequisitionStatus::Rejected->value,
                'rejected_by' => $actor->getKey(),
                'rejected_at' => now(),
                'rejection_reason' => $trimmedReason,
            ]);

            $this->audit->record(
                'procurement_requisition.rejected',
                $locked,
                ['status' => RequisitionStatus::Submitted->value],
                ['status' => RequisitionStatus::Rejected->value, 'rejection_reason' => $trimmedReason],
                null,
                $actor,
            );

            $fresh = $locked->fresh();
            DB::afterCommit(fn () => $this->notifications->notifyRequisitionRejected($fresh));

            return $fresh;
        });
    }

    public function cancel(ProcurementRequisition $requisition, ?string $reason, User $actor): ProcurementRequisition
    {
        return DB::transaction(function () use ($requisition, $reason, $actor): ProcurementRequisition {
            $locked = ProcurementRequisition::query()->lockForUpdate()->findOrFail($requisition->id);

            if (! in_array($locked->status, [RequisitionStatus::Draft, RequisitionStatus::Submitted], true)) {
                throw ValidationException::withMessages([
                    'requisition' => 'Only draft or submitted requisitions can be cancelled.',
                ]);
            }

            $previousStatus = $locked->status->value;
            $locked->update([
                'status' => RequisitionStatus::Cancelled->value,
                'rejection_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : $locked->rejection_reason,
            ]);

            $this->audit->record(
                'procurement_requisition.cancelled',
                $locked,
                ['status' => $previousStatus],
                ['status' => RequisitionStatus::Cancelled->value, 'reason' => $reason ? trim($reason) : null],
                null,
                $actor,
            );

            return $locked->fresh();
        });
    }

    /**
     * Compute real-time Cost Center budget impact for a requisition.
     *
     * @return array{
     *     cost_center_id: int,
     *     cost_center_code: string,
     *     cost_center_name: string,
     *     fiscal_label: string,
     *     currency: string,
     *     budget_amount: float|null,
     *     ytd_posted_spend: float,
     *     open_po_commitments: float,
     *     this_requisition_total: float,
     *     projected_total: float,
     *     remaining_after_pr: float|null,
     *     utilization_pct: float|null,
     *     will_exceed: bool
     * }|null
     */
    public function budgetImpact(ProcurementRequisition $requisition): ?array
    {
        if ($requisition->cost_center_id === null) {
            return null;
        }

        $cc = FinanceCostCenter::query()->find($requisition->cost_center_id);
        if ($cc === null) {
            return null;
        }

        $today = now()->toDateString();
        $activeYear = FinanceFiscalYear::query()
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->where('status', 'open')
            ->first();

        $activePeriod = $activeYear === null
            ? FinanceFiscalPeriod::query()
                ->whereDate('starts_on', '<=', $today)
                ->whereDate('ends_on', '>=', $today)
                ->where('status', 'open')
                ->first()
            : null;

        $budgetRow = $activeYear !== null
            ? FinanceCostCenterBudget::query()
                ->where('cost_center_id', $cc->id)
                ->where('fiscal_year_id', $activeYear->id)
                ->first()
            : ($activePeriod !== null
                ? FinanceCostCenterBudget::query()
                    ->where('cost_center_id', $cc->id)
                    ->where('fiscal_period_id', $activePeriod->id)
                    ->first()
                : null);

        $postedBatchBudgets = app(FinanceBudgetService::class)->postedTotalsByCostCenter(
            fiscalYearId: $activeYear?->id,
            startsOn: $activePeriod?->starts_on?->toDateString(),
            endsOn: $activePeriod?->ends_on?->toDateString(),
        );

        $effectiveBudget = $postedBatchBudgets[$cc->id]
            ?? (($activeYear !== null || $activePeriod !== null)
                ? ($budgetRow?->budget_amount ?? $cc->annual_budget)
                : $cc->annual_budget);

        $budgetAmount = $effectiveBudget !== null && (float) $effectiveBudget > 0
            ? round((float) $effectiveBudget, 2)
            : null;

        $yearPeriodIds = $activeYear !== null
            ? FinanceFiscalPeriod::query()->where('fiscal_year_id', $activeYear->id)->pluck('id')->all()
            : null;

        $year = now()->year;
        $ytdSpend = round((float) FinanceJournalLine::query()
            ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
            ->join('finance_accounts', 'finance_accounts.id', '=', 'finance_journal_lines.account_id')
            ->where('finance_journal_entries.status', 'posted')
            ->when(
                $yearPeriodIds !== null && $yearPeriodIds !== [],
                fn ($q) => $q->whereIn('finance_journal_entries.fiscal_period_id', $yearPeriodIds),
                fn ($q) => $q->when(
                    $activePeriod !== null,
                    fn ($sub) => $sub->where('finance_journal_entries.fiscal_period_id', $activePeriod->id),
                    fn ($sub) => $sub->whereYear('finance_journal_entries.entry_date', $year),
                ),
            )
            ->where('finance_journal_lines.cost_center_id', $cc->id)
            ->where('finance_accounts.type', AccountType::Expense->value)
            ->selectRaw('COALESCE(SUM(finance_journal_lines.debit - finance_journal_lines.credit), 0) as net')
            ->value('net'), 2);

        $openCommitments = round((float) ProcurementOrder::query()
            ->where('cost_center_id', $cc->id)
            ->whereIn('status', [
                PurchaseOrderStatus::Issued->value,
                PurchaseOrderStatus::PartiallyReceived->value,
                PurchaseOrderStatus::Received->value,
            ])
            ->sum('total'), 2);

        $thisTotal = round((float) $requisition->estimated_total, 2);
        $projected = round($ytdSpend + $openCommitments + $thisTotal, 2);
        $remaining = $budgetAmount !== null ? round($budgetAmount - $projected, 2) : null;
        $utilizationPct = $budgetAmount !== null && $budgetAmount > 0
            ? round(($projected / $budgetAmount) * 100, 1)
            : null;

        return [
            'cost_center_id' => $cc->id,
            'cost_center_code' => $cc->code,
            'cost_center_name' => $cc->name,
            'fiscal_label' => $activeYear?->name ?? $activePeriod?->name ?? "FY {$year}",
            'currency' => $cc->currency ?: $requisition->currency ?: 'ETB',
            'budget_amount' => $budgetAmount,
            'ytd_posted_spend' => $ytdSpend,
            'open_po_commitments' => $openCommitments,
            'this_requisition_total' => $thisTotal,
            'projected_total' => $projected,
            'remaining_after_pr' => $remaining,
            'utilization_pct' => $utilizationPct,
            'will_exceed' => $remaining !== null && $remaining < 0,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItemsAndTotals(ProcurementRequisition $requisition, array $items): void
    {
        $requisition->items()->delete();

        $total = 0.0;

        foreach (array_values($items) as $index => $row) {
            $qty = round((float) $row['quantity'], 2);
            $unitPrice = round((float) $row['estimated_unit_price'], 2);
            $lineTotal = round($qty * $unitPrice, 2);

            ProcurementRequisitionItem::query()->create([
                'requisition_id' => $requisition->id,
                'inventory_item_id' => ! empty($row['inventory_item_id']) ? (int) $row['inventory_item_id'] : null,
                'description' => trim((string) $row['description']),
                'quantity' => $qty,
                'unit_of_measure' => isset($row['unit_of_measure']) && trim((string) $row['unit_of_measure']) !== ''
                    ? trim((string) $row['unit_of_measure'])
                    : 'pcs',
                'estimated_unit_price' => $unitPrice,
                'estimated_line_total' => $lineTotal,
                'expense_account_id' => ! empty($row['expense_account_id']) ? (int) $row['expense_account_id'] : null,
                'notes' => isset($row['notes']) ? trim((string) $row['notes']) ?: null : null,
                'sort_order' => $index,
            ]);

            $total = round($total + $lineTotal, 2);
        }

        $requisition->update([
            'estimated_total' => $total,
        ]);
    }
}
