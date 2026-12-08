<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\Finance\AccountType;
use App\Enums\Procurement\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\ProcurementOrderRequest;
use App\Http\Requests\Procurement\ProcurementReceiptRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceCostCenter;
use App\Models\FinanceTaxRate;
use App\Models\FinanceVendor;
use App\Models\ProcurementOrder;
use App\Models\ProcurementOrderItem;
use App\Models\ProcurementReceipt;
use App\Models\Project;
use App\Services\Finance\FinanceTableExportService;
use App\Services\Procurement\ProcurementOrderService;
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

class ProcurementOrderController extends Controller
{
    public function __construct(
        private readonly ProcurementOrderService $orders,
    ) {}

    public function index(Request $request): Response
    {
        $openStatuses = [
            PurchaseOrderStatus::Issued->value,
            PurchaseOrderStatus::PartiallyReceived->value,
        ];

        $summary = [
            'draft_count' => ProcurementOrder::query()->where('status', PurchaseOrderStatus::Draft->value)->count(),
            'open_po_count' => ProcurementOrder::query()->whereIn('status', $openStatuses)->count(),
            'open_po_total' => (float) ProcurementOrder::query()->whereIn('status', $openStatuses)->sum('total'),
            'awaiting_bill_count' => ProcurementOrder::query()
                ->whereNull('finance_bill_id')
                ->whereIn('status', [PurchaseOrderStatus::PartiallyReceived->value, PurchaseOrderStatus::Received->value])
                ->count(),
            'billed_total' => (float) ProcurementOrder::query()->where('status', PurchaseOrderStatus::Billed->value)->sum('total'),
        ];

        return Inertia::render('procurement/orders/index', [
            'summary' => $summary,
            'status_options' => array_map(
                fn (PurchaseOrderStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                PurchaseOrderStatus::cases(),
            ),
            'vendor_options' => FinanceVendor::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (FinanceVendor $v): array => ['id' => $v->id, 'label' => $v->name])
                ->all(),
            'can' => [
                'create' => $request->user()->can('create', ProcurementOrder::class),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $vendorFilter = $request->integer('vendor_id') ?: null;
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = ProcurementOrder::query()
            ->with(['vendor:id,vendor_number,name', 'costCenter:id,code,name', 'requisition:id,requisition_number', 'financeBill:id,bill_number'])
            ->when($statusFilter !== '' && $statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($vendorFilter !== null, fn ($q) => $q->where('vendor_id', $vendorFilter))
            ->orderByDesc('order_date')
            ->orderByDesc('id');

        return DataTables::eloquent($query)
            ->editColumn('po_number', fn (ProcurementOrder $po): string => '<a data-inertia-link href="/procurement/orders/'.$po->id.'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($po->po_number).'</a>'
                .($po->requisition ? '<div class="font-mono text-[11px] text-muted-foreground">PR: '.e($po->requisition->requisition_number).'</div>' : ''))
            ->addColumn('vendor_name', fn (ProcurementOrder $po): string => '<span class="font-medium text-foreground">'.e($po->vendor?->name ?? '—').'</span>')
            ->addColumn('cost_center_label', fn (ProcurementOrder $po): string => $po->costCenter
                ? '<span class="font-mono text-xs text-muted-foreground">'.e($po->costCenter->code.' — '.$po->costCenter->name).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->editColumn('order_date', fn (ProcurementOrder $po): string => '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($po->order_date, $calendarMode)).'</span>')
            ->editColumn('expected_delivery_date', fn (ProcurementOrder $po): string => $po->expected_delivery_date
                ? '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($po->expected_delivery_date, $calendarMode)).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->editColumn('total', fn (ProcurementOrder $po): string => '<span class="font-mono text-xs font-semibold">'.e(number_format((float) $po->total, 2).' '.$po->currency).'</span>')
            ->addColumn('status_badge', fn (ProcurementOrder $po): string => DataTableHtml::badge($po->status->label(), $po->status->tone())
                .($po->financeBill ? '<div class="mt-0.5 font-mono text-[10px] text-muted-foreground">Bill: '.e($po->financeBill->bill_number).'</div>' : ''))
            ->addColumn('actions', function (ProcurementOrder $po) use ($request): string {
                $items = [DataTableHtml::eyeLink("/procurement/orders/{$po->id}", 'View purchase order')];
                if ($po->isDraft() && $request->user()->can('update', $po)) {
                    $items[] = DataTableHtml::editLink("/procurement/orders/{$po->id}/edit", 'Edit draft PO');
                }

                return DataTableHtml::actions($items);
            })
            ->rawColumns(['po_number', 'vendor_name', 'cost_center_label', 'order_date', 'expected_delivery_date', 'total', 'status_badge', 'actions'])
            ->only(['po_number', 'vendor_name', 'cost_center_label', 'order_date', 'expected_delivery_date', 'total', 'status_badge', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $vendorFilter = $request->integer('vendor_id') ?: null;
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = ProcurementOrder::query()
            ->with(['vendor:id,vendor_number,name', 'costCenter:id,code,name', 'requisition:id,requisition_number', 'financeBill:id,bill_number'])
            ->when($statusFilter !== '' && $statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($vendorFilter !== null, fn ($q) => $q->where('vendor_id', $vendorFilter))
            ->orderByDesc('order_date')
            ->orderByDesc('id');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'procurement-orders',
            sheetTitle: 'Purchase Orders',
            headers: ['PO #', 'Requisition #', 'Vendor', 'Cost Center', 'Order Date', 'Expected Delivery', 'Subtotal', 'Tax', 'Total', 'Currency', 'Status', 'Vendor Bill #'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var ProcurementOrder $po */
                $po = $model;

                return [
                    $po->po_number,
                    $po->requisition?->requisition_number ?? '',
                    $po->vendor?->name ?? '—',
                    $po->costCenter ? "{$po->costCenter->code} — {$po->costCenter->name}" : '',
                    EthiopianCalendar::formatForMode($po->order_date, $calendarMode),
                    $po->expected_delivery_date ? EthiopianCalendar::formatForMode($po->expected_delivery_date, $calendarMode) : '',
                    number_format((float) $po->subtotal, 2, '.', ''),
                    number_format((float) $po->tax_total, 2, '.', ''),
                    number_format((float) $po->total, 2, '.', ''),
                    $po->currency,
                    $po->status->label(),
                    $po->financeBill?->bill_number ?? '',
                ];
            },
        );
    }

    public function create(): Response
    {
        return Inertia::render('procurement/orders/form', [
            'order' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(ProcurementOrderRequest $request): RedirectResponse
    {
        $order = $this->orders->createDraft($request->validated(), $request->user());

        return redirect()
            ->route('procurement.orders.show', $order)
            ->with('status', "Purchase order {$order->po_number} created as draft.");
    }

    public function edit(ProcurementOrder $order): Response
    {
        $order->load('items.inventoryItem:id,code,name,unit');

        return Inertia::render('procurement/orders/form', [
            'order' => [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'vendor_id' => $order->vendor_id,
                'cost_center_id' => $order->cost_center_id,
                'project_id' => $order->project_id,
                'order_date' => $order->order_date->toDateString(),
                'expected_delivery_date' => $order->expected_delivery_date?->toDateString() ?? '',
                'currency' => $order->currency,
                'delivery_address' => $order->delivery_address ?? '',
                'terms' => $order->terms ?? '',
                'notes' => $order->notes ?? '',
                'items' => $order->items->map(fn (ProcurementOrderItem $item): array => [
                    'inventory_item_id' => $item->inventory_item_id,
                    'description' => $item->description,
                    'quantity_ordered' => (float) $item->quantity_ordered,
                    'unit_of_measure' => $item->unit_of_measure ?? '',
                    'unit_price' => (float) $item->unit_price,
                    'tax_rate_id' => $item->tax_rate_id,
                    'account_id' => $item->account_id,
                ])->all(),
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(ProcurementOrderRequest $request, ProcurementOrder $order): RedirectResponse
    {
        $updated = $this->orders->updateDraft($order, $request->validated());

        return redirect()
            ->route('procurement.orders.show', $updated)
            ->with('status', "Purchase order {$updated->po_number} updated.");
    }

    public function show(Request $request, ProcurementOrder $order): Response
    {
        $order->load([
            'requisition:id,requisition_number,title',
            'vendor:id,vendor_number,name,tax_id,email,phone,address,payment_terms_days',
            'costCenter:id,code,name',
            'project:id,project_number,name',
            'financeBill:id,bill_number,status,total',
            'issuer:id,name',
            'creator:id,name',
            'items.taxRate:id,code,name,rate',
            'items.account:id,code,name',
            'items.inventoryItem:id,code,name,unit,tracking_mode',
            'receipts.receiver:id,name',
            'receipts.items.orderItem:id,description,unit_of_measure',
            'receipts.items.serials:id,receipt_item_id,asset_tag,serial_number,condition',
        ]);

        $user = $request->user();

        $totalOrderedQty = round((float) $order->items->sum('quantity_ordered'), 2);
        $totalReceivedQty = round((float) $order->items->sum('quantity_received'), 2);
        $receivedValueSubtotal = round((float) $order->items->sum(fn (ProcurementOrderItem $i): float => round((float) $i->quantity_received * (float) $i->unit_price, 2)), 2);

        return Inertia::render('procurement/orders/show', [
            'order' => [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'requisition' => $order->requisition ? [
                    'id' => $order->requisition->id,
                    'requisition_number' => $order->requisition->requisition_number,
                    'title' => $order->requisition->title,
                ] : null,
                'vendor' => $order->vendor ? [
                    'id' => $order->vendor->id,
                    'vendor_number' => $order->vendor->vendor_number,
                    'name' => $order->vendor->name,
                    'tax_id' => $order->vendor->tax_id,
                    'email' => $order->vendor->email,
                    'phone' => $order->vendor->phone,
                    'address' => $order->vendor->address,
                ] : null,
                'cost_center_label' => $order->costCenter ? "{$order->costCenter->code} — {$order->costCenter->name}" : null,
                'project_label' => $order->project ? "{$order->project->project_number} — {$order->project->name}" : null,
                'order_date' => $order->order_date->toDateString(),
                'order_date_ec' => EthiopianCalendar::format($order->order_date),
                'expected_delivery_date' => $order->expected_delivery_date?->toDateString(),
                'expected_delivery_date_ec' => $order->expected_delivery_date ? EthiopianCalendar::format($order->expected_delivery_date) : null,
                'currency' => $order->currency,
                'subtotal' => (float) $order->subtotal,
                'tax_total' => (float) $order->tax_total,
                'total' => (float) $order->total,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'status_tone' => $order->status->tone(),
                'delivery_address' => $order->delivery_address,
                'terms' => $order->terms,
                'notes' => $order->notes,
                'issued_at' => $order->issued_at?->toIso8601String(),
                'issued_by_name' => $order->issuer?->name,
                'created_by_name' => $order->creator?->name,
                'cancelled_at' => $order->cancelled_at?->toIso8601String(),
                'cancel_reason' => $order->cancel_reason,
                'total_ordered_qty' => $totalOrderedQty,
                'total_received_qty' => $totalReceivedQty,
                'received_value_subtotal' => $receivedValueSubtotal,
                'finance_bill' => $order->financeBill ? [
                    'id' => $order->financeBill->id,
                    'bill_number' => $order->financeBill->bill_number,
                    'status_label' => $order->financeBill->status->label(),
                    'total' => (float) $order->financeBill->total,
                ] : null,
                'items' => $order->items->map(fn (ProcurementOrderItem $item): array => [
                    'id' => $item->id,
                    'inventory_item_id' => $item->inventory_item_id,
                    'inventory_item_code' => $item->inventoryItem?->code,
                    'inventory_item_name' => $item->inventoryItem?->name,
                    'tracking_mode' => $item->inventoryItem?->tracking_mode ?? 'quantity',
                    'description' => $item->description,
                    'quantity_ordered' => (float) $item->quantity_ordered,
                    'quantity_received' => (float) $item->quantity_received,
                    'remaining_quantity' => $item->remainingQuantity(),
                    'unit_of_measure' => $item->unit_of_measure,
                    'unit_price' => (float) $item->unit_price,
                    'tax_rate_label' => $item->taxRate ? "{$item->taxRate->name} ({$item->taxRate->rate}%)" : null,
                    'tax_rate_snapshot' => (float) $item->tax_rate_snapshot,
                    'account_label' => $item->account ? "{$item->account->code} — {$item->account->name}" : null,
                    'line_subtotal' => (float) $item->line_subtotal,
                    'line_tax' => (float) $item->line_tax,
                    'line_total' => (float) $item->line_total,
                ])->all(),
                'receipts' => $order->receipts->map(fn (ProcurementReceipt $grn): array => [
                    'id' => $grn->id,
                    'receipt_number' => $grn->receipt_number,
                    'received_date' => $grn->received_date->toDateString(),
                    'received_date_ec' => EthiopianCalendar::format($grn->received_date),
                    'receiver_name' => $grn->receiver?->name ?? '—',
                    'delivery_note_reference' => $grn->delivery_note_reference,
                    'notes' => $grn->notes,
                    'items' => $grn->items->map(fn ($ri): array => [
                        'id' => $ri->id,
                        'description' => $ri->orderItem?->description ?? '—',
                        'unit_of_measure' => $ri->orderItem?->unit_of_measure,
                        'quantity_received' => (float) $ri->quantity_received,
                        'quantity_delivered' => (float) $ri->quantity_delivered,
                        'quantity_rejected' => (float) $ri->quantity_rejected,
                        'condition_notes' => $ri->condition_notes,
                        'serial_units' => $ri->serials->map(fn ($serial): array => [
                            'asset_tag' => $serial->asset_tag,
                            'serial_number' => $serial->serial_number,
                            'condition' => $serial->condition->value,
                        ])->all(),
                    ])->all(),
                ])->all(),
            ],
            'can' => [
                'update' => $user->can('update', $order),
                'issue' => $user->can('issue', $order),
                'receive' => $user->can('receive', $order),
                'cancel' => $user->can('cancel', $order) && $totalReceivedQty <= 0,
                'convert_to_bill' => $user->can('convertToBill', $order),
            ],
        ]);
    }

    public function issue(Request $request, ProcurementOrder $order): RedirectResponse
    {
        $this->orders->issue($order, $request->user());

        return back()->with('status', "Purchase order {$order->po_number} issued to vendor.");
    }

    public function receive(ProcurementReceiptRequest $request, ProcurementOrder $order): RedirectResponse
    {
        $receipt = $this->orders->recordReceipt($order, $request->validated(), $request->user());

        return back()->with('status', "Goods receipt {$receipt->receipt_number} recorded against {$order->po_number}.");
    }

    public function cancel(Request $request, ProcurementOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->orders->cancel($order, $validated['cancel_reason'], $request->user());

        return back()->with('status', "Purchase order {$order->po_number} cancelled.");
    }

    public function convertToBill(Request $request, ProcurementOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'bill_date' => ['nullable', 'date'],
        ]);

        $bill = $this->orders->convertToVendorBill($order, $request->user(), $validated['bill_date'] ?? null);

        return redirect()
            ->route('finance.bills.show', $bill)
            ->with('status', "Draft vendor bill {$bill->bill_number} created via 3-way match from {$order->po_number}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'vendor_options' => FinanceVendor::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'vendor_number', 'name', 'currency', 'payment_terms_days', 'default_expense_account_id'])
                ->map(fn (FinanceVendor $v): array => [
                    'id' => $v->id,
                    'label' => "{$v->name} ({$v->vendor_number})",
                    'currency' => $v->currency ?: 'ETB',
                    'payment_terms_days' => (int) $v->payment_terms_days,
                    'default_expense_account_id' => $v->default_expense_account_id,
                ])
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
            'tax_rate_options' => FinanceTaxRate::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'rate'])
                ->map(fn (FinanceTaxRate $t): array => [
                    'id' => $t->id,
                    'label' => "{$t->name} ({$t->rate}%)",
                    'rate' => (float) $t->rate,
                ])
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
