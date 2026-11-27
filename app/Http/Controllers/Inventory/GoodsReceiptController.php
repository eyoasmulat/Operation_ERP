<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreGoodsReceiptRequest;
use App\Models\InventoryBatch;
use App\Models\InventoryGoodsReceipt;
use App\Models\InventoryGoodsReceiptLine;
use App\Models\InventoryItem;
use App\Models\InventorySerial;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Inventory\StockMovementService;
use App\Support\DataTableHtml;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class GoodsReceiptController extends Controller
{
    public function __construct(
        protected readonly StockMovementService $stockMovementService,
        protected readonly IdSequenceService $idSequenceService
    ) {}

    /**
     * Display a listing of goods receipts.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventoryGoodsReceipt::query()
                ->with(['warehouse:id,code,name', 'receiver:id,name', 'poster:id,name'])
                ->withCount('lines')
                ->latest('id');

            if ($request->filled('warehouse_id')) {
                $query->where('warehouse_id', $request->input('warehouse_id'));
            }

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            $receipts = $query->paginate($request->integer('per_page', 25));

            return response()->json($receipts);
        }

        return Inertia::render('inventory/goods-receipts/index', [
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
            'items' => InventoryItem::orderBy('name')->get(['id', 'sku', 'name', 'tracking_type']),
            'can' => [
                'create' => $request->user()?->can('inventory.grn_create') ?? true,
                'post' => $request->user()?->can('inventory.grn_post') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable endpoint for goods receipts list.
     */
    public function data(Request $request): JsonResponse
    {
        $receipts = InventoryGoodsReceipt::query()
            ->with(['warehouse:id,code,name', 'receiver:id,name', 'poster:id,name'])
            ->withCount('lines')
            ->select('inventory_goods_receipts.*');

        return DataTables::eloquent($receipts)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('receipt_no', 'like', "%{$keyword}%")
                            ->orWhere('supplier_ref', 'like', "%{$keyword}%");
                    });
                }
            }, true)
            ->addColumn('receipt_details', function (InventoryGoodsReceipt $r) {
                return '<div class="min-w-0">'
                    .'<a data-inertia-link href="/inventory/goods-receipts/'.$r->id.'" class="font-semibold text-primary hover:underline block">'.e($r->receipt_no).'</a>'
                    .($r->supplier_ref ? '<span class="text-xs text-muted-foreground block truncate">Ref: '.e($r->supplier_ref).'</span>' : '')
                    .'</div>';
            })
            ->addColumn('warehouse_name', fn (InventoryGoodsReceipt $r) => $r->warehouse?->name ?? '—')
            ->addColumn('receiver_name', fn (InventoryGoodsReceipt $r) => $r->receiver?->name ?? '—')
            ->addColumn('lines_badge', fn (InventoryGoodsReceipt $r) => '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-muted text-muted-foreground">'.$r->lines_count.' items</span>')
            ->editColumn('received_at', fn (InventoryGoodsReceipt $r) => $r->received_at ? Carbon::parse($r->received_at)->format('j M Y') : '—')
            ->addColumn('status_badge', function (InventoryGoodsReceipt $r) {
                $val = $r->status->value ?? (string) $r->status;
                $tone = match ($val) {
                    'posted' => 'emerald',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst($val), $tone);
            })
            ->addColumn('actions', function (InventoryGoodsReceipt $r) {
                $statusVal = $r->status->value ?? (string) $r->status;
                $buttons = [];
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$r->id.'">View</button>';
                if ($statusVal === 'draft') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-emerald-500/40 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-500/10" data-action="post" data-id="'.$r->id.'">Post</button>';
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['receipt_details', 'lines_badge', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created draft goods receipt with line items.
     */
    public function store(StoreGoodsReceiptRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $receipt = DB::transaction(function () use ($validated, $request) {
            $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);
            $receiptNo = $this->generateReceiptNumber();

            $goodsReceipt = InventoryGoodsReceipt::create([
                'receipt_no' => $receiptNo,
                'warehouse_id' => $validated['warehouse_id'],
                'supplier_ref' => $validated['supplier_ref'] ?? null,
                'received_at' => ! empty($validated['received_at']) ? Carbon::parse($validated['received_at']) : now(),
                'status' => DocumentStatus::Draft,
                'received_by' => $user?->id ?? 1,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['lines'] as $lineData) {
                InventoryGoodsReceiptLine::create([
                    'receipt_id' => $goodsReceipt->id,
                    'item_id' => $lineData['item_id'],
                    'location_id' => $lineData['location_id'] ?? null,
                    'quantity' => $lineData['quantity'],
                    'unit_cost' => $lineData['unit_cost'],
                    'batch_no' => $lineData['batch_no'] ?? null,
                    'expires_at' => $lineData['expires_at'] ?? null,
                    'serial_numbers' => $lineData['serial_numbers'] ?? null,
                    'notes' => $lineData['notes'] ?? null,
                ]);
            }

            return $goodsReceipt->load(['lines.item', 'warehouse', 'receiver']);
        });

        return response()->json([
            'message' => 'Goods receipt created as draft successfully.',
            'receipt' => $receipt,
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Display the specified goods receipt.
     */
    public function show(InventoryGoodsReceipt $goodsReceipt): JsonResponse
    {
        $goodsReceipt->load([
            'warehouse',
            'receiver:id,name,email',
            'poster:id,name,email',
            'lines.item.category',
            'lines.item.unit',
            'lines.location',
            'movements',
        ]);

        return response()->json(['receipt' => $goodsReceipt]);
    }

    /**
     * Post the goods receipt: commits all lines into immutable stock movements atomically.
     */
    public function post(InventoryGoodsReceipt $goodsReceipt, Request $request): JsonResponse
    {
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        if (! $user?->can('inventory.grn_post')) {
            abort(HttpResponse::HTTP_FORBIDDEN, 'You do not have permission to post goods receipts.');
        }

        if (! $goodsReceipt->isDraft()) {
            return response()->json([
                'message' => 'Only draft receipts can be posted.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $goodsReceipt->load(['lines.item', 'warehouse']);

        if ($goodsReceipt->lines->isEmpty()) {
            return response()->json([
                'message' => 'Cannot post a goods receipt with no line items.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $postedReceipt = DB::transaction(function () use ($goodsReceipt, $user) {

            foreach ($goodsReceipt->lines as $line) {
                $batch = null;
                if (! empty($line->batch_no)) {
                    $batch = InventoryBatch::firstOrCreate(
                        ['item_id' => $line->item_id, 'batch_no' => $line->batch_no],
                        ['expires_at' => $line->expires_at]
                    );
                }

                // If serial numbers are provided, register each unit
                if (! empty($line->serial_numbers) && is_array($line->serial_numbers)) {
                    foreach ($line->serial_numbers as $serialNo) {
                        $serial = InventorySerial::firstOrCreate(
                            ['item_id' => $line->item_id, 'serial_no' => $serialNo],
                            [
                                'batch_id' => $batch?->id,
                                'warehouse_id' => $goodsReceipt->warehouse_id,
                            ]
                        );

                        // Record 1 unit per serial
                        $this->stockMovementService->recordReceipt(
                            item: $line->item,
                            warehouse: $goodsReceipt->warehouse,
                            quantity: '1.0000',
                            unitCost: $line->unit_cost,
                            performer: $user,
                            location: $line->location,
                            batch: $batch,
                            serial: $serial,
                            reference: $goodsReceipt,
                            reason: "Goods Receipt {$goodsReceipt->receipt_no}",
                            movedAt: $goodsReceipt->received_at
                        );
                    }
                } else {
                    // Standard quantity receipt
                    $this->stockMovementService->recordReceipt(
                        item: $line->item,
                        warehouse: $goodsReceipt->warehouse,
                        quantity: $line->quantity,
                        unitCost: $line->unit_cost,
                        performer: $user,
                        location: $line->location,
                        batch: $batch,
                        reference: $goodsReceipt,
                        reason: "Goods Receipt {$goodsReceipt->receipt_no}",
                        movedAt: $goodsReceipt->received_at
                    );
                }
            }

            $goodsReceipt->update([
                'status' => DocumentStatus::Posted,
                'posted_by' => $user->id,
                'posted_at' => now(),
            ]);

            return $goodsReceipt->fresh(['lines.item', 'movements', 'warehouse', 'poster']);
        });

        return response()->json([
            'message' => 'Goods receipt posted successfully. Stock levels and ledger movements updated.',
            'receipt' => $postedReceipt,
        ]);
    }

    protected function generateReceiptNumber(): string
    {
        try {
            return $this->idSequenceService->next('inventory_grn');
        } catch (\Throwable) {
            return 'GRN-'.now()->format('Y').'-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
    }
}
