<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceBillPayment;
use App\Models\FinanceExpense;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinancePayment;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FinanceCashFlowController extends Controller
{
    public function index(Request $request): Response
    {
        $today = now()->toDateString();

        $fiscalYears = FinanceFiscalYear::query()
            ->orderByDesc('starts_on')
            ->get(['id', 'name', 'starts_on', 'ends_on'])
            ->map(function (FinanceFiscalYear $y) use ($today): array {
                $starts = $y->starts_on->toDateString();
                $ends = $y->ends_on->toDateString();

                return [
                    'id' => $y->id,
                    'name' => $y->name,
                    'starts_on' => $starts,
                    'ends_on' => $ends,
                    'is_current' => $starts <= $today && $ends >= $today,
                ];
            })
            ->all();

        $fiscalPeriods = FinanceFiscalPeriod::query()
            ->orderBy('starts_on')
            ->get(['id', 'fiscal_year_id', 'name', 'starts_on', 'ends_on'])
            ->map(function (FinanceFiscalPeriod $p) use ($today): array {
                $starts = $p->starts_on->toDateString();
                $ends = $p->ends_on->toDateString();

                return [
                    'id' => $p->id,
                    'fiscal_year_id' => $p->fiscal_year_id,
                    'name' => $p->name,
                    'starts_on' => $starts,
                    'ends_on' => $ends,
                    'is_current' => $starts <= $today && $ends >= $today,
                ];
            })
            ->all();

        $cashAccounts = FinanceAccount::query()
            ->where('type', AccountType::Asset->value)
            ->whereNotIn('code', ['1100', '1150', '1160'])
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (FinanceAccount $a): array => [
                'id' => $a->id,
                'label' => "{$a->code} — {$a->name}",
            ])
            ->all();

        $rows = $this->collectEntries($request);

        return Inertia::render('finance/cash-flow/index', [
            'summary' => $this->computeSummary($rows),
            'fiscal_years' => $fiscalYears,
            'fiscal_periods' => $fiscalPeriods,
            'cash_accounts' => $cashAccounts,
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $rows = $this->collectEntries($request);

        return response()->json($this->computeSummary($rows));
    }

    public function data(Request $request): JsonResponse
    {
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $rows = $this->collectEntries($request);

        return DataTables::collection($rows)
            ->editColumn('date', fn (array $r): string => '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($r['date'], $calendarMode)).'</span>')
            ->editColumn('direction_badge', fn (array $r): string => $r['direction'] === 'in'
                ? DataTableHtml::badge('Money In', 'success')
                : DataTableHtml::badge('Money Out', 'danger'))
            ->editColumn('source_label', fn (array $r): string => '<span class="text-xs font-medium text-foreground">'.e($r['source_label']).'</span>'
                .'<div class="font-mono text-[11px] text-muted-foreground">'.e($r['number']).'</div>')
            ->editColumn('counterparty', fn (array $r): string => '<span class="font-medium text-foreground">'.e($r['counterparty']).'</span>'
                .($r['reference'] ? '<div class="font-mono text-[11px] text-muted-foreground">Ref: '.e($r['reference']).'</div>' : ''))
            ->editColumn('account_label', fn (array $r): string => '<span class="font-mono text-xs text-muted-foreground">'.e($r['account_label']).'</span>')
            ->editColumn('amount_formatted', function (array $r): string {
                $prefix = $r['direction'] === 'in' ? '+' : '−';
                $color = $r['direction'] === 'in' ? 'text-emerald-700' : 'text-red-700';

                return '<span class="font-mono text-xs font-semibold '.$color.'">'.$prefix.e(number_format((float) $r['amount'], 2).' '.$r['currency']).'</span>';
            })
            ->addColumn('actions', fn (array $r): string => DataTableHtml::actions([
                DataTableHtml::eyeLink($r['link'], 'Open source document'),
            ]))
            ->rawColumns(['date', 'direction_badge', 'source_label', 'counterparty', 'account_label', 'amount_formatted', 'actions'])
            ->only(['date', 'direction_badge', 'source_label', 'counterparty', 'account_label', 'amount_formatted', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $models = $this->collectEntries($request)->map(function (array $row): Model {
            $model = new class extends Model
            {
                protected $guarded = [];
            };
            $model->forceFill($row);

            return $model;
        });

        return $exporter->stream(
            query: $models,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'finance-cash-flow',
            sheetTitle: 'Cash Flow',
            headers: ['Date', 'Direction', 'Type', 'Number', 'Counterparty', 'Reference', 'Account', 'Amount', 'Signed Amount', 'Currency'],
            rowMapper: function (Model $m) use ($calendarMode): array {
                $amount = round((float) $m->getAttribute('amount'), 2);
                $direction = (string) $m->getAttribute('direction');
                $signed = $direction === 'in' ? $amount : -$amount;

                return [
                    EthiopianCalendar::formatForMode((string) $m->getAttribute('date'), $calendarMode),
                    $direction === 'in' ? 'Money In' : 'Money Out',
                    (string) $m->getAttribute('source_label'),
                    (string) $m->getAttribute('number'),
                    (string) $m->getAttribute('counterparty'),
                    (string) ($m->getAttribute('reference') ?? ''),
                    (string) $m->getAttribute('account_label'),
                    number_format($amount, 2, '.', ''),
                    number_format($signed, 2, '.', ''),
                    (string) $m->getAttribute('currency'),
                ];
            },
        );
    }

    /**
     * Collect and filter unified cash movements (Money In & Money Out).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function collectEntries(Request $request): Collection
    {
        $direction = trim((string) $request->query('direction', 'all'));
        $source = trim((string) $request->query('source', 'all'));
        $accountId = $request->integer('account_id') ?: null;
        $periodId = $request->integer('fiscal_period_id') ?: null;
        $yearId = $request->integer('fiscal_year_id') ?: null;

        $period = $periodId !== null ? FinanceFiscalPeriod::query()->find($periodId) : null;
        $year = ($period === null && $yearId !== null) ? FinanceFiscalYear::query()->find($yearId) : null;

        $startDate = $period?->starts_on->toDateString() ?? $year?->starts_on->toDateString();
        $endDate = $period?->ends_on->toDateString() ?? $year?->ends_on->toDateString();

        $entries = collect();

        // 1. Money In: Customer Invoice Payments
        if (($direction === 'all' || $direction === 'in') && ($source === 'all' || $source === 'customer_payment')) {
            $payments = FinancePayment::query()
                ->with([
                    'invoice:id,invoice_number',
                    'customer.organization:id,name',
                    'customer.contact:id,first_name,last_name',
                    'depositAccount:id,code,name',
                ])
                ->where('amount', '>', 0)
                ->when($accountId !== null, fn ($q) => $q->where('deposit_account_id', $accountId))
                ->when($startDate !== null, fn ($q) => $q->whereDate('payment_date', '>=', $startDate))
                ->when($endDate !== null, fn ($q) => $q->whereDate('payment_date', '<=', $endDate))
                ->get();

            foreach ($payments as $p) {
                $customerName = $p->customer?->organization?->name
                    ?? $p->customer?->contact?->fullName()
                    ?? 'Customer';

                $entries->push([
                    'date' => $p->payment_date->toDateString(),
                    'sort_key' => $p->payment_date->toDateString().'-1-'.str_pad((string) $p->id, 10, '0', STR_PAD_LEFT),
                    'direction' => 'in',
                    'source' => 'customer_payment',
                    'source_label' => 'Customer Receipt',
                    'number' => $p->payment_number.($p->invoice ? " ({$p->invoice->invoice_number})" : ''),
                    'counterparty' => $customerName,
                    'reference' => $p->reference,
                    'account_label' => $p->depositAccount ? "{$p->depositAccount->code} — {$p->depositAccount->name}" : '—',
                    'amount' => round((float) $p->amount, 2),
                    'currency' => $p->currency ?: 'ETB',
                    'link' => $p->invoice_id ? "/finance/invoices/{$p->invoice_id}" : '/finance/invoices',
                ]);
            }
        }

        // 2. Money Out: Vendor Bill Payments
        if (($direction === 'all' || $direction === 'out') && ($source === 'all' || $source === 'vendor_payment')) {
            $billPayments = FinanceBillPayment::query()
                ->with(['bill:id,bill_number', 'vendor:id,name', 'paymentAccount:id,code,name'])
                ->where('amount', '>', 0)
                ->when($accountId !== null, fn ($q) => $q->where('payment_account_id', $accountId))
                ->when($startDate !== null, fn ($q) => $q->whereDate('payment_date', '>=', $startDate))
                ->when($endDate !== null, fn ($q) => $q->whereDate('payment_date', '<=', $endDate))
                ->get();

            foreach ($billPayments as $bp) {
                $entries->push([
                    'date' => $bp->payment_date->toDateString(),
                    'sort_key' => $bp->payment_date->toDateString().'-2-'.str_pad((string) $bp->id, 10, '0', STR_PAD_LEFT),
                    'direction' => 'out',
                    'source' => 'vendor_payment',
                    'source_label' => 'Vendor Bill Payment',
                    'number' => $bp->payment_number.($bp->bill ? " ({$bp->bill->bill_number})" : ''),
                    'counterparty' => $bp->vendor?->name ?? 'Vendor',
                    'reference' => $bp->reference,
                    'account_label' => $bp->paymentAccount ? "{$bp->paymentAccount->code} — {$bp->paymentAccount->name}" : '—',
                    'amount' => round((float) $bp->amount, 2),
                    'currency' => $bp->currency ?: 'ETB',
                    'link' => $bp->bill_id ? "/finance/bills/{$bp->bill_id}" : '/finance/bills',
                ]);
            }
        }

        // 3. Money Out: Reimbursed Employee Expenses
        if (($direction === 'all' || $direction === 'out') && ($source === 'all' || $source === 'expense')) {
            $expenses = FinanceExpense::query()
                ->with(['submitter:id,name', 'paymentAccount:id,code,name'])
                ->where('status', ExpenseStatus::Paid->value)
                ->where('amount', '>', 0)
                ->when($accountId !== null, fn ($q) => $q->where('payment_account_id', $accountId))
                ->get();

            foreach ($expenses as $exp) {
                $paidDate = ($exp->paid_at ?? $exp->expense_date)->toDateString();
                if ($startDate !== null && $paidDate < $startDate) {
                    continue;
                }
                if ($endDate !== null && $paidDate > $endDate) {
                    continue;
                }

                $entries->push([
                    'date' => $paidDate,
                    'sort_key' => $paidDate.'-3-'.str_pad((string) $exp->id, 10, '0', STR_PAD_LEFT),
                    'direction' => 'out',
                    'source' => 'expense',
                    'source_label' => 'Expense Reimbursement',
                    'number' => $exp->expense_number,
                    'counterparty' => $exp->submitter?->name ?? $exp->merchant ?? 'Employee',
                    'reference' => $exp->payment_reference ?: $exp->title,
                    'account_label' => $exp->paymentAccount ? "{$exp->paymentAccount->code} — {$exp->paymentAccount->name}" : '—',
                    'amount' => round((float) $exp->amount, 2),
                    'currency' => $exp->currency ?: 'ETB',
                    'link' => "/finance/expenses/{$exp->id}",
                ]);
            }
        }

        return $entries->sortByDesc('sort_key')->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{total_in: float, total_out: float, net_cash_flow: float, in_count: int, out_count: int, total_count: int}
     */
    private function computeSummary(Collection $rows): array
    {
        $inRows = $rows->where('direction', 'in');
        $outRows = $rows->where('direction', 'out');

        $totalIn = round((float) $inRows->sum('amount'), 2);
        $totalOut = round((float) $outRows->sum('amount'), 2);

        return [
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'net_cash_flow' => round($totalIn - $totalOut, 2),
            'in_count' => $inRows->count(),
            'out_count' => $outRows->count(),
            'total_count' => $rows->count(),
        ];
    }
}
