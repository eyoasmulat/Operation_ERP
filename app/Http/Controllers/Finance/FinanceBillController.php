<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\BillStatus;
use App\Enums\Finance\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceBillPaymentRequest;
use App\Http\Requests\Finance\FinanceBillRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceJournalEntry;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Models\Project;
use App\Services\Finance\FinanceBillService;
use App\Services\Finance\FinanceRecurringBillService;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FinanceBillController extends Controller
{
    public function __construct(
        private readonly FinanceBillService $bills,
        private readonly FinanceRecurringBillService $recurring,
    ) {}

    public function index(Request $request): Response
    {
        $today = now()->toDateString();
        $openStatuses = [BillStatus::Posted->value, BillStatus::PartiallyPaid->value, BillStatus::Overdue->value];

        $summary = [
            'draft_count' => FinanceBill::query()->where('status', BillStatus::Draft->value)->count(),
            'open_ap_total' => (float) FinanceBill::query()->whereIn('status', $openStatuses)->sum('balance_due'),
            'overdue_total' => (float) FinanceBill::query()
                ->whereIn('status', $openStatuses)
                ->whereDate('due_date', '<', $today)
                ->sum('balance_due'),
            'paid_total' => (float) FinanceBill::query()->where('status', BillStatus::Paid->value)->sum('total'),
        ];

        $fiscalYears = FinanceFiscalYear::query()
            ->orderByDesc('starts_on')
            ->get(['id', 'name', 'starts_on', 'ends_on', 'status'])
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
            ->get(['id', 'fiscal_year_id', 'name', 'starts_on', 'ends_on', 'status'])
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

        $recurringBills = FinanceBill::query()
            ->with('vendor:id,vendor_number,name')
            ->whereIn('billing_cycle', ['monthly', 'quarterly', 'yearly'])
            ->where('status', '!=', BillStatus::Void->value)
            ->orderByDesc('recurring_active')
            ->orderBy('next_bill_date')
            ->orderByDesc('id')
            ->get()
            ->map(function (FinanceBill $b) use ($today): array {
                $total = round((float) $b->total, 2);
                $monthlyEquivalent = match ($b->billing_cycle) {
                    'monthly' => $total,
                    'quarterly' => round($total / 3, 2),
                    'yearly' => round($total / 12, 2),
                    default => 0.0,
                };
                $nextDate = $b->next_bill_date?->toDateString();
                $endsOn = $b->recurring_ends_on?->toDateString();
                $isDueNow = (bool) $b->recurring_active
                    && $nextDate !== null
                    && $nextDate <= $today
                    && ($endsOn === null || $nextDate <= $endsOn);

                return [
                    'id' => $b->id,
                    'bill_number' => $b->bill_number,
                    'vendor_name' => $b->vendor?->name ?? '—',
                    'vendor_reference' => $b->vendor_reference,
                    'billing_cycle' => $b->billing_cycle,
                    'recurring_active' => (bool) $b->recurring_active,
                    'total' => $total,
                    'monthly_equivalent' => $monthlyEquivalent,
                    'currency' => $b->currency ?: 'ETB',
                    'bill_date' => $b->bill_date->toDateString(),
                    'next_bill_date' => $nextDate,
                    'recurring_ends_on' => $endsOn,
                    'is_due_now' => $isDueNow,
                ];
            })
            ->all();

        return Inertia::render('finance/bills/index', [
            'summary' => $summary,
            'due_recurring_count' => $this->recurring->dueCount(),
            'fiscal_years' => $fiscalYears,
            'fiscal_periods' => $fiscalPeriods,
            'recurring_bills' => $recurringBills,
            'status_options' => array_map(
                fn (BillStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                BillStatus::cases(),
            ),
            'can' => [
                'create' => $request->user()->can('create', FinanceBill::class),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }
        $periodId = $request->integer('fiscal_period_id') ?: null;
        $yearId = $request->integer('fiscal_year_id') ?: null;

        $period = $periodId !== null ? FinanceFiscalPeriod::query()->find($periodId) : null;
        $year = ($period === null && $yearId !== null) ? FinanceFiscalYear::query()->find($yearId) : null;

        $query = FinanceBill::query()
            ->with('vendor:id,vendor_number,name')
            ->when($statusFilter !== '' && $statusFilter !== 'all', function ($q) use ($statusFilter): void {
                if ($statusFilter === BillStatus::Overdue->value) {
                    $q->whereIn('status', [BillStatus::Posted->value, BillStatus::PartiallyPaid->value, BillStatus::Overdue->value])
                        ->whereDate('due_date', '<', now()->toDateString());
                } else {
                    $q->where('status', $statusFilter);
                }
            })
            ->when($period !== null, function ($q) use ($period): void {
                $q->whereDate('due_date', '>=', $period->starts_on->toDateString())
                    ->whereDate('due_date', '<=', $period->ends_on->toDateString());
            })
            ->when($year !== null, function ($q) use ($year): void {
                $q->whereDate('due_date', '>=', $year->starts_on->toDateString())
                    ->whereDate('due_date', '<=', $year->ends_on->toDateString());
            })
            ->orderByDesc('bill_date')
            ->orderByDesc('id');

        return DataTables::eloquent($query)
            ->editColumn('bill_number', function (FinanceBill $b): string {
                $cycleBadge = $b->isRecurring()
                    ? ' <span class="ml-1 inline-flex rounded bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold text-primary">'.e(ucfirst($b->billing_cycle)).($b->recurring_active ? '' : ' (Paused)').'</span>'
                    : '';

                return '<a data-inertia-link href="/finance/bills/'.$b->id.'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($b->bill_number).'</a>'
                    .$cycleBadge
                    .($b->vendor_reference ? '<div class="font-mono text-[11px] text-muted-foreground">Ref: '.e($b->vendor_reference).'</div>' : '');
            })
            ->addColumn('vendor_name', fn (FinanceBill $b): string => '<span class="font-medium text-foreground">'.e($b->vendor?->name ?? '—').'</span>')
            ->editColumn('bill_date', fn (FinanceBill $b): string => '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($b->bill_date, $calendarMode)).'</span>')
            ->editColumn('due_date', fn (FinanceBill $b): string => '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($b->due_date, $calendarMode)).'</span>')
            ->editColumn('total', fn (FinanceBill $b): string => '<span class="font-mono text-xs font-semibold">'.e(number_format((float) $b->total, 2).' '.$b->currency).'</span>')
            ->editColumn('balance_due', fn (FinanceBill $b): string => '<span class="font-mono text-xs font-semibold '.((float) $b->balance_due > 0 ? 'text-amber-700' : 'text-emerald-700').'">'.e(number_format((float) $b->balance_due, 2).' '.$b->currency).'</span>')
            ->addColumn('status_badge', function (FinanceBill $b): string {
                $effective = $b->effectiveStatus();

                return DataTableHtml::badge($effective->label(), $effective->tone());
            })
            ->addColumn('actions', fn (FinanceBill $b): string => DataTableHtml::actions([
                DataTableHtml::eyeLink("/finance/bills/{$b->id}", 'View vendor bill'),
            ]))
            ->rawColumns(['bill_number', 'vendor_name', 'bill_date', 'due_date', 'total', 'balance_due', 'status_badge', 'actions'])
            ->only(['bill_number', 'vendor_name', 'bill_date', 'due_date', 'total', 'balance_due', 'status_badge', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }
        $periodId = $request->integer('fiscal_period_id') ?: null;
        $yearId = $request->integer('fiscal_year_id') ?: null;
        $period = $periodId !== null ? FinanceFiscalPeriod::query()->find($periodId) : null;
        $year = ($period === null && $yearId !== null) ? FinanceFiscalYear::query()->find($yearId) : null;

        $query = FinanceBill::query()
            ->with('vendor:id,vendor_number,name')
            ->when($statusFilter !== '' && $statusFilter !== 'all', function ($q) use ($statusFilter): void {
                if ($statusFilter === BillStatus::Overdue->value) {
                    $q->whereIn('status', [BillStatus::Posted->value, BillStatus::PartiallyPaid->value, BillStatus::Overdue->value])
                        ->whereDate('due_date', '<', now()->toDateString());
                } else {
                    $q->where('status', $statusFilter);
                }
            })
            ->when($period !== null, function ($q) use ($period): void {
                $q->whereDate('due_date', '>=', $period->starts_on->toDateString())
                    ->whereDate('due_date', '<=', $period->ends_on->toDateString());
            })
            ->when($year !== null, function ($q) use ($year): void {
                $q->whereDate('due_date', '>=', $year->starts_on->toDateString())
                    ->whereDate('due_date', '<=', $year->ends_on->toDateString());
            })
            ->orderByDesc('bill_date')
            ->orderByDesc('id');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'vendor-bills',
            sheetTitle: 'Vendor Bills',
            headers: ['Bill #', 'Vendor', 'Vendor Ref', 'Bill Date', 'Due Date', 'Schedule', 'Subtotal', 'Tax', 'Total', 'Balance Due', 'Currency', 'Status'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var FinanceBill $b */
                $b = $model;

                return [
                    $b->bill_number,
                    $b->vendor?->name ?? '—',
                    $b->vendor_reference ?? '',
                    EthiopianCalendar::formatForMode($b->bill_date, $calendarMode),
                    EthiopianCalendar::formatForMode($b->due_date, $calendarMode),
                    ucfirst($b->billing_cycle ?: 'one_time'),
                    number_format((float) $b->subtotal, 2, '.', ''),
                    number_format((float) $b->tax_total, 2, '.', ''),
                    number_format((float) $b->total, 2, '.', ''),
                    number_format((float) $b->balance_due, 2, '.', ''),
                    $b->currency,
                    $b->effectiveStatus()->label(),
                ];
            },
        );
    }

    public function recurringData(Request $request): JsonResponse
    {
        $today = now()->toDateString();
        $canCreate = $request->user()->can('create', FinanceBill::class);
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = $this->filteredRecurringBillsQuery($request, $today);

        return DataTables::eloquent($query)
            ->editColumn('bill_number', fn (FinanceBill $b): string => '<a data-inertia-link href="/finance/bills/'.$b->id.'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($b->bill_number).'</a>'
                .($b->vendor_reference ? '<div class="font-mono text-[11px] text-muted-foreground">Ref: '.e($b->vendor_reference).'</div>' : ''))
            ->addColumn('vendor_name', fn (FinanceBill $b): string => '<span class="font-medium text-foreground">'.e($b->vendor?->name ?? '—').'</span>')
            ->editColumn('billing_cycle', fn (FinanceBill $b): string => DataTableHtml::badge(ucfirst($b->billing_cycle), 'slate'))
            ->editColumn('total', function (FinanceBill $b): string {
                $total = round((float) $b->total, 2);
                $monthly = match ($b->billing_cycle) {
                    'quarterly' => round($total / 3, 2),
                    'yearly' => round($total / 12, 2),
                    default => $total,
                };
                $sub = $b->billing_cycle !== 'monthly'
                    ? '<div class="font-mono text-[11px] text-muted-foreground">≈ '.e(number_format($monthly, 2).' '.$b->currency).'/mo</div>'
                    : '';

                return '<div class="font-mono text-xs font-semibold text-foreground">'.e(number_format($total, 2).' '.$b->currency).'</div>'.$sub;
            })
            ->editColumn('next_bill_date', function (FinanceBill $b) use ($today, $calendarMode): string {
                $nextDate = $b->next_bill_date?->toDateString();
                $endsOn = $b->recurring_ends_on?->toDateString();
                $isDue = (bool) $b->recurring_active
                    && $nextDate !== null
                    && $nextDate <= $today
                    && ($endsOn === null || $nextDate <= $endsOn);

                $formatted = $nextDate !== null ? EthiopianCalendar::formatForMode($nextDate, $calendarMode) : '—';
                $dueBadge = $isDue ? ' <span class="ml-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Due Now</span>' : '';
                $endsLine = $endsOn !== null
                    ? '<div class="text-[11px] text-muted-foreground">Ends '.e(EthiopianCalendar::formatForMode($endsOn, $calendarMode)).'</div>'
                    : '';

                return '<span class="font-mono text-xs text-foreground">'.e($formatted).'</span>'.$dueBadge.$endsLine;
            })
            ->addColumn('recurring_status', fn (FinanceBill $b): string => DataTableHtml::badge($b->recurring_active ? 'Active' : 'Paused', $b->recurring_active ? 'green' : 'amber'))
            ->addColumn('actions', function (FinanceBill $b) use ($canCreate): string {
                if (! $canCreate) {
                    return '';
                }

                $btn = $b->recurring_active
                    ? DataTableHtml::deactivateAction(['id' => $b->id], 'Pause schedule')
                    : DataTableHtml::activateAction(['id' => $b->id], 'Resume schedule');

                return DataTableHtml::actions([$btn]);
            })
            ->rawColumns(['bill_number', 'vendor_name', 'billing_cycle', 'total', 'next_bill_date', 'recurring_status', 'actions'])
            ->only(['bill_number', 'vendor_name', 'billing_cycle', 'total', 'next_bill_date', 'recurring_status', 'actions'])
            ->toJson();
    }

    public function recurringExport(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $today = now()->toDateString();
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = $this->filteredRecurringBillsQuery($request, $today);

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'recurring-vendor-bills',
            sheetTitle: 'Recurring Vendor Bills',
            headers: ['Template Bill #', 'Vendor', 'Vendor Ref', 'Cycle', 'Amount', 'Currency', 'Next Bill Date', 'Ends On', 'Schedule Status'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var FinanceBill $b */
                $b = $model;

                return [
                    $b->bill_number,
                    $b->vendor?->name ?? '—',
                    $b->vendor_reference ?? '',
                    ucfirst($b->billing_cycle),
                    number_format((float) $b->total, 2, '.', ''),
                    $b->currency,
                    $b->next_bill_date ? EthiopianCalendar::formatForMode($b->next_bill_date, $calendarMode) : '',
                    $b->recurring_ends_on ? EthiopianCalendar::formatForMode($b->recurring_ends_on, $calendarMode) : '',
                    $b->recurring_active ? 'Active' : 'Paused',
                ];
            },
        );
    }

    /**
     * @return Builder<FinanceBill>
     */
    private function filteredRecurringBillsQuery(Request $request, string $today): Builder
    {
        $cycle = trim((string) $request->query('billing_cycle', 'all'));
        $recStatus = trim((string) $request->query('recurring_status', 'all'));
        $recPeriod = trim((string) $request->query('recurring_period', 'all'));
        $yearId = $request->integer('fiscal_year_id') ?: null;

        $period = ($recPeriod !== '' && $recPeriod !== 'all' && $recPeriod !== 'due_now')
            ? FinanceFiscalPeriod::query()->find((int) $recPeriod)
            : null;
        $year = ($period === null && $recPeriod !== 'due_now' && $yearId !== null)
            ? FinanceFiscalYear::query()->find($yearId)
            : null;

        return FinanceBill::query()
            ->with('vendor:id,vendor_number,name')
            ->whereIn('billing_cycle', ['monthly', 'quarterly', 'yearly'])
            ->where('status', '!=', BillStatus::Void->value)
            ->when($cycle !== '' && $cycle !== 'all', fn ($q) => $q->where('billing_cycle', $cycle))
            ->when($recStatus === 'active', fn ($q) => $q->where('recurring_active', true))
            ->when($recStatus === 'paused', fn ($q) => $q->where('recurring_active', false))
            ->when($recPeriod === 'due_now', function ($q) use ($today): void {
                $q->where('recurring_active', true)
                    ->whereNotNull('next_bill_date')
                    ->whereDate('next_bill_date', '<=', $today)
                    ->where(fn ($sub) => $sub->whereNull('recurring_ends_on')->orWhereColumn('next_bill_date', '<=', 'recurring_ends_on'));
            })
            ->when($period !== null, function ($q) use ($period): void {
                $q->whereDate('next_bill_date', '>=', $period->starts_on->toDateString())
                    ->whereDate('next_bill_date', '<=', $period->ends_on->toDateString());
            })
            ->when($year !== null, function ($q) use ($year): void {
                $q->whereDate('next_bill_date', '>=', $year->starts_on->toDateString())
                    ->whereDate('next_bill_date', '<=', $year->ends_on->toDateString());
            })
            ->orderByDesc('recurring_active')
            ->orderBy('next_bill_date')
            ->orderByDesc('id');
    }

    public function create(Request $request): Response
    {
        return Inertia::render('finance/bills/form', [
            'bill' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(FinanceBillRequest $request): RedirectResponse
    {
        $bill = $this->bills->createDraft($request->validated(), $request->user());

        return redirect()
            ->route('finance.bills.show', $bill)
            ->with('status', "Draft vendor bill {$bill->bill_number} created.");
    }

    public function generateRecurring(Request $request): RedirectResponse
    {
        $result = $this->recurring->generateDueBills($request->user());

        if ($result['created'] === 0) {
            return back()->with('status', 'No due recurring vendor bills found to generate.');
        }

        return back()->with('status', "Generated {$result['created']} draft recurring vendor bill(s). Review and post them below.");
    }

    public function toggleRecurring(Request $request, FinanceBill $bill): RedirectResponse
    {
        if (! $bill->isRecurring()) {
            return back()->with('error', 'Only recurring vendor bills can be paused or resumed.');
        }

        $nextActive = ! $bill->recurring_active;
        $bill->update(['recurring_active' => $nextActive]);

        $label = $nextActive ? 'resumed' : 'paused';

        return back()->with('status', "Recurring schedule for {$bill->bill_number} {$label}.");
    }

    public function show(Request $request, FinanceBill $bill): Response
    {
        $actor = $request->user();
        $bill->load([
            'vendor:id,vendor_number,name,tax_id',
            'project:id,project_number,name',
            'costCenter:id,code,name',
            'items.taxRate:id,code,name',
            'items.account:id,code,name',
            'payments.paymentAccount:id,code,name',
            'payments.recordedBy:id,name',
            'creator:id,name',
        ]);

        $journalEntries = FinanceJournalEntry::query()
            ->where(function ($q) use ($bill): void {
                $q->where(function ($sub) use ($bill): void {
                    $sub->whereIn('reference_type', ['bill', 'bill_payment', 'bill_void'])
                        ->where('reference_id', $bill->id);
                })->when($bill->journal_entry_id, fn ($sub) => $sub->orWhere('id', $bill->journal_entry_id));
            })
            ->with('lines.account:id,code,name')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (FinanceJournalEntry $j): array => [
                'id' => $j->id,
                'entry_number' => $j->entry_number,
                'entry_date' => $j->entry_date->toDateString(),
                'description' => $j->description,
                'total_debit' => (float) $j->total_debit,
                'total_credit' => (float) $j->total_credit,
                'lines' => $j->lines->map(fn ($l): array => [
                    'id' => $l->id,
                    'account' => $l->account ? "{$l->account->code} — {$l->account->name}" : '—',
                    'description' => $l->description,
                    'debit' => (float) $l->debit,
                    'credit' => (float) $l->credit,
                ])->all(),
            ])
            ->all();

        $effective = $bill->effectiveStatus();

        return Inertia::render('finance/bills/show', [
            'bill' => [
                'id' => $bill->id,
                'bill_number' => $bill->bill_number,
                'vendor_reference' => $bill->vendor_reference,
                'vendor_name' => $bill->vendor ? "{$bill->vendor->name} ({$bill->vendor->vendor_number})" : '—',
                'vendor_tax_id' => $bill->vendor?->tax_id,
                'project_label' => $bill->project ? ($bill->project->project_number ? "{$bill->project->project_number} — {$bill->project->name}" : $bill->project->name) : null,
                'cost_center_label' => $bill->costCenter ? "{$bill->costCenter->code} — {$bill->costCenter->name}" : null,
                'bill_date' => $bill->bill_date->toDateString(),
                'due_date' => $bill->due_date->toDateString(),
                'billing_cycle' => $bill->billing_cycle ?: 'one_time',
                'is_recurring' => $bill->isRecurring(),
                'recurring_active' => (bool) $bill->recurring_active,
                'next_bill_date' => $bill->next_bill_date?->toDateString(),
                'recurring_ends_on' => $bill->recurring_ends_on?->toDateString(),
                'status' => $effective->value,
                'status_label' => $effective->label(),
                'currency' => $bill->currency,
                'subtotal' => (float) $bill->subtotal,
                'tax_total' => (float) $bill->tax_total,
                'total' => (float) $bill->total,
                'amount_paid' => (float) $bill->amount_paid,
                'balance_due' => (float) $bill->balance_due,
                'notes' => $bill->notes,
                'posted_at' => $bill->posted_at?->format('Y-m-d H:i'),
                'voided_at' => $bill->voided_at?->format('Y-m-d H:i'),
                'void_reason' => $bill->void_reason,
                'created_by' => $bill->creator?->name,
                'items' => $bill->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'tax_label' => $item->taxRate ? "{$item->taxRate->code} ({$item->tax_rate_snapshot}%)" : ((float) $item->tax_rate_snapshot > 0 ? "{$item->tax_rate_snapshot}%" : 'None'),
                    'account_label' => $item->account ? "{$item->account->code} — {$item->account->name}" : '5000 — Operating Expenses',
                    'line_subtotal' => (float) $item->line_subtotal,
                    'line_tax' => (float) $item->line_tax,
                    'line_total' => (float) $item->line_total,
                ])->all(),
                'payments' => $bill->payments->map(fn ($p): array => [
                    'id' => $p->id,
                    'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date->toDateString(),
                    'amount' => (float) $p->amount,
                    'withholding_amount' => (float) $p->withholding_amount,
                    'currency' => $p->currency,
                    'payment_method_label' => $p->payment_method->label(),
                    'reference' => $p->reference,
                    'withholding_reference' => $p->withholding_reference,
                    'payment_account' => $p->paymentAccount ? "{$p->paymentAccount->code} — {$p->paymentAccount->name}" : '—',
                    'recorded_by' => $p->recordedBy?->name,
                ])->all(),
            ],
            'journal_entries' => $journalEntries,
            'payment_methods' => array_map(
                fn (PaymentMethod $m): array => ['value' => $m->value, 'label' => $m->label()],
                PaymentMethod::cases(),
            ),
            'payment_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Asset->value)
                ->whereNotIn('code', ['1100', '1150', '1160'])
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
            'can' => [
                'update' => $actor->can('update', $bill),
                'post' => $actor->can('post', $bill),
                'record_payment' => $actor->can('recordPayment', $bill),
                'void' => $actor->can('void', $bill),
                'toggle_recurring' => $bill->isRecurring() && ! $bill->isVoid() && $actor->can('create', FinanceBill::class),
            ],
        ]);
    }

    public function edit(Request $request, FinanceBill $bill): Response
    {
        $bill->load('items');

        return Inertia::render('finance/bills/form', [
            'bill' => [
                'id' => $bill->id,
                'bill_number' => $bill->bill_number,
                'vendor_id' => $bill->vendor_id,
                'vendor_reference' => $bill->vendor_reference ?? '',
                'project_id' => $bill->project_id,
                'cost_center_id' => $bill->cost_center_id,
                'bill_date' => $bill->bill_date->toDateString(),
                'due_date' => $bill->due_date->toDateString(),
                'billing_cycle' => $bill->billing_cycle ?: 'one_time',
                'next_bill_date' => $bill->next_bill_date?->toDateString() ?? '',
                'recurring_ends_on' => $bill->recurring_ends_on?->toDateString() ?? '',
                'currency' => $bill->currency,
                'notes' => $bill->notes ?? '',
                'items' => $bill->items->map(fn ($item): array => [
                    'description' => $item->description,
                    'quantity' => (string) (float) $item->quantity,
                    'unit_price' => (string) (float) $item->unit_price,
                    'tax_rate_id' => $item->tax_rate_id ? (string) $item->tax_rate_id : '',
                    'account_id' => $item->account_id ? (string) $item->account_id : '',
                ])->all(),
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(FinanceBillRequest $request, FinanceBill $bill): RedirectResponse
    {
        $updated = $this->bills->updateDraft($bill, $request->validated());

        return redirect()
            ->route('finance.bills.show', $updated)
            ->with('status', "Vendor bill {$updated->bill_number} updated.");
    }

    public function post(Request $request, FinanceBill $bill): RedirectResponse
    {
        $posted = $this->bills->post($bill, $request->user());

        return back()->with('status', "Vendor bill {$posted->bill_number} posted to Accounts Payable.");
    }

    public function recordPayment(FinanceBillPaymentRequest $request, FinanceBill $bill): RedirectResponse
    {
        $payment = $this->bills->recordPayment($bill, $request->validated(), $request->user());

        return back()->with('status', "Bill payment {$payment->payment_number} recorded.");
    }

    public function void(Request $request, FinanceBill $bill): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $voided = $this->bills->void($bill, (string) $data['reason'], $request->user());

        return back()->with('status', "Vendor bill {$voided->bill_number} voided.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'vendors' => FinanceVendor::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'vendor_number', 'name', 'payment_terms_days', 'currency', 'default_expense_account_id'])
                ->map(fn (FinanceVendor $v): array => [
                    'id' => $v->id,
                    'label' => "{$v->name} ({$v->vendor_number})",
                    'payment_terms_days' => $v->payment_terms_days,
                    'currency' => $v->currency,
                    'default_expense_account_id' => $v->default_expense_account_id,
                ])
                ->all(),
            'projects' => Project::query()
                ->orderBy('name')
                ->limit(300)
                ->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p): array => [
                    'id' => $p->id,
                    'label' => $p->project_number ? "{$p->project_number} — {$p->name}" : $p->name,
                ])
                ->all(),
            'cost_centers' => FinanceCostCenter::query()
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceCostCenter $c): array => ['id' => $c->id, 'label' => "{$c->code} — {$c->name}"])
                ->all(),
            'tax_rates' => FinanceTaxRate::query()
                ->active()
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'rate'])
                ->map(fn (FinanceTaxRate $t): array => [
                    'id' => $t->id,
                    'label' => "{$t->code} — {$t->name} (".rtrim(rtrim((string) $t->rate, '0'), '.').'%)',
                    'rate' => (float) $t->rate,
                ])
                ->all(),
            'expense_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Expense->value)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
        ];
    }
}
