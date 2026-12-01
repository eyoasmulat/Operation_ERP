<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\BudgetBatchStatus;
use App\Http\Controllers\Controller;
use App\Models\FinanceFiscalYear;
use App\Models\OrganizationalUnit;
use App\Models\RevenueTargetBatch;
use App\Services\Finance\RevenueTargetService;
use App\Support\CrmOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinanceRevenueTargetController extends Controller
{
    public function __construct(
        private readonly RevenueTargetService $targets,
    ) {}

    public function index(Request $request): Response
    {
        $status = trim((string) $request->query('status', ''));

        $batches = RevenueTargetBatch::query()
            ->with(['fiscalYear:id,name', 'poster:id,name', 'allocations.organizationalUnit:id,name,code'])
            ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get()
            ->map(function (RevenueTargetBatch $batch): array {
                $scorecard = $this->targets->scorecard($batch);

                return [
                    'id' => $batch->id,
                    'target_number' => $batch->target_number,
                    'name' => $batch->name,
                    'fiscal_year' => $batch->fiscalYear?->name,
                    'duration_label' => $batch->durationLabel(),
                    'starts_on' => $batch->starts_on->toDateString(),
                    'ends_on' => $batch->ends_on->toDateString(),
                    'currency' => $batch->currency,
                    'status' => $batch->status->value,
                    'status_label' => $batch->status->label(),
                    'allocations_count' => $batch->allocations->count(),
                    'posted_at' => $batch->posted_at?->toDateTimeString(),
                    'poster_name' => $batch->poster?->name,
                    'totals' => $scorecard['totals'],
                ];
            })
            ->values();

        $summary = [
            'posted_count' => $batches->where('status', BudgetBatchStatus::Posted->value)->count(),
            'draft_count' => $batches->where('status', BudgetBatchStatus::Draft->value)->count(),
            'total_target' => round((float) $batches->where('status', BudgetBatchStatus::Posted->value)->sum(fn ($b) => $b['totals']['target_amount']), 2),
            'total_won' => round((float) $batches->where('status', BudgetBatchStatus::Posted->value)->sum(fn ($b) => $b['totals']['won_revenue']), 2),
            'total_collected' => round((float) $batches->where('status', BudgetBatchStatus::Posted->value)->sum(fn ($b) => $b['totals']['collected_amount']), 2),
        ];

        return Inertia::render('finance/revenue-targets/index', [
            'batches' => $batches,
            'summary' => $summary,
            'filters' => ['status' => $status],
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('finance/revenue-targets/form', [
            'batch' => null,
            ...$this->formLookups(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateBatch($request);
        $batch = $this->targets->createDraft($validated, $request->user());

        return redirect()
            ->route('finance.revenue-targets.show', $batch)
            ->with('success', "Revenue target batch {$batch->target_number} saved as draft.");
    }

    public function show(RevenueTargetBatch $target, Request $request): Response
    {
        $target->load(['fiscalYear:id,name', 'poster:id,name', 'creator:id,name', 'allocations.organizationalUnit:id,name,code']);
        $scorecard = $this->targets->scorecard($target);

        return Inertia::render('finance/revenue-targets/show', [
            'batch' => [
                'id' => $target->id,
                'target_number' => $target->target_number,
                'name' => $target->name,
                'fiscal_year' => $target->fiscalYear?->name,
                'duration_label' => $target->durationLabel(),
                'starts_on' => $target->starts_on->toDateString(),
                'ends_on' => $target->ends_on->toDateString(),
                'currency' => $target->currency,
                'total_target' => round((float) $target->total_target, 2),
                'status' => $target->status->value,
                'status_label' => $target->status->label(),
                'notes' => $target->notes,
                'posted_at' => $target->posted_at?->toDateTimeString(),
                'poster_name' => $target->poster?->name,
                'creator_name' => $target->creator?->name,
            ],
            'scorecard' => $scorecard,
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function edit(RevenueTargetBatch $target): Response
    {
        abort_unless($target->isDraft(), 403, 'Posted revenue targets are immutable and cannot be edited.');
        $target->load(['allocations.organizationalUnit:id,name,code']);

        return Inertia::render('finance/revenue-targets/form', [
            'batch' => [
                'id' => $target->id,
                'target_number' => $target->target_number,
                'name' => $target->name,
                'fiscal_year_id' => $target->fiscal_year_id ? (string) $target->fiscal_year_id : '',
                'duration_months' => $target->duration_months ? (string) $target->duration_months : 'custom',
                'starts_on' => $target->starts_on->toDateString(),
                'ends_on' => $target->ends_on->toDateString(),
                'currency' => $target->currency,
                'notes' => $target->notes ?? '',
                'allocations' => $target->allocations->map(fn ($a) => [
                    'organizational_unit_id' => (string) $a->organizational_unit_id,
                    'deal_type' => $a->deal_type,
                    'target_amount' => (string) $a->target_amount,
                    'notes' => $a->notes ?? '',
                ])->values()->all(),
            ],
            ...$this->formLookups(),
        ]);
    }

    public function update(Request $request, RevenueTargetBatch $target): RedirectResponse
    {
        $validated = $this->validateBatch($request);
        $this->targets->updateDraft($target, $validated);

        return redirect()
            ->route('finance.revenue-targets.show', $target)
            ->with('success', "Revenue target batch {$target->target_number} updated.");
    }

    public function post(Request $request, RevenueTargetBatch $target): RedirectResponse
    {
        $this->targets->post($target, $request->user());

        return redirect()
            ->route('finance.revenue-targets.show', $target)
            ->with('success', "Revenue target batch {$target->target_number} posted and locked.");
    }

    public function destroy(RevenueTargetBatch $target): RedirectResponse
    {
        $number = $target->target_number;
        $this->targets->deleteDraft($target);

        return redirect()
            ->route('finance.revenue-targets.index')
            ->with('success', "Draft revenue target batch {$number} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBatch(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'fiscal_year_id' => ['nullable', 'integer', 'exists:finance_fiscal_years,id'],
            'duration_months' => ['nullable', 'integer', 'in:1,3,6,12'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.organizational_unit_id' => ['required', 'integer', 'exists:organizational_units,id'],
            'allocations.*.deal_type' => ['nullable', 'string', 'in:all,commercial,tender'],
            'allocations.*.target_amount' => ['required', 'numeric', 'min:0.01'],
            'allocations.*.notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formLookups(): array
    {
        return [
            'fiscalYears' => FinanceFiscalYear::query()
                ->orderByDesc('starts_on')
                ->get(['id', 'name', 'starts_on', 'ends_on'])
                ->map(fn (FinanceFiscalYear $y) => [
                    'id' => $y->id,
                    'name' => $y->name,
                    'starts_on' => $y->starts_on->toDateString(),
                    'ends_on' => $y->ends_on->toDateString(),
                ])
                ->values(),
            'units' => OrganizationalUnit::query()
                ->operating()
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'defaultCurrency' => CrmOptions::defaultCurrency(),
        ];
    }
}
