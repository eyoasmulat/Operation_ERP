<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\FinanceVendor;
use App\Models\ProcurementReceipt;
use App\Models\ProcurementReceiptItem;
use App\Services\Finance\FinanceTableExportService;
use App\Support\DataTableHtml;
use App\Support\EthiopianCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ProcurementReceiptController extends Controller
{
    private function authorizeView(Request $request): void
    {
        $user = $request->user();

        abort_unless(
            $user !== null && ($user->can('procurement_orders.view') || $user->can('inventory.items_view')),
            403,
        );
    }

    public function index(Request $request): Response
    {
        $this->authorizeView($request);

        $monthStart = now()->startOfMonth()->toDateString();

        $summary = [
            'total_receipts' => ProcurementReceipt::query()->count(),
            'this_month_receipts' => ProcurementReceipt::query()->whereDate('received_date', '>=', $monthStart)->count(),
            'total_units_received' => round((float) ProcurementReceiptItem::query()->sum('quantity_received'), 2),
            'unique_pos_received' => ProcurementReceipt::query()->distinct('purchase_order_id')->count('purchase_order_id'),
        ];

        return Inertia::render('inventory/receipts/index', [
            'summary' => $summary,
            'vendor_options' => FinanceVendor::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (FinanceVendor $v): array => ['id' => $v->id, 'label' => $v->name])
                ->all(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorizeView($request);

        $vendorFilter = $request->integer('vendor_id') ?: null;
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = ProcurementReceipt::query()
            ->with(['order.vendor:id,name', 'receiver:id,name', 'items'])
            ->when($vendorFilter !== null, function ($q) use ($vendorFilter): void {
                $q->whereHas('order', fn ($sub) => $sub->where('vendor_id', $vendorFilter));
            })
            ->orderByDesc('received_date')
            ->orderByDesc('id');

        return DataTables::eloquent($query)
            ->editColumn('receipt_number', fn (ProcurementReceipt $grn): string => '<a data-inertia-link href="/procurement/orders/'.$grn->purchase_order_id.'" class="font-mono text-xs font-semibold text-primary hover:underline">'.e($grn->receipt_number).'</a>')
            ->addColumn('po_number', fn (ProcurementReceipt $grn): string => $grn->order
                ? '<a data-inertia-link href="/procurement/orders/'.$grn->order->id.'" class="font-mono text-xs font-medium text-foreground hover:underline">'.e($grn->order->po_number).'</a>'
                : '—')
            ->addColumn('vendor_name', fn (ProcurementReceipt $grn): string => '<span class="font-medium text-foreground">'.e($grn->order?->vendor?->name ?? '—').'</span>')
            ->editColumn('received_date', fn (ProcurementReceipt $grn): string => '<span class="font-mono text-xs text-muted-foreground">'.e(EthiopianCalendar::formatForMode($grn->received_date, $calendarMode)).'</span>')
            ->editColumn('delivery_note_reference', fn (ProcurementReceipt $grn): string => $grn->delivery_note_reference
                ? '<span class="font-mono text-xs text-foreground">'.e($grn->delivery_note_reference).'</span>'
                : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('receiver_name', fn (ProcurementReceipt $grn): string => '<span class="text-xs text-foreground">'.e($grn->receiver?->name ?? '—').'</span>')
            ->addColumn('items_summary', function (ProcurementReceipt $grn): string {
                $lines = $grn->items->count();
                $qty = round((float) $grn->items->sum('quantity_received'), 2);

                return '<span class="font-mono text-xs font-semibold text-emerald-700">'.e("{$qty} units").'</span>'
                    .'<div class="text-[11px] text-muted-foreground">'.e("{$lines} line(s)").'</div>';
            })
            ->addColumn('actions', fn (ProcurementReceipt $grn): string => DataTableHtml::actions([
                DataTableHtml::eyeLink("/procurement/orders/{$grn->purchase_order_id}", 'Open purchase order'),
            ]))
            ->rawColumns(['receipt_number', 'po_number', 'vendor_name', 'received_date', 'delivery_note_reference', 'receiver_name', 'items_summary', 'actions'])
            ->only(['receipt_number', 'po_number', 'vendor_name', 'received_date', 'delivery_note_reference', 'receiver_name', 'items_summary', 'actions'])
            ->toJson();
    }

    public function export(Request $request, FinanceTableExportService $exporter): StreamedResponse
    {
        $this->authorizeView($request);

        $vendorFilter = $request->integer('vendor_id') ?: null;
        $calendarMode = trim((string) $request->query('calendar_mode', 'dual'));
        if (! in_array($calendarMode, ['gregorian', 'ethiopian', 'dual'], true)) {
            $calendarMode = 'dual';
        }

        $query = ProcurementReceipt::query()
            ->with(['order.vendor:id,name', 'receiver:id,name', 'items'])
            ->when($vendorFilter !== null, function ($q) use ($vendorFilter): void {
                $q->whereHas('order', fn ($sub) => $sub->where('vendor_id', $vendorFilter));
            })
            ->orderByDesc('received_date')
            ->orderByDesc('id');

        return $exporter->stream(
            query: $query,
            format: (string) $request->query('format', 'csv'),
            filenamePrefix: 'inventory-receipts',
            sheetTitle: 'Goods Receipts',
            headers: ['GRN #', 'PO #', 'Vendor', 'Received Date', 'Delivery Note #', 'Received By', 'Lines', 'Total Units', 'Notes'],
            rowMapper: function ($model) use ($calendarMode): array {
                /** @var ProcurementReceipt $grn */
                $grn = $model;

                return [
                    $grn->receipt_number,
                    $grn->order?->po_number ?? '—',
                    $grn->order?->vendor?->name ?? '—',
                    EthiopianCalendar::formatForMode($grn->received_date, $calendarMode),
                    $grn->delivery_note_reference ?? '',
                    $grn->receiver?->name ?? '—',
                    $grn->items->count(),
                    number_format((float) $grn->items->sum('quantity_received'), 2, '.', ''),
                    $grn->notes ?? '',
                ];
            },
        );
    }
}
