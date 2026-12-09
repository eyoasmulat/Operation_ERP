<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\Finance\AccountType;
use App\Enums\Procurement\RequisitionPriority;
use App\Enums\Procurement\RequisitionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\ProcurementRequisitionRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Models\InventoryItem;
use App\Models\OrganizationalUnit;
use App\Models\ProcurementOrder;
use App\Models\ProcurementRequisition;
use App\Models\Project;
use App\Services\Finance\FinanceTableExportService;
use App\Services\Procurement\ProcurementOrderService;
use App\Services\Procurement\ProcurementRequisitionService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use App\Support\InventoryCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ProcurementRequisitionController extends Controller
{
    public function __construct(
        private readonly ProcurementRequisitionService $requisitions,
        private readonly ProcurementOrderService $orders,
    ) {}

    public function index(Request $request): Response
    {
        $summary = [
            'draft_count' => ProcurementRequisition::query()->where('status', RequisitionStatus::Draft->value)->count(),
            'pending_count' => ProcurementRequisition::query()->where('status', RequisitionStatus::Submitted->value)->count(),
            'pending_total' => (float) ProcurementRequisition::query()->where('status', RequisitionStatus::Submitted->value)->sum('estimated_total'),
            'approved_unconverted_count' => ProcurementRequisition::query()->where('status', RequisitionStatus::Approved->value)->count(),
            'approved_unconverted_total' => (float) ProcurementRequisition::query()->where('status', RequisitionStatus::Approved->value)->sum('estimated_total'),
        ];

        return Inertia::render('procurement/requisitions/index', [
            'summary' => $summary,
            'status_options' => array_map(
                fn (RequisitionStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                RequisitionStatus::cases(),
            ),
            'priority_options' => array_map(
                fn (RequisitionPriority $p): array => ['value' => $p->value, 'label' => $p->label()],
                RequisitionPriority::cases(),
            ),
            'can' => [
                'create' => $request->user()->can('create', ProcurementRequisition::class),
                'create_inventory_item' => $request->user()?->can('create', InventoryItem::class) ?? false,
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $priorityFilter = trim((string) $request->query('priority', ''));
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = ProcurementRequisition::query()
            ->with(['requester:id,name', 'costCenter:id,code,name', 'organizationalUnit:id,name'])
            ->when($statusFilter !== '' && $statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($priorityFilter !== '' && $priorityFilter !== 'all', fn ($q) => $q->where('priority', $priorityFilter))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return DataTables::eloquent($query)
            ->editColumn('requisition_number', fn (ProcurementRequisition $pr): string => '<a data-inertia-link href="/procurement/requisitions/'.$pr->id.'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($pr->requisition_number).'</a>')
            ->editColumn('title', fn (ProcurementRequisition $pr): string => '<span class="font-medium text-foreground">'.e($pr->title).'</span>'
                .($pr->organizationalUnit ? '<div class="text-xs text-muted-foreground">'.e($pr->organizationalUnit->name).'</div>' : ''))
            ->addColumn('requester_name', fn (ProcurementRequisition $pr): string => '<span class="text-xs text-foreground">'.e($pr->requester?->name ?? '—').'</span>')
            ->addColumn('cost_center_label', fn (ProcurementRequisition $pr): string => $pr->costCenter
                ? '<span class="font-mono text-xs text-muted-foreground">'.e($pr->costCenter->code.' — '.$pr->costCenter->name).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->editColumn('needed_by_date', fn (ProcurementRequisition $pr): string => $pr->needed_by_date
                ? '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($pr->needed_by_date, $calendarMode)).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('priority_badge', fn (ProcurementRequisition $pr): string => DataTableHtml::badge($pr->priority->label(), $pr->priority->tone()))
            ->editColumn('estimated_total', fn (ProcurementRequisition $pr): string => '<span class="font-mono text-xs font-semibold">'.e(number_format((float) $pr->estimated_total, 2).' '.$pr->currency).'</span>')
            ->addColumn('status_badge', fn (ProcurementRequisition $pr): string => DataTableHtml::badge($pr->status->label(), $pr->status->tone()))
            ->addColumn('actions', function (ProcurementRequisition $pr) use ($request): string {
                $items = [DataTableHtml::eyeLink("/procurement/requisitions/{$pr->id}", 'View requisition')];
                if ($pr->isDraft() && $request->user()->can('update', $pr)) {
                    $items[] = DataTableHtml::editLink("/procurement/requisitions/{$pr->id}/edit", 'Edit draft');
                }

                return DataTableHtml::actions($items);
            })
            ->rawColumns(['requisition_number', 'title', 'requester_name', 'cost_center_label', 'needed_by_date', 'priority_badge', 'estimated_total', 'status_badge', 'actions'])
            ->only(['requisition_number', 'title', 'requester_name', 'cost_center_label', 'needed_by_date', 'priority_badge', 'estimated_total', 'status_badge', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $priorityFilter = trim((string) $request->query('priority', ''));
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = ProcurementRequisition::query()
            ->with(['requester:id,name', 'costCenter:id,code,name', 'organizationalUnit:id,name', 'preferredVendor:id,name'])
            ->when($statusFilter !== '' && $statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($priorityFilter !== '' && $priorityFilter !== 'all', fn ($q) => $q->where('priority', $priorityFilter))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'procurement-requisitions',
            sheetTitle: 'Purchase Requisitions',
            headers: ['PR #', 'Title', 'Requested By', 'Department', 'Cost Center', 'Preferred Vendor', 'Needed By', 'Priority', 'Estimated Total', 'Currency', 'Status'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var ProcurementRequisition $pr */
                $pr = $model;

                return [
                    $pr->requisition_number,
                    $pr->title,
                    $pr->requester?->name ?? '—',
                    $pr->organizationalUnit?->name ?? '',
                    $pr->costCenter ? "{$pr->costCenter->code} — {$pr->costCenter->name}" : '',
                    $pr->preferredVendor?->name ?? '',
                    $pr->needed_by_date ? EthiopianCalendar::formatForMode($pr->needed_by_date, $calendarMode) : '',
                    $pr->priority->label(),
                    number_format((float) $pr->estimated_total, 2, '.', ''),
                    $pr->currency,
                    $pr->status->label(),
                ];
            },
        );
    }

    public function create(Request $request): Response
    {
        return Inertia::render('procurement/requisitions/form', [
            'requisition' => null,
            'prefill_item' => $this->resolvePrefillItem($request),
            'prefill_line_index' => $request->filled('line_index') ? max(0, $request->integer('line_index')) : null,
            ...$this->formOptions($request),
        ]);
    }

    public function store(ProcurementRequisitionRequest $request): RedirectResponse
    {
        $requisition = $this->requisitions->createDraft($request->validated(), $request->user());

        return redirect()
            ->route('procurement.requisitions.show', $requisition)
            ->with('status', "Purchase requisition {$requisition->requisition_number} created as draft.");
    }

    public function edit(Request $request, ProcurementRequisition $requisition): Response
    {
        $requisition->load('items.inventoryItem:id,code,name,unit');

        return Inertia::render('procurement/requisitions/form', [
            'requisition' => [
                'id' => $requisition->id,
                'requisition_number' => $requisition->requisition_number,
                'title' => $requisition->title,
                'organizational_unit_id' => $requisition->organizational_unit_id,
                'cost_center_id' => $requisition->cost_center_id,
                'project_id' => $requisition->project_id,
                'preferred_vendor_id' => $requisition->preferred_vendor_id,
                'needed_by_date' => $requisition->needed_by_date?->toDateString() ?? '',
                'priority' => $requisition->priority->value,
                'currency' => $requisition->currency,
                'justification' => $requisition->justification ?? '',
                'items' => $requisition->items->map(fn ($item): array => [
                    'inventory_item_id' => $item->inventory_item_id,
                    'description' => $item->description,
                    'quantity' => (float) $item->quantity,
                    'unit_of_measure' => $item->unit_of_measure ?? '',
                    'estimated_unit_price' => (float) $item->estimated_unit_price,
                    'expense_account_id' => $item->expense_account_id,
                    'notes' => $item->notes ?? '',
                ])->all(),
            ],
            'prefill_item' => $this->resolvePrefillItem($request),
            'prefill_line_index' => $request->filled('line_index') ? max(0, $request->integer('line_index')) : null,
            ...$this->formOptions($request),
        ]);
    }

    public function update(ProcurementRequisitionRequest $request, ProcurementRequisition $requisition): RedirectResponse
    {
        $updated = $this->requisitions->updateDraft($requisition, $request->validated());

        return redirect()
            ->route('procurement.requisitions.show', $updated)
            ->with('status', "Purchase requisition {$updated->requisition_number} updated.");
    }

    public function show(Request $request, ProcurementRequisition $requisition): Response
    {
        $requisition->load([
            'requester:id,name,email',
            'organizationalUnit:id,name',
            'costCenter:id,code,name',
            'project:id,project_number,name',
            'preferredVendor:id,vendor_number,name',
            'approver:id,name',
            'rejecter:id,name',
            'items.expenseAccount:id,code,name',
            'items.inventoryItem:id,code,name,unit',
            'purchaseOrders.vendor:id,name',
        ]);

        $user = $request->user();

        return Inertia::render('procurement/requisitions/show', [
            'requisition' => [
                'id' => $requisition->id,
                'requisition_number' => $requisition->requisition_number,
                'title' => $requisition->title,
                'requester_name' => $requisition->requester?->name ?? '—',
                'requester_email' => $requisition->requester?->email,
                'department_name' => $requisition->organizationalUnit?->name,
                'cost_center_label' => $requisition->costCenter ? "{$requisition->costCenter->code} — {$requisition->costCenter->name}" : null,
                'project_label' => $requisition->project ? "{$requisition->project->project_number} — {$requisition->project->name}" : null,
                'preferred_vendor_id' => $requisition->preferred_vendor_id,
                'preferred_vendor_name' => $requisition->preferredVendor?->name,
                'needed_by_date' => $requisition->needed_by_date?->toDateString(),
                'priority' => $requisition->priority->value,
                'priority_label' => $requisition->priority->label(),
                'priority_tone' => $requisition->priority->tone(),
                'currency' => $requisition->currency,
                'estimated_total' => (float) $requisition->estimated_total,
                'status' => $requisition->status->value,
                'status_label' => $requisition->status->label(),
                'status_tone' => $requisition->status->tone(),
                'justification' => $requisition->justification,
                'submitted_at' => $requisition->submitted_at?->toIso8601String(),
                'approved_by_name' => $requisition->approver?->name,
                'approved_at' => $requisition->approved_at?->toIso8601String(),
                'rejected_by_name' => $requisition->rejecter?->name,
                'rejected_at' => $requisition->rejected_at?->toIso8601String(),
                'rejection_reason' => $requisition->rejection_reason,
                'created_at' => $requisition->created_at?->toIso8601String(),
                'items' => $requisition->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'inventory_item_id' => $item->inventory_item_id,
                    'inventory_item_code' => $item->inventoryItem?->code,
                    'inventory_item_name' => $item->inventoryItem?->name,
                    'description' => $item->description,
                    'quantity' => (float) $item->quantity,
                    'unit_of_measure' => $item->unit_of_measure,
                    'estimated_unit_price' => (float) $item->estimated_unit_price,
                    'estimated_line_total' => (float) $item->estimated_line_total,
                    'account_label' => $item->expenseAccount ? "{$item->expenseAccount->code} — {$item->expenseAccount->name}" : null,
                    'notes' => $item->notes,
                ])->all(),
                'purchase_orders' => $requisition->purchaseOrders->map(fn (ProcurementOrder $po): array => [
                    'id' => $po->id,
                    'po_number' => $po->po_number,
                    'vendor_name' => $po->vendor?->name ?? '—',
                    'total' => (float) $po->total,
                    'currency' => $po->currency,
                    'status_label' => $po->status->label(),
                    'status_tone' => $po->status->tone(),
                ])->all(),
            ],
            'budget_impact' => $this->requisitions->budgetImpact($requisition),
            'vendor_options' => FinanceVendor::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'vendor_number', 'name', 'payment_terms_days'])
                ->map(fn (FinanceVendor $v): array => [
                    'id' => $v->id,
                    'label' => "{$v->name} ({$v->vendor_number})",
                    'payment_terms_days' => (int) $v->payment_terms_days,
                ])
                ->all(),
            'tax_rate_options' => FinanceTaxRate::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'rate'])
                ->map(fn (FinanceTaxRate $t): array => [
                    'id' => $t->id,
                    'label' => "{$t->name} ({$t->rate}%)",
                ])
                ->all(),
            'can' => [
                'update' => $user->can('update', $requisition),
                'submit' => $user->can('submit', $requisition),
                'approve' => $user->can('approve', $requisition),
                'reject' => $user->can('reject', $requisition),
                'cancel' => $user->can('cancel', $requisition),
                'convert_to_order' => $requisition->isApproved() && $user->can('create', ProcurementOrder::class),
            ],
        ]);
    }

    public function submit(Request $request, ProcurementRequisition $requisition): RedirectResponse
    {
        $this->requisitions->submit($requisition, $request->user());

        return back()->with('status', "Requisition {$requisition->requisition_number} submitted for approval.");
    }

    public function approve(Request $request, ProcurementRequisition $requisition): RedirectResponse
    {
        $this->requisitions->approve($requisition, $request->user());

        return back()->with('status', "Requisition {$requisition->requisition_number} approved.");
    }

    public function reject(Request $request, ProcurementRequisition $requisition): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->requisitions->reject($requisition, $validated['rejection_reason'], $request->user());

        return back()->with('status', "Requisition {$requisition->requisition_number} rejected.");
    }

    public function cancel(Request $request, ProcurementRequisition $requisition): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->requisitions->cancel($requisition, $validated['reason'] ?? null, $request->user());

        return back()->with('status', "Requisition {$requisition->requisition_number} cancelled.");
    }

    public function convertToOrder(Request $request, ProcurementRequisition $requisition): RedirectResponse
    {
        $validated = $request->validate([
            'vendor_id' => ['required', 'integer', 'exists:finance_vendors,id'],
            'tax_rate_id' => ['nullable', 'integer', 'exists:finance_tax_rates,id'],
            'order_date' => ['nullable', 'date'],
            'expected_delivery_date' => ['nullable', 'date'],
            'delivery_address' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $order = $this->orders->createFromRequisition($requisition, $validated, $request->user());

        return redirect()
            ->route('procurement.orders.show', $order)
            ->with('status', "Purchase order {$order->po_number} created from {$requisition->requisition_number}.");
    }

    /**
     * @return array{inventory_item_id: int, description: string, quantity: float, unit_of_measure: string}|null
     */
    private function resolvePrefillItem(Request $request): ?array
    {
        if (! $request->filled('inventory_item_id')) {
            return null;
        }

        $item = InventoryItem::query()->find($request->integer('inventory_item_id'));
        if ($item === null) {
            return null;
        }

        return [
            'inventory_item_id' => $item->id,
            'description' => $item->name,
            'quantity' => max(1, (float) $request->query('quantity', 1)),
            'unit_of_measure' => $item->unit ?: 'pcs',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Request $request): array
    {
        return [
            'can_create_inventory_item' => $request->user()?->can('create', InventoryItem::class) ?? false,
            'priority_options' => array_map(
                fn (RequisitionPriority $p): array => ['value' => $p->value, 'label' => $p->label()],
                RequisitionPriority::cases(),
            ),
            'unit_options' => OrganizationalUnit::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (OrganizationalUnit $u): array => ['id' => $u->id, 'label' => $u->name])
                ->all(),
            'cost_center_options' => FinanceCostCenter::query()
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceCostCenter $cc): array => ['id' => $cc->id, 'label' => "{$cc->code} — {$cc->name}"])
                ->all(),
            'project_options' => Project::query()
                ->orderBy('name')
                ->get(['id', 'project_number', 'name'])
                ->map(fn (Project $p): array => ['id' => $p->id, 'label' => "{$p->project_number} — {$p->name}"])
                ->all(),
            'vendor_options' => FinanceVendor::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'vendor_number', 'name'])
                ->map(fn (FinanceVendor $v): array => ['id' => $v->id, 'label' => "{$v->name} ({$v->vendor_number})"])
                ->all(),
            'expense_accounts' => FinanceAccount::query()
                ->where('is_active', true)
                ->where('type', AccountType::Expense->value)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (FinanceAccount $a): array => ['id' => $a->id, 'label' => "{$a->code} — {$a->name}"])
                ->all(),
            'inventory_items' => InventoryCatalog::options(),
        ];
    }
}
