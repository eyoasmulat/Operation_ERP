<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceExpenseRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceExpense;
use App\Models\FinanceExpenseCategory;
use App\Models\FinanceJournalEntry;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Rules\OpenFiscalPeriodDate;
use App\Services\Finance\FinanceExpenseService;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FinanceExpenseController extends Controller
{
    public function __construct(
        private readonly FinanceExpenseService $expenses,
    ) {}

    public function index(Request $request): Response
    {
        $summary = [
            'pending_count' => FinanceExpense::query()->where('status', ExpenseStatus::Submitted->value)->count(),
            'pending_total' => (float) FinanceExpense::query()->where('status', ExpenseStatus::Submitted->value)->sum('amount'),
            'approved_unpaid_total' => (float) FinanceExpense::query()->where('status', ExpenseStatus::Approved->value)->sum('amount'),
            'paid_total' => (float) FinanceExpense::query()->where('status', ExpenseStatus::Paid->value)->sum('amount'),
        ];

        return Inertia::render('finance/expenses/index', [
            'summary' => $summary,
            'status_options' => array_map(
                fn (ExpenseStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                ExpenseStatus::cases(),
            ),
            'can' => [
                'create' => $request->user()->can('create', FinanceExpense::class),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));

        $query = FinanceExpense::query()
            ->with(['submitter:id,name', 'organizationalUnit:id,name', 'costCenter:id,code,name', 'expenseCategory:id,code,name'])
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->orderByDesc('expense_date')
            ->orderByDesc('id');

        return DataTables::eloquent($query)
            ->editColumn('expense_number', fn (FinanceExpense $e): string => '<a data-inertia-link href="/finance/expenses/'.$e->id.'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($e->expense_number).'</a>')
            ->editColumn('title', fn (FinanceExpense $e): string => '<span class="font-medium text-foreground">'.e($e->title).'</span>'
                .($e->merchant ? '<div class="text-xs text-muted-foreground">'.e($e->merchant).'</div>' : ''))
            ->addColumn('submitter_name', fn (FinanceExpense $e): string => '<span class="text-xs text-foreground">'.e($e->submitter?->name ?? '—').'</span>')
            ->editColumn('category', fn (FinanceExpense $e): string => '<span class="text-xs text-muted-foreground">'.e($e->categoryLabel()).'</span>')
            ->editColumn('expense_date', fn (FinanceExpense $e): string => '<span class="font-mono text-xs text-muted-foreground">'.e($e->expense_date->toDateString()).'</span>')
            ->editColumn('amount', fn (FinanceExpense $e): string => '<span class="font-mono text-xs font-semibold">'.e(number_format((float) $e->amount, 2).' '.$e->currency).'</span>')
            ->addColumn('status_badge', fn (FinanceExpense $e): string => DataTableHtml::badge($e->status->label(), $e->status->tone()))
            ->addColumn('actions', fn (FinanceExpense $e): string => DataTableHtml::actions([
                DataTableHtml::eyeLink("/finance/expenses/{$e->id}", 'View expense claim'),
            ]))
            ->rawColumns(['expense_number', 'title', 'submitter_name', 'category', 'expense_date', 'amount', 'status_badge', 'actions'])
            ->only(['expense_number', 'title', 'submitter_name', 'category', 'expense_date', 'amount', 'status_badge', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = FinanceExpense::query()
            ->with(['submitter:id,name', 'costCenter:id,code,name', 'expenseCategory:id,code,name'])
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->orderByDesc('expense_date')
            ->orderByDesc('id');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'finance-expenses',
            sheetTitle: 'Expenses',
            headers: ['Expense #', 'Title', 'Merchant', 'Submitted By', 'Category', 'Cost Center', 'Expense Date', 'Amount', 'Currency', 'Status'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var FinanceExpense $e */
                $e = $model;

                return [
                    $e->expense_number,
                    $e->title,
                    $e->merchant ?? '',
                    $e->submitter?->name ?? '—',
                    $e->categoryLabel(),
                    $e->costCenter ? "{$e->costCenter->code} — {$e->costCenter->name}" : '',
                    EthiopianCalendar::formatForMode($e->expense_date, $calendarMode),
                    number_format((float) $e->amount, 2, '.', ''),
                    $e->currency,
                    $e->status->label(),
                ];
            },
        );
    }

    public function create(Request $request): Response
    {
        return Inertia::render('finance/expenses/create', [
            'categories' => FinanceExpenseCategory::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'default_account_id'])
                ->map(fn (FinanceExpenseCategory $c): array => [
                    'id' => $c->id,
                    'label' => "{$c->name} ({$c->code})",
                    'default_account_id' => $c->default_account_id,
                ])
                ->all(),
            'expense_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Expense->value)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
            'unit_options' => OrganizationalUnit::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (OrganizationalUnit $u): array => ['id' => $u->id, 'label' => $u->name])
                ->all(),
            'project_options' => Project::query()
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
        ]);
    }

    public function store(FinanceExpenseRequest $request): RedirectResponse
    {
        $expense = $this->expenses->submit(
            $request->validated(),
            $request->file('receipt'),
            $request->user(),
        );

        return redirect()
            ->route('finance.expenses.show', $expense)
            ->with('status', "Expense claim {$expense->expense_number} submitted for approval.");
    }

    public function show(Request $request, FinanceExpense $expense): Response
    {
        $actor = $request->user();
        $expense->load([
            'submitter:id,name',
            'organizationalUnit:id,name',
            'project:id,project_number,name',
            'costCenter:id,code,name',
            'expenseCategory:id,code,name',
            'expenseAccount:id,code,name',
            'paymentAccount:id,code,name',
            'approver:id,name',
            'rejecter:id,name',
            'payer:id,name',
        ]);

        $journalIds = array_values(array_filter([
            $expense->approval_journal_entry_id,
            $expense->payment_journal_entry_id,
        ]));

        $journalEntries = $journalIds === []
            ? []
            : FinanceJournalEntry::query()
                ->whereIn('id', $journalIds)
                ->with('lines.account:id,code,name')
                ->orderByDesc('entry_date')
                ->orderByDesc('id')
                ->get()
                ->map(fn (FinanceJournalEntry $j): array => [
                    'id' => $j->id,
                    'entry_number' => $j->entry_number,
                    'entry_date' => $j->entry_date->toDateString(),
                    'description' => $j->description,
                    'lines' => $j->lines->map(fn ($l): array => [
                        'id' => $l->id,
                        'account' => $l->account ? "{$l->account->code} — {$l->account->name}" : '—',
                        'debit' => (float) $l->debit,
                        'credit' => (float) $l->credit,
                    ])->all(),
                ])
                ->all();

        return Inertia::render('finance/expenses/show', [
            'expense' => [
                'id' => $expense->id,
                'expense_number' => $expense->expense_number,
                'title' => $expense->title,
                'category_label' => $expense->categoryLabel(),
                'expense_date' => $expense->expense_date->toDateString(),
                'amount' => (float) $expense->amount,
                'currency' => $expense->currency,
                'status' => $expense->status->value,
                'status_label' => $expense->status->label(),
                'merchant' => $expense->merchant,
                'description' => $expense->description,
                'submitter_name' => $expense->submitter?->name,
                'unit_label' => $expense->organizationalUnit?->name,
                'project_label' => $expense->project ? ($expense->project->project_number ? "{$expense->project->project_number} — {$expense->project->name}" : $expense->project->name) : null,
                'cost_center_label' => $expense->costCenter ? "{$expense->costCenter->code} — {$expense->costCenter->name}" : null,
                'expense_account_label' => $expense->expenseAccount ? "{$expense->expenseAccount->code} — {$expense->expenseAccount->name}" : '5000 — Operating Expenses',
                'has_receipt' => filled($expense->receipt_path),
                'receipt_name' => $expense->receipt_name,
                'approved_by' => $expense->approver?->name,
                'approved_at' => $expense->approved_at?->format('Y-m-d H:i'),
                'rejected_by' => $expense->rejecter?->name,
                'rejected_at' => $expense->rejected_at?->format('Y-m-d H:i'),
                'rejection_reason' => $expense->rejection_reason,
                'paid_by' => $expense->payer?->name,
                'paid_at' => $expense->paid_at?->format('Y-m-d H:i'),
                'payment_reference' => $expense->payment_reference,
                'payment_account_label' => $expense->paymentAccount ? "{$expense->paymentAccount->code} — {$expense->paymentAccount->name}" : null,
            ],
            'journal_entries' => $journalEntries,
            'payment_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Asset->value)
                ->where('code', '!=', '1100')
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
            'can' => [
                'approve' => $actor->can('approve', $expense),
                'reject' => $actor->can('reject', $expense),
                'pay' => $actor->can('pay', $expense),
            ],
        ]);
    }

    public function downloadReceipt(FinanceExpense $expense): StreamedResponse
    {
        abort_unless(filled($expense->receipt_path) && Storage::disk('local')->exists($expense->receipt_path), 404);

        return Storage::disk('local')->download(
            $expense->receipt_path,
            $expense->receipt_name ?: basename($expense->receipt_path),
        );
    }

    public function approve(Request $request, FinanceExpense $expense): RedirectResponse
    {
        $approved = $this->expenses->approve($expense, $request->user());

        return back()->with('status', "Expense claim {$approved->expense_number} approved and posted to the ledger.");
    }

    public function reject(Request $request, FinanceExpense $expense): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $rejected = $this->expenses->reject($expense, (string) $data['reason'], $request->user());

        return back()->with('status', "Expense claim {$rejected->expense_number} rejected.");
    }

    public function markPaid(Request $request, FinanceExpense $expense): RedirectResponse
    {
        $data = $request->validate([
            'payment_date' => ['required', 'date_format:Y-m-d', new OpenFiscalPeriodDate],
            'payment_reference' => ['required', 'string', 'max:120'],
            'payment_account_id' => ['nullable', 'integer', 'exists:finance_accounts,id'],
        ]);

        $paid = $this->expenses->markPaid($expense, $data, $request->user());

        return back()->with('status', "Expense claim {$paid->expense_number} marked as paid.");
    }
}
