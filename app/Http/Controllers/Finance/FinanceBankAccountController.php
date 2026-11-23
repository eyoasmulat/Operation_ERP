<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceBankAccountRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceBankAccount;
use App\Models\FinanceBankReconciliation;
use App\Models\FinanceBankReconciliationLine;
use App\Models\FinanceJournalLine;
use App\Services\Finance\FinanceBankReconciliationService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class FinanceBankAccountController extends Controller
{
    public function __construct(
        private readonly FinanceBankReconciliationService $banking,
    ) {}

    public function index(Request $request): Response
    {
        $accounts = FinanceBankAccount::query()
            ->with([
                'glAccount:id,code,name',
                'reconciliations' => fn ($q) => $q->limit(5),
            ])
            ->orderBy('account_code')
            ->get()
            ->map(function (FinanceBankAccount $b): array {
                $lastCompleted = $b->reconciliations->firstWhere('status', FinanceBankReconciliation::STATUS_COMPLETED);
                $inProgress = $b->reconciliations->firstWhere('status', FinanceBankReconciliation::STATUS_IN_PROGRESS);

                return [
                    'id' => $b->id,
                    'account_code' => $b->account_code,
                    'name' => $b->name,
                    'bank_name' => $b->bank_name,
                    'account_number' => $b->account_number,
                    'branch' => $b->branch,
                    'gl_account_id' => $b->gl_account_id,
                    'gl_account_label' => $b->glAccount ? "{$b->glAccount->code} — {$b->glAccount->name}" : '—',
                    'currency' => $b->currency,
                    'opening_balance' => (float) $b->opening_balance,
                    'book_balance' => $this->banking->bookBalance($b),
                    'is_active' => $b->is_active,
                    'notes' => $b->notes ?? '',
                    'last_reconciled_date' => $lastCompleted?->statement_date?->toDateString(),
                    'last_reconciled_balance' => $lastCompleted ? (float) $lastCompleted->statement_ending_balance : null,
                    'has_completed_reconciliation' => $lastCompleted !== null,
                    'in_progress_reconciliation_id' => $inProgress?->id,
                    'recent_reconciliations' => $b->reconciliations->map(fn (FinanceBankReconciliation $r): array => [
                        'id' => $r->id,
                        'reconciliation_number' => $r->reconciliation_number,
                        'statement_date' => $r->statement_date->toDateString(),
                        'statement_ending_balance' => (float) $r->statement_ending_balance,
                        'difference' => (float) $r->difference,
                        'status' => $r->status,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('finance/bank-accounts/index', [
            'bank_accounts' => $accounts,
            'gl_accounts' => FinanceAccount::query()
                ->active()
                ->where('type', AccountType::Asset->value)
                ->whereNotIn('code', ['1100', '1150', '1160'])
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function store(FinanceBankAccountRequest $request): RedirectResponse
    {
        $account = $this->banking->createBankAccount($request->validated(), $request->user());

        return back()->with('status', "Bank account {$account->account_code} — {$account->name} created.");
    }

    public function update(FinanceBankAccountRequest $request, FinanceBankAccount $bankAccount): RedirectResponse
    {
        $updated = $this->banking->updateBankAccount($bankAccount, $request->validated());

        return back()->with('status', "Bank account {$updated->account_code} updated.");
    }

    public function deactivate(FinanceBankAccount $bankAccount): RedirectResponse
    {
        $this->banking->setBankAccountActive($bankAccount, false);

        return back()->with('status', "Bank account {$bankAccount->name} deactivated.");
    }

    public function activate(FinanceBankAccount $bankAccount): RedirectResponse
    {
        $this->banking->setBankAccountActive($bankAccount, true);

        return back()->with('status', "Bank account {$bankAccount->name} activated.");
    }

    public function startReconciliation(Request $request, FinanceBankAccount $bankAccount): RedirectResponse
    {
        $data = $request->validate([
            'statement_date' => ['required', 'date_format:Y-m-d'],
            'statement_ending_balance' => ['required', 'numeric'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $reconciliation = $this->banking->startReconciliation($bankAccount, $data, $request->user());

        return redirect()
            ->route('finance.reconciliations.show', $reconciliation)
            ->with('status', "Reconciliation {$reconciliation->reconciliation_number} started.");
    }

    public function showReconciliation(Request $request, FinanceBankReconciliation $reconciliation): Response
    {
        $reconciliation->load(['bankAccount.glAccount:id,code,name', 'lines', 'completedBy:id,name']);
        $bankAccount = $reconciliation->bankAccount;

        $clearedInThis = $reconciliation->lines->pluck('journal_line_id')->all();

        $clearedElsewhere = FinanceBankReconciliationLine::query()
            ->where('reconciliation_id', '!=', $reconciliation->id)
            ->pluck('journal_line_id')
            ->all();

        $candidateLines = FinanceJournalLine::query()
            ->with('journalEntry:id,entry_number,entry_date,description,status')
            ->where('account_id', $bankAccount->gl_account_id)
            ->whereHas('journalEntry', fn ($q) => $q
                ->where('status', 'posted')
                ->whereDate('entry_date', '<=', $reconciliation->statement_date->toDateString()))
            ->when($clearedElsewhere !== [], fn ($q) => $q->whereNotIn('id', $clearedElsewhere))
            ->when($reconciliation->isCompleted(), fn ($q) => $q->whereIn('id', $clearedInThis))
            ->orderBy('id')
            ->get()
            ->map(fn (FinanceJournalLine $l): array => [
                'id' => $l->id,
                'entry_id' => $l->journal_entry_id,
                'entry_number' => $l->journalEntry?->entry_number ?? '—',
                'entry_date' => $l->journalEntry?->entry_date?->toDateString() ?? '—',
                'description' => $l->description ?: ($l->journalEntry?->description ?? '—'),
                'debit' => (float) $l->debit,
                'credit' => (float) $l->credit,
                'signed_amount' => round((float) $l->debit - (float) $l->credit, 2),
                'cleared' => in_array($l->id, $clearedInThis, true),
            ])
            ->values()
            ->all();

        $sessionClearedSum = round((float) $reconciliation->lines->sum('cleared_amount'), 2);
        $priorClearedBalance = $reconciliation->isCompleted()
            ? round((float) $reconciliation->cleared_balance - $sessionClearedSum, 2)
            : $this->banking->priorClearedBalance($bankAccount, $reconciliation->id);

        return Inertia::render('finance/bank-accounts/reconcile', [
            'reconciliation' => [
                'id' => $reconciliation->id,
                'reconciliation_number' => $reconciliation->reconciliation_number,
                'bank_account_id' => $bankAccount->id,
                'bank_account_name' => "{$bankAccount->name} ({$bankAccount->bank_name})",
                'gl_account_label' => $bankAccount->glAccount ? "{$bankAccount->glAccount->code} — {$bankAccount->glAccount->name}" : '—',
                'currency' => $bankAccount->currency,
                'statement_date' => $reconciliation->statement_date->toDateString(),
                'statement_ending_balance' => (float) $reconciliation->statement_ending_balance,
                'book_balance' => (float) $reconciliation->book_balance,
                'prior_cleared_balance' => $priorClearedBalance,
                'cleared_balance' => (float) $reconciliation->cleared_balance,
                'difference' => (float) $reconciliation->difference,
                'status' => $reconciliation->status,
                'notes' => $reconciliation->notes ?? '',
                'completed_at' => $reconciliation->completed_at?->format('Y-m-d H:i'),
                'completed_by' => $reconciliation->completedBy?->name,
            ],
            'lines' => $candidateLines,
            'can' => [
                'manage' => ! $reconciliation->isCompleted() && $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function saveReconciliation(Request $request, FinanceBankReconciliation $reconciliation): RedirectResponse
    {
        $data = $request->validate([
            'journal_line_ids' => ['present', 'array'],
            'journal_line_ids.*' => ['integer'],
            'complete' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $complete = (bool) ($data['complete'] ?? false);

        $updated = $this->banking->syncAndOptionallyComplete(
            reconciliation: $reconciliation,
            journalLineIds: $data['journal_line_ids'],
            complete: $complete,
            notes: $data['notes'] ?? null,
            actor: $request->user(),
        );

        return back()->with(
            'status',
            $complete
                ? "Reconciliation {$updated->reconciliation_number} completed and locked."
                : "Reconciliation {$updated->reconciliation_number} progress saved.",
        );
    }

    public function destroyReconciliation(Request $request, FinanceBankReconciliation $reconciliation): RedirectResponse
    {
        $number = $reconciliation->reconciliation_number;
        $this->banking->cancelReconciliation($reconciliation, $request->user());

        return redirect()
            ->route('finance.bank-accounts.index')
            ->with('status', "In-progress reconciliation {$number} cancelled.");
    }

    public function history(Request $request, FinanceBankAccount $bankAccount): Response
    {
        $bankAccount->load('glAccount:id,code,name');

        return Inertia::render('finance/bank-accounts/history', [
            'bank_account' => [
                'id' => $bankAccount->id,
                'account_code' => $bankAccount->account_code,
                'name' => $bankAccount->name,
                'bank_name' => $bankAccount->bank_name,
                'account_number' => $bankAccount->account_number,
                'gl_account_label' => $bankAccount->glAccount
                    ? "{$bankAccount->glAccount->code} — {$bankAccount->glAccount->name}"
                    : '—',
                'currency' => $bankAccount->currency,
                'opening_balance' => (float) $bankAccount->opening_balance,
                'book_balance' => $this->banking->bookBalance($bankAccount),
            ],
        ]);
    }

    public function historyData(Request $request, FinanceBankAccount $bankAccount): JsonResponse
    {
        $query = FinanceBankReconciliation::query()
            ->with('completedBy:id,name')
            ->withCount('lines')
            ->where('bank_account_id', $bankAccount->id)
            ->orderByDesc('statement_date')
            ->orderByDesc('id');

        $currency = $bankAccount->currency;

        return DataTables::eloquent($query)
            ->editColumn('reconciliation_number', fn (FinanceBankReconciliation $r): string => '<a data-inertia-link href="'.e(route('finance.reconciliations.show', $r)).'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($r->reconciliation_number).'</a>')
            ->editColumn('statement_date', fn (FinanceBankReconciliation $r): string => '<span class="font-mono text-xs text-muted-foreground">'.e($r->statement_date->toDateString()).'</span>')
            ->editColumn('statement_ending_balance', fn (FinanceBankReconciliation $r): string => '<span class="font-mono text-xs font-semibold">'.e(number_format((float) $r->statement_ending_balance, 2).' '.$currency).'</span>')
            ->editColumn('cleared_balance', fn (FinanceBankReconciliation $r): string => '<span class="font-mono text-xs">'.e(number_format((float) $r->cleared_balance, 2).' '.$currency).'</span>')
            ->editColumn('difference', fn (FinanceBankReconciliation $r): string => '<span class="font-mono text-xs font-semibold '.(abs((float) $r->difference) < 0.01 ? 'text-emerald-700' : 'text-destructive').'">'.e(number_format((float) $r->difference, 2).' '.$currency).'</span>')
            ->addColumn('cleared_count', fn (FinanceBankReconciliation $r): string => '<span class="font-mono text-xs text-muted-foreground">'.(int) $r->lines_count.'</span>')
            ->addColumn('status_badge', fn (FinanceBankReconciliation $r): string => DataTableHtml::badge(
                $r->isCompleted() ? 'Completed' : 'In Progress',
                $r->isCompleted() ? 'green' : 'amber',
            ))
            ->addColumn('completed_info', fn (FinanceBankReconciliation $r): string => $r->isCompleted()
                ? '<span class="text-xs text-muted-foreground">'.e($r->completedBy?->name ?? 'System').' · '.e($r->completed_at?->format('Y-m-d H:i') ?? '').'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('actions', fn (FinanceBankReconciliation $r): string => DataTableHtml::actions([
                DataTableHtml::eyeLink(route('finance.reconciliations.show', $r), 'View reconciliation'),
            ]))
            ->rawColumns([
                'reconciliation_number',
                'statement_date',
                'statement_ending_balance',
                'cleared_balance',
                'difference',
                'cleared_count',
                'status_badge',
                'completed_info',
                'actions',
            ])
            ->only([
                'reconciliation_number',
                'statement_date',
                'statement_ending_balance',
                'cleared_balance',
                'difference',
                'cleared_count',
                'status_badge',
                'completed_info',
                'actions',
            ])
            ->toJson();
    }
}
