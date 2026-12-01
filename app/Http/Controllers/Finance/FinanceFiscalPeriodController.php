<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceFiscalPeriodRequest;
use App\Models\FinanceFiscalPeriod;
use App\Services\Finance\FinanceConfigurationService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Yajra\DataTables\Facades\DataTables;

class FinanceFiscalPeriodController extends Controller
{
    public function __construct(
        private readonly FinanceConfigurationService $finance,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('finance/fiscal-periods/index', [
            'can' => [
                'manage' => $request->user()->can('finance_settings.manage'),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $canManage = $request->user()->can('finance_settings.manage');

        $query = FinanceFiscalPeriod::query()
            ->with('closedBy:id,name')
            ->orderByDesc('starts_on');

        return DataTables::eloquent($query)
            ->editColumn('name', fn (FinanceFiscalPeriod $p): string => '<span class="font-semibold text-foreground">'.e($p->name).'</span>')
            ->addColumn('date_range', fn (FinanceFiscalPeriod $p): string => '<span class="font-mono text-xs text-muted-foreground">'.e($p->starts_on->toDateString().' → '.$p->ends_on->toDateString()).'</span>')
            ->editColumn('status', fn (FinanceFiscalPeriod $p): string => DataTableHtml::badge($p->status->label(), $p->isClosed() ? 'slate' : 'green'))
            ->addColumn('closed_info', fn (FinanceFiscalPeriod $p): string => $p->isClosed()
                ? '<span class="text-xs text-muted-foreground">'.e(($p->closedBy?->name ?? 'System').($p->closed_at ? ' · '.$p->closed_at->format('Y-m-d') : '')).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('actions', function (FinanceFiscalPeriod $p) use ($canManage): string {
                if (! $canManage) {
                    return '';
                }

                $buttons = [];

                if (! $p->isClosed()) {
                    $buttons[] = DataTableHtml::editAction('edit-period', 'Edit fiscal period', [
                        'id' => $p->id,
                        'name' => $p->name,
                        'fiscal-year' => (string) $p->fiscal_year,
                        'starts-on' => $p->starts_on->toDateString(),
                        'ends-on' => $p->ends_on->toDateString(),
                    ]);
                    $buttons[] = DataTableHtml::archiveAction('close-period', 'Close fiscal period', [
                        'id' => $p->id,
                        'name' => $p->name,
                    ]);
                } else {
                    $buttons[] = DataTableHtml::restoreAction('reopen-period', 'Reopen fiscal period', [
                        'id' => $p->id,
                        'name' => $p->name,
                    ]);
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['name', 'date_range', 'status', 'closed_info', 'actions'])
            ->only(['name', 'fiscal_year', 'date_range', 'status', 'closed_info', 'actions'])
            ->toJson();
    }

    public function store(FinanceFiscalPeriodRequest $request): RedirectResponse
    {
        $this->finance->createFiscalPeriod($request->validated(), $request->user());

        return back()->with('status', 'Fiscal period created.');
    }

    public function update(FinanceFiscalPeriodRequest $request, FinanceFiscalPeriod $period): RedirectResponse
    {
        $this->finance->updateFiscalPeriod($period, $request->validated());

        return back()->with('status', 'Fiscal period updated.');
    }

    public function close(Request $request, FinanceFiscalPeriod $period): RedirectResponse
    {
        $this->finance->closeFiscalPeriod($period, $request->user());

        return back()->with('status', 'Fiscal period closed.');
    }

    public function reopen(Request $request, FinanceFiscalPeriod $period): RedirectResponse
    {
        $this->finance->reopenFiscalPeriod($period, $request->user());

        return back()->with('status', 'Fiscal period reopened.');
    }
}
