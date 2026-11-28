<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\AccountType;
use App\Enums\Finance\BudgetBatchStatus;
use App\Http\Controllers\Controller;
use App\Models\FinanceBudgetBatch;
use App\Models\FinanceCostCenter;
use App\Models\FinanceFiscalYear;
use App\Models\FinanceJournalLine;
use App\Services\Finance\FinanceBudgetService;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FinanceBudgetController extends Controller
{
    public function __construct(
        private readonly FinanceBudgetService $budgets,
    ) {}

    public function index(Request $request): Response
    {
        $summary = [
            'draft_count' => FinanceBudgetBatch::query()->where('status', BudgetBatchStatus::Draft->value)->count(),
            'posted_count' => FinanceBudgetBatch::query()->where('status', BudgetBatchStatus::Posted->value)->count(),
            'posted_total' => round((float) FinanceBudgetBatch::query()->where('status', BudgetBatchStatus::Posted->value)->sum('total_amount'), 2),
            'draft_total' => round((float) FinanceBudgetBatch::query()->where('status', BudgetBatchStatus::Draft->value)->sum('total_amount'), 2),
        ];

        $fiscalYears = FinanceFiscalYear::query()
            ->orderByDesc('starts_on')
            ->get(['id', 'name'])
            ->map(fn (FinanceFiscalYear $y): array => ['id' => $y->id, 'label' => $y->name])
            ->all();

        return Inertia::render('finance/budgets/index', [
            'summary' => $summary,
            'fiscal_years' => $fiscalYears,
            'status_options' => array_map(
                fn (BudgetBatchStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                BudgetBatchStatus::cases(),
            ),
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $fiscalYearId = $request->integer('fiscal_year_id') ?: null;
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = FinanceBudgetBatch::query()
            ->with(['fiscalYear:id,name', 'poster:id,name'])
            ->withCount('allocations')
            ->when($statusFilter !== '' && $statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($fiscalYearId !== null, fn ($q) => $q->where('fiscal_year_id', $fiscalYearId))
            ->orderByDesc('starts_on')
            ->orderByDesc('id');

        return DataTables::eloquent($query)
            ->editColumn('budget_number', fn (FinanceBudgetBatch $b): string => '<a data-inertia-link href="/finance/budgets/'.$b->id.'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($b->budget_number).'</a>')
            ->editColumn('name', fn (FinanceBudgetBatch $b): string => '<span class="font-medium text-foreground">'.e($b->name).'</span>'
                .($b->fiscalYear ? '<div class="text-xs text-muted-foreground">'.e($b->fiscalYear->name).'</div>' : ''))
            ->addColumn('window_label', fn (FinanceBudgetBatch $b): string => '<div class="font-mono text-xs text-foreground">'
                .e(EthiopianCalendar::formatForMode($b->starts_on, $calendarMode)).' → '.e(EthiopianCalendar::formatForMode($b->ends_on, $calendarMode))
                .'</div><div class="text-[11px] text-muted-foreground">'.e($b->durationLabel()).'</div>')
            ->addColumn('cost_centers_count', fn (FinanceBudgetBatch $b): string => '<span class="font-mono text-xs text-muted-foreground">'.e((string) $b->allocations_count).' CC</span>')
            ->editColumn('total_amount', fn (FinanceBudgetBatch $b): string => '<span class="font-mono text-xs font-semibold">'.e(number_format((float) $b->total_amount, 2).' '.$b->currency).'</span>')
            ->addColumn('status_badge', fn (FinanceBudgetBatch $b): string => DataTableHtml::badge($b->status->label(), $b->status->tone())
                .($b->poster ? '<div class="mt-0.5 text-[10px] text-muted-foreground">by '.e($b->poster->name).'</div>' : ''))
            ->addColumn('actions', function (FinanceBudgetBatch $b) use ($request): string {
                $items = [DataTableHtml::eyeLink("/finance/budgets/{$b->id}", 'View budget')];
                if ($b->isDraft() && $request->user()->can('finance_settings.manage')) {
                    $items[] = DataTableHtml::editLink("/finance/budgets/{$b->id}/edit", 'Edit draft budget');
                }

                return DataTableHtml::actions($items);
            })
            ->rawColumns(['budget_number', 'name', 'window_label', 'cost_centers_count', 'total_amount', 'status_badge', 'actions'])
            ->only(['budget_number', 'name', 'window_label', 'cost_centers_count', 'total_amount', 'status_badge', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $fiscalYearId = $request->integer('fiscal_year_id') ?: null;
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = FinanceBudgetBatch::query()
            ->with(['fiscalYear:id,name', 'poster:id,name'])
            ->withCount('allocations')
            ->when($statusFilter !== '' && $statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($fiscalYearId !== null, fn ($q) => $q->where('fiscal_year_id', $fiscalYearId))
            ->orderByDesc('starts_on')
            ->orderByDesc('id');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'finance-budgets',
            sheetTitle: 'Budgets',
            headers: ['Budget #', 'Name', 'Fiscal Year', 'Duration', 'Start Date', 'End Date', 'Cost Centers', 'Total Amount', 'Currency', 'Status', 'Posted By'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var FinanceBudgetBatch $b */
                $b = $model;

                return [
                    $b->budget_number,
                    $b->name,
                    $b->fiscalYear?->name ?? '',
                    $b->durationLabel(),
                    EthiopianCalendar::formatForMode($b->starts_on, $calendarMode),
                    EthiopianCalendar::formatForMode($b->ends_on, $calendarMode),
                    $b->allocations_count,
                    number_format((float) $b->total_amount, 2, '.', ''),
                    $b->currency,
                    $b->status->label(),
                    $b->poster?->name ?? '',
                ];
            },
        );
    }

    public function create(): Response
    {
        return Inertia::render('finance/budgets/form', [
            'budget' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $batch = $this->budgets->createDraft($validated, $request->user());

        return redirect()
            ->route('finance.budgets.show', $batch)
            ->with('status', "Draft budget {$batch->budget_number} saved. Review and click Post & Lock when ready.");
    }

    public function edit(FinanceBudgetBatch $budget): Response|RedirectResponse
    {
        if ($budget->isPosted()) {
            return redirect()
                ->route('finance.budgets.show', $budget)
                ->withErrors(['budget' => 'Posted budgets are permanently locked and cannot be modified.']);
        }

        $budget->load('allocations');

        return Inertia::render('finance/budgets/form', [
            'budget' => [
                'id' => $budget->id,
                'budget_number' => $budget->budget_number,
                'name' => $budget->name,
                'fiscal_year_id' => $budget->fiscal_year_id,
                'duration_months' => $budget->duration_months,
                'starts_on' => $budget->starts_on->toDateString(),
                'ends_on' => $budget->ends_on->toDateString(),
                'currency' => $budget->currency,
                'notes' => $budget->notes ?? '',
                'allocations' => $budget->allocations->map(fn ($a): array => [
                    'cost_center_id' => $a->cost_center_id,
                    'budget_amount' => (float) $a->budget_amount,
                    'notes' => $a->notes ?? '',
                ])->all(),
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, FinanceBudgetBatch $budget): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $updated = $this->budgets->updateDraft($budget, $validated);

        return redirect()
            ->route('finance.budgets.show', $updated)
            ->with('status', "Draft budget {$updated->budget_number} updated.");
    }

    public function show(Request $request, FinanceBudgetBatch $budget): Response
    {
        $budget->load(['fiscalYear:id,name', 'allocations.costCenter:id,code,name,currency', 'poster:id,name', 'creator:id,name']);

        // Compute actual posted expense spend within this exact budget window per cost center.
        $ccIds = $budget->allocations->pluck('cost_center_id')->all();
        $actualsByCc = $ccIds !== []
            ? FinanceJournalLine::query()
                ->join('finance_journal_entries', 'finance_journal_entries.id', '=', 'finance_journal_lines.journal_entry_id')
                ->join('finance_accounts', 'finance_accounts.id', '=', 'finance_journal_lines.account_id')
                ->where('finance_journal_entries.status', 'posted')
                ->whereDate('finance_journal_entries.entry_date', '>=', $budget->starts_on->toDateString())
                ->whereDate('finance_journal_entries.entry_date', '<=', $budget->ends_on->toDateString())
                ->whereIn('finance_journal_lines.cost_center_id', $ccIds)
                ->where('finance_accounts.type', AccountType::Expense->value)
                ->groupBy('finance_journal_lines.cost_center_id')
                ->selectRaw('finance_journal_lines.cost_center_id, COALESCE(SUM(finance_journal_lines.debit - finance_journal_lines.credit), 0) as net')
                ->pluck('net', 'cost_center_id')
                ->map(fn ($v): float => round((float) $v, 2))
                ->all()
            : [];

        $canManage = $request->user()->can('finance_settings.manage');

        return Inertia::render('finance/budgets/show', [
            'budget' => [
                'id' => $budget->id,
                'budget_number' => $budget->budget_number,
                'name' => $budget->name,
                'fiscal_year_name' => $budget->fiscalYear?->name,
                'duration_months' => $budget->duration_months,
                'duration_label' => $budget->durationLabel(),
                'starts_on' => $budget->starts_on->toDateString(),
                'ends_on' => $budget->ends_on->toDateString(),
                'currency' => $budget->currency,
                'total_amount' => (float) $budget->total_amount,
                'status' => $budget->status->value,
                'status_label' => $budget->status->label(),
                'status_tone' => $budget->status->tone(),
                'notes' => $budget->notes,
                'created_by_name' => $budget->creator?->name,
                'posted_by_name' => $budget->poster?->name,
                'posted_at' => $budget->posted_at?->toIso8601String(),
                'allocations' => $budget->allocations->map(function ($a) use ($actualsByCc): array {
                    $allocated = round((float) $a->budget_amount, 2);
                    $actual = (float) ($actualsByCc[$a->cost_center_id] ?? 0.0);
                    $remaining = round($allocated - $actual, 2);
                    $pct = $allocated > 0 ? round(($actual / $allocated) * 100, 1) : 0.0;

                    return [
                        'id' => $a->id,
                        'cost_center_id' => $a->cost_center_id,
                        'cost_center_code' => $a->costCenter?->code ?? '—',
                        'cost_center_name' => $a->costCenter?->name ?? '—',
                        'budget_amount' => $allocated,
                        'actual_spend' => $actual,
                        'remaining' => $remaining,
                        'utilization_pct' => $pct,
                        'notes' => $a->notes,
                    ];
                })->all(),
            ],
            'can' => [
                'update' => $canManage && $budget->isDraft(),
                'post' => $canManage && $budget->isDraft(),
                'delete' => $canManage && $budget->isDraft(),
            ],
        ]);
    }

    public function post(Request $request, FinanceBudgetBatch $budget): RedirectResponse
    {
        $posted = $this->budgets->post($budget, $request->user());

        return back()->with('status', "Budget {$posted->budget_number} has been posted and permanently locked.");
    }

    public function destroy(Request $request, FinanceBudgetBatch $budget): RedirectResponse
    {
        $number = $budget->budget_number;
        $this->budgets->deleteDraft($budget, $request->user());

        return redirect()
            ->route('finance.budgets.index')
            ->with('status', "Draft budget {$number} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'fiscal_year_id' => ['nullable', 'integer', 'exists:finance_fiscal_years,id'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:24'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'currency' => ['required', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.cost_center_id' => ['required', 'integer', 'exists:finance_cost_centers,id'],
            'allocations.*.budget_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'allocations.*.notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        $today = now()->toDateString();

        return [
            'fiscal_years' => FinanceFiscalYear::query()
                ->where('status', 'open')
                ->orderByDesc('starts_on')
                ->get(['id', 'name', 'starts_on', 'ends_on'])
                ->map(fn (FinanceFiscalYear $y): array => [
                    'id' => $y->id,
                    'name' => $y->name,
                    'starts_on' => $y->starts_on->toDateString(),
                    'ends_on' => $y->ends_on->toDateString(),
                    'is_current' => $y->starts_on->toDateString() <= $today && $y->ends_on->toDateString() >= $today,
                ])
                ->all(),
            'cost_centers' => FinanceCostCenter::query()
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'currency'])
                ->map(fn (FinanceCostCenter $cc): array => [
                    'id' => $cc->id,
                    'code' => $cc->code,
                    'name' => $cc->name,
                    'currency' => $cc->currency ?: 'ETB',
                ])
                ->all(),
        ];
    }
}
