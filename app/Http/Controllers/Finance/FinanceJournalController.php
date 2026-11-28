<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceExpense;
use App\Models\FinanceFiscalPeriod;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceInvoice;
use App\Models\FinanceJournalEntry;
use App\Services\Finance\FinanceReportService;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FinanceJournalController extends Controller
{
    public function __construct(public FinanceReportService $reports) {}

    public function index(Request $request): Response
    {
        $rawPeriod = $request->filled('fiscal_period_id') ? (string) $request->input('fiscal_period_id') : '';
        $fiscalYearId = null;
        $fiscalPeriodId = null;

        if (str_starts_with($rawPeriod, 'year:')) {
            $fiscalYearId = (int) substr($rawPeriod, 5);
        } elseif ($rawPeriod !== '') {
            $fiscalPeriodId = (int) $rawPeriod;
        }

        $fromDate = $request->filled('from_date') ? (string) $request->input('from_date') : null;
        $toDate = $request->filled('to_date') ? (string) $request->input('to_date') : null;

        $fiscalPeriodOptions = [];
        $years = FinanceFiscalYear::query()
            ->with('periods')
            ->orderByDesc('starts_on')
            ->get();

        foreach ($years as $year) {
            $fiscalPeriodOptions[] = [
                'id' => "year:{$year->id}",
                'label' => "{$year->name} — Full Year ({$year->status->label()})",
            ];

            if ($year->periods->count() > 1) {
                foreach ($year->periods as $period) {
                    $fiscalPeriodOptions[] = [
                        'id' => (string) $period->id,
                        'label' => "↳ {$period->name} ({$period->status->label()})",
                    ];
                }
            }
        }

        // Include any standalone periods not linked to a fiscal year
        FinanceFiscalPeriod::query()
            ->whereNull('fiscal_year_id')
            ->orderByDesc('starts_on')
            ->get(['id', 'name', 'status'])
            ->each(function (FinanceFiscalPeriod $p) use (&$fiscalPeriodOptions): void {
                $fiscalPeriodOptions[] = [
                    'id' => (string) $p->id,
                    'label' => $p->name.' ('.$p->status->label().')',
                ];
            });

        $budgetScope = $request->query('budget_scope') === 'period' ? 'period' : 'year';

        return Inertia::render('finance/journals/index', [
            'summary' => $this->reports->ledgerSummary($fiscalPeriodId, $fromDate, $toDate, $fiscalYearId),
            'trial_balance' => $this->reports->trialBalance($fiscalPeriodId, $fromDate, $toDate, $fiscalYearId),
            'ar_aging' => $this->reports->arAging(),
            'ap_aging' => $this->reports->apAging(),
            'budget_vs_actual' => $this->reports->budgetVsActual($fiscalPeriodId, $fromDate, $toDate, $fiscalYearId, $budgetScope),
            'filters' => [
                'fiscal_period_id' => $rawPeriod,
                'from_date' => $fromDate ?? '',
                'to_date' => $toDate ?? '',
                'budget_scope' => $budgetScope,
            ],
            'fiscal_periods' => $fiscalPeriodOptions,
            'accounts' => FinanceAccount::query()
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a) => [
                    'id' => (string) $a->id,
                    'label' => $a->code.' — '.$a->name,
                ])
                ->values(),
            'source_options' => [
                ['value' => 'all', 'label' => 'All sources'],
                ['value' => 'invoice', 'label' => 'Customer Invoices'],
                ['value' => 'payment', 'label' => 'Invoice Payments'],
                ['value' => 'bill', 'label' => 'Vendor Bills'],
                ['value' => 'bill_payment', 'label' => 'Bill Payments'],
                ['value' => 'expense', 'label' => 'Expense Claims'],
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = FinanceJournalEntry::query()
            ->with(['fiscalPeriod:id,name', 'postedBy:id,name'])
            ->select('finance_journal_entries.*');

        if ($request->filled('fiscal_period_id')) {
            $rawPeriod = (string) $request->input('fiscal_period_id');
            if (str_starts_with($rawPeriod, 'year:')) {
                $yearId = (int) substr($rawPeriod, 5);
                $periodIds = FinanceFiscalPeriod::query()->where('fiscal_year_id', $yearId)->pluck('id')->all();
                $query->whereIn('fiscal_period_id', $periodIds);
            } else {
                $query->where('fiscal_period_id', (int) $rawPeriod);
            }
        }

        if ($request->filled('account_id')) {
            $accountId = (int) $request->input('account_id');
            $query->whereHas('lines', fn ($q) => $q->where('account_id', $accountId));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('entry_date', '>=', (string) $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('entry_date', '<=', (string) $request->input('to_date'));
        }

        if ($request->filled('source') && $request->input('source') !== 'all') {
            $referenceTypes = match ($request->input('source')) {
                'invoice' => ['invoice', 'invoice_void', 'credit_note'],
                'payment' => ['payment'],
                'bill' => ['bill', 'bill_void'],
                'bill_payment' => ['bill_payment'],
                'expense' => ['expense_approval', 'expense_payment'],
                default => null,
            };

            if ($referenceTypes !== null) {
                $query->whereIn('reference_type', $referenceTypes);
            }
        }

        return DataTables::eloquent($query)
            ->editColumn('entry_number', fn (FinanceJournalEntry $entry) => '<a href="'.e(route('finance.journals.show', $entry)).'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($entry->entry_number).'</a>')
            ->editColumn('entry_date', fn (FinanceJournalEntry $entry) => $entry->entry_date?->format('Y-m-d') ?? '—')
            ->addColumn('source_badge', function (FinanceJournalEntry $entry): string {
                $label = $this->sourceTypeLabel($entry->reference_type);

                return '<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">'.e($label).'</span>';
            })
            ->addColumn('fiscal_period', fn (FinanceJournalEntry $entry) => e($entry->fiscalPeriod?->name ?? '—'))
            ->editColumn('total_debit', fn (FinanceJournalEntry $entry) => '<span class="font-mono text-xs font-semibold">'.number_format((float) $entry->total_debit, 2).' '.e($entry->currency).'</span>')
            ->editColumn('total_credit', fn (FinanceJournalEntry $entry) => '<span class="font-mono text-xs font-semibold">'.number_format((float) $entry->total_credit, 2).' '.e($entry->currency).'</span>')
            ->addColumn('posted_by', fn (FinanceJournalEntry $entry) => e($entry->postedBy?->name ?? 'System'))
            ->addColumn('actions', fn (FinanceJournalEntry $entry) => DataTableHtml::actions([
                DataTableHtml::eyeLink(route('finance.journals.show', $entry), 'View journal entry'),
            ]))
            ->rawColumns(['entry_number', 'source_badge', 'total_debit', 'total_credit', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = FinanceJournalEntry::query()
            ->with(['fiscalPeriod:id,name', 'postedBy:id,name'])
            ->select('finance_journal_entries.*');

        if ($request->filled('fiscal_period_id')) {
            $rawPeriod = (string) $request->input('fiscal_period_id');
            if (str_starts_with($rawPeriod, 'year:')) {
                $yearId = (int) substr($rawPeriod, 5);
                $periodIds = FinanceFiscalPeriod::query()->where('fiscal_year_id', $yearId)->pluck('id')->all();
                $query->whereIn('fiscal_period_id', $periodIds);
            } else {
                $query->where('fiscal_period_id', (int) $rawPeriod);
            }
        }

        if ($request->filled('account_id')) {
            $accountId = (int) $request->input('account_id');
            $query->whereHas('lines', fn ($q) => $q->where('account_id', $accountId));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('entry_date', '>=', (string) $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('entry_date', '<=', (string) $request->input('to_date'));
        }

        if ($request->filled('source') && $request->input('source') !== 'all') {
            $referenceTypes = match ($request->input('source')) {
                'invoice' => ['invoice', 'invoice_void', 'credit_note'],
                'payment' => ['payment'],
                'bill' => ['bill', 'bill_void'],
                'bill_payment' => ['bill_payment'],
                'expense' => ['expense_approval', 'expense_payment'],
                default => null,
            };

            if ($referenceTypes !== null) {
                $query->whereIn('reference_type', $referenceTypes);
            }
        }

        $query->orderByDesc('entry_date')->orderByDesc('id');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'general-ledger-journals',
            sheetTitle: 'General Ledger',
            headers: ['Entry #', 'Entry Date', 'Source', 'Description', 'Fiscal Period', 'Total Debit', 'Total Credit', 'Currency', 'Posted By'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var FinanceJournalEntry $entry */
                $entry = $model;

                return [
                    $entry->entry_number,
                    $entry->entry_date ? EthiopianCalendar::formatForMode($entry->entry_date, $calendarMode) : '—',
                    $this->sourceTypeLabel($entry->reference_type),
                    $entry->description ?? '',
                    $entry->fiscalPeriod?->name ?? '—',
                    number_format((float) $entry->total_debit, 2, '.', ''),
                    number_format((float) $entry->total_credit, 2, '.', ''),
                    $entry->currency,
                    $entry->postedBy?->name ?? 'System',
                ];
            },
        );
    }

    public function show(FinanceJournalEntry $journalEntry): Response
    {
        $journalEntry->load([
            'lines.account:id,code,name,type',
            'lines.costCenter:id,code,name',
            'fiscalPeriod:id,name',
            'postedBy:id,name',
        ]);

        [$sourceLabel, $sourceUrl] = $this->resolveSourceLink($journalEntry);

        return Inertia::render('finance/journals/show', [
            'entry' => [
                'id' => $journalEntry->id,
                'entry_number' => $journalEntry->entry_number,
                'entry_date' => $journalEntry->entry_date?->format('Y-m-d'),
                'description' => $journalEntry->description,
                'currency' => $journalEntry->currency,
                'status' => $journalEntry->status,
                'total_debit' => (float) $journalEntry->total_debit,
                'total_credit' => (float) $journalEntry->total_credit,
                'fiscal_period' => $journalEntry->fiscalPeriod?->name,
                'posted_by' => $journalEntry->postedBy?->name ?? 'System',
                'posted_at' => $journalEntry->posted_at?->format('Y-m-d H:i'),
                'source_type' => $this->sourceTypeLabel($journalEntry->reference_type),
                'source_label' => $sourceLabel,
                'source_url' => $sourceUrl,
                'lines' => $journalEntry->lines->map(fn ($line) => [
                    'id' => $line->id,
                    'account_code' => $line->account?->code ?? '—',
                    'account_name' => $line->account?->name ?? '—',
                    'account_type' => $line->account?->type?->label() ?? '—',
                    'cost_center' => $line->costCenter ? ($line->costCenter->code.' — '.$line->costCenter->name) : null,
                    'description' => $line->description,
                    'debit' => (float) $line->debit,
                    'credit' => (float) $line->credit,
                ])->values(),
            ],
        ]);
    }

    private function sourceTypeLabel(?string $referenceType): string
    {
        return match ($referenceType) {
            'invoice' => 'Customer Invoice',
            'invoice_void' => 'Invoice Void Reversal',
            'credit_note' => 'Customer Credit Note',
            'payment' => 'Invoice Payment',
            'bill' => 'Vendor Bill',
            'bill_void' => 'Bill Void Reversal',
            'bill_payment' => 'Bill Payment',
            'expense_approval' => 'Expense Approval',
            'expense_payment' => 'Expense Reimbursement',
            default => 'Journal Entry',
        };
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveSourceLink(FinanceJournalEntry $entry): array
    {
        if (! $entry->reference_type || ! $entry->reference_id) {
            return [null, null];
        }

        if (in_array($entry->reference_type, ['invoice', 'invoice_void', 'credit_note', 'payment'], true)) {
            $invoice = FinanceInvoice::query()->find($entry->reference_id, ['id', 'invoice_number']);

            return $invoice
                ? [$invoice->invoice_number, route('finance.invoices.show', $invoice)]
                : [null, null];
        }

        if (in_array($entry->reference_type, ['bill', 'bill_void', 'bill_payment'], true)) {
            $bill = FinanceBill::query()->find($entry->reference_id, ['id', 'bill_number']);

            return $bill
                ? [$bill->bill_number, route('finance.bills.show', $bill)]
                : [null, null];
        }

        if (in_array($entry->reference_type, ['expense_approval', 'expense_payment'], true)) {
            $expense = FinanceExpense::query()->find($entry->reference_id, ['id', 'expense_number']);

            return $expense
                ? [$expense->expense_number, route('finance.expenses.show', $expense)]
                : [null, null];
        }

        return [null, null];
    }
}
