<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ApproveMaterialRequestRequest;
use App\Http\Requests\Inventory\IssueMaterialRequestRequest;
use App\Http\Requests\Inventory\StoreMaterialRequestRequest;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\InventoryMaterialRequest;
use App\Models\InventoryMaterialRequestLine;
use App\Models\InventorySerial;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Inventory\CostingService;
use App\Services\Inventory\StockMovementService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class MaterialRequestController extends Controller
{
    public function __construct(
        protected readonly StockMovementService $stockMovementService,
        protected readonly IdSequenceService $idSequenceService
    ) {}

    /**
     * Display a paginated listing of material requests.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventoryMaterialRequest::query()
                ->with([
                    'requester:id,name',
                    'warehouse:id,code,name',
                    'project:id,name',
                    'ticket:id,ticket_number,subject',
                    'department:id,name',
                    'approver:id,name',
                ])
                ->withCount('lines')
                ->latest('id');

            if ($request->filled('warehouse_id')) {
                $query->where('warehouse_id', $request->input('warehouse_id'));
            }

            if ($request->filled('project_id')) {
                $query->where('project_id', $request->input('project_id'));
            }

            if ($request->filled('ticket_id')) {
                $query->where('ticket_id', $request->input('ticket_id'));
            }

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            $requests = $query->paginate($request->integer('per_page', 25));

            return response()->json($requests);
        }

        return Inertia::render('inventory/material-requests/index', [
            'warehouses' => InventoryWarehouse::orderBy('name')->get(['id', 'code', 'name']),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'items' => InventoryItem::orderBy('name')->get(['id', 'sku', 'name']),
            'can' => [
                'create' => $request->user()?->can('inventory.requests_create') ?? true,
                'approve' => $request->user()?->can('inventory.requests_approve') ?? true,
                'issue' => $request->user()?->can('inventory.requests_issue') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable endpoint for material requests.
     */
    public function data(Request $request): JsonResponse
    {
        $requests = InventoryMaterialRequest::query()
            ->with([
                'requester:id,name',
                'warehouse:id,code,name',
                'project:id,name',
                'ticket:id,ticket_number,subject',
                'approver:id,name',
            ])
            ->withCount('lines')
            ->select('inventory_material_requests.*');

        return DataTables::eloquent($requests)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where('request_no', 'like', "%{$keyword}%");
                }
            }, true)
            ->addColumn('request_details', function (InventoryMaterialRequest $r) {
                return '<div class="min-w-0">'
                    .'<span class="font-semibold text-primary block">'.e($r->request_no).'</span>'
                    .($r->notes ? '<span class="text-xs text-muted-foreground block truncate">'.e($r->notes).'</span>' : '')
                    .'</div>';
            })
            ->addColumn('requester_name', fn (InventoryMaterialRequest $r) => $r->requester?->name ?? '—')
            ->addColumn('destination', function (InventoryMaterialRequest $r) {
                if ($r->project) {
                    return '<span class="text-xs font-medium text-foreground">Project: '.e($r->project->name).'</span>';
                }
                if ($r->ticket) {
                    return '<span class="text-xs font-medium text-foreground">Ticket #'.e($r->ticket->ticket_number).'</span>';
                }

                return '<span class="text-xs text-muted-foreground">General</span>';
            })
            ->addColumn('warehouse_name', fn (InventoryMaterialRequest $r) => $r->warehouse?->name ?? '—')
            ->addColumn('lines_badge', fn (InventoryMaterialRequest $r) => '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-muted text-muted-foreground">'.$r->lines_count.' items</span>')
            ->addColumn('status_badge', function (InventoryMaterialRequest $r) {
                $val = $r->status->value ?? (string) $r->status;
                $tone = match ($val) {
                    'approved', 'issued' => 'emerald',
                    'partially_issued' => 'amber',
                    'submitted' => 'indigo',
                    'rejected' => 'rose',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst(str_replace('_', ' ', $val)), $tone);
            })
            ->addColumn('actions', function (InventoryMaterialRequest $r) {
                $statusVal = is_object($r->status) ? $r->status->value : $r->status;
                $buttons = [];
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$r->id.'">View</button>';
                if ($statusVal === 'draft') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-primary/40 text-primary hover:bg-primary/10" data-action="submit" data-id="'.$r->id.'">Submit</button>';
                } elseif ($statusVal === 'submitted') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-emerald-500/40 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-500/10" data-action="approve" data-id="'.$r->id.'">Approve</button>';
                } elseif ($statusVal === 'approved') {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-blue-500/40 text-blue-700 dark:text-blue-400 hover:bg-blue-500/10" data-action="issue" data-id="'.$r->id.'">Issue</button>';
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['request_details', 'destination', 'lines_badge', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created draft material request with line items.
     */
    public function store(StoreMaterialRequestRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $materialRequest = DB::transaction(function () use ($validated, $request) {
            $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);
            $requestNo = $this->generateRequestNumber();

            $newRequest = InventoryMaterialRequest::create([
                'request_no' => $requestNo,
                'requester_id' => $user?->id ?? 1,
                'warehouse_id' => $validated['warehouse_id'],
                'project_id' => $validated['project_id'] ?? null,
                'ticket_id' => $validated['ticket_id'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
                'status' => DocumentStatus::Draft,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['lines'] as $lineData) {
                InventoryMaterialRequestLine::create([
                    'request_id' => $newRequest->id,
                    'item_id' => $lineData['item_id'],
                    'quantity_requested' => $lineData['quantity_requested'],
                    'quantity_issued' => '0.0000',
                    'notes' => $lineData['notes'] ?? null,
                ]);
            }

            return $newRequest->load(['lines.item', 'warehouse', 'requester', 'project', 'ticket']);
        });

        return response()->json([
            'message' => 'Material request created successfully as draft.',
            'material_request' => $materialRequest,
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Display the specified material request with full line details and transaction history.
     */
    public function show(InventoryMaterialRequest $materialRequest): JsonResponse
    {
        $materialRequest->load([
            'requester:id,name,email',
            'warehouse:id,code,name',
            'project:id,name',
            'ticket:id,ticket_number,subject',
            'department:id,name',
            'approver:id,name,email',
            'lines.item.category',
            'lines.item.unit',
            'movements',
        ]);

        return response()->json(['material_request' => $materialRequest]);
    }

    /**
     * Submit a draft material request for review and approval.
     */
    public function submit(InventoryMaterialRequest $materialRequest, Request $request): JsonResponse
    {
        if (! $materialRequest->isDraft()) {
            return response()->json([
                'message' => 'Only draft material requests can be submitted.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $materialRequest->update([
            'status' => DocumentStatus::Submitted,
        ]);

        return response()->json([
            'message' => 'Material request submitted for approval successfully.',
            'material_request' => $materialRequest->fresh(['lines.item', 'requester']),
        ]);
    }

    /**
     * Approve or reject a submitted material request.
     */
    public function approve(InventoryMaterialRequest $materialRequest, ApproveMaterialRequestRequest $request): JsonResponse
    {
        if (! $materialRequest->isSubmitted()) {
            return response()->json([
                'message' => 'Only submitted material requests can be approved or rejected.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validated();
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        if ($validated['action'] === 'reject') {
            $materialRequest->update([
                'status' => DocumentStatus::Rejected,
                'reject_reason' => $validated['reject_reason'],
                'approved_by' => $user?->id,
                'approved_at' => now(),
            ]);

            return response()->json([
                'message' => 'Material request rejected.',
                'material_request' => $materialRequest->fresh(['lines.item', 'approver']),
            ]);
        }

        $materialRequest->update([
            'status' => DocumentStatus::Approved,
            'approved_by' => $user?->id,
            'approved_at' => now(),
            'reject_reason' => null,
        ]);

        return response()->json([
            'message' => 'Material request approved successfully.',
            'material_request' => $materialRequest->fresh(['lines.item', 'approver']),
        ]);
    }

    /**
     * Issue approved materials out of warehouse stock.
     */
    public function issue(InventoryMaterialRequest $materialRequest, IssueMaterialRequestRequest $request): JsonResponse
    {
        if (! $materialRequest->isApproved() && $materialRequest->status !== DocumentStatus::PartiallyIssued) {
            return response()->json([
                'message' => 'Materials can only be issued for approved or partially issued requests.',
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validated();
        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $result = DB::transaction(function () use ($materialRequest, $validated, $user) {
            $materialRequest->load(['warehouse', 'lines.item']);

            foreach ($validated['lines'] as $issueItem) {
                /** @var InventoryMaterialRequestLine $line */
                $line = $materialRequest->lines->firstWhere('id', $issueItem['line_id']);

                if (! $line) {
                    abort(HttpResponse::HTTP_UNPROCESSABLE_ENTITY, "Line #{$issueItem['line_id']} does not belong to this request.");
                }

                $remaining = bcsub((string) $line->quantity_requested, (string) $line->quantity_issued, CostingService::PRECISION);
                $qtyToIssue = (string) $issueItem['quantity_to_issue'];

                if (bccomp($qtyToIssue, $remaining, CostingService::PRECISION) > 0) {
                    abort(HttpResponse::HTTP_UNPROCESSABLE_ENTITY, "Cannot issue {$qtyToIssue} for item [{$line->item->sku}]. Maximum remaining: {$remaining}.");
                }

                $location = ! empty($issueItem['location_id'])
                    ? InventoryLocation::find($issueItem['location_id'])
                    : null;

                $batch = ! empty($issueItem['batch_id'])
                    ? InventoryBatch::find($issueItem['batch_id'])
                    : null;

                // Handle serialized units if provided
                if (! empty($issueItem['serial_ids']) && is_array($issueItem['serial_ids'])) {
                    foreach ($issueItem['serial_ids'] as $serialId) {
                        $serial = InventorySerial::findOrFail($serialId);
                        $this->stockMovementService->recordIssue(
                            item: $line->item,
                            warehouse: $materialRequest->warehouse,
                            quantity: '1.0000',
                            performer: $user,
                            location: $location,
                            batch: $batch,
                            serial: $serial,
                            reference: $materialRequest,
                            projectId: $materialRequest->project_id,
                            ticketId: $materialRequest->ticket_id,
                            reason: "Material Request {$materialRequest->request_no} issue",
                            approver: $materialRequest->approver,
                            movedAt: now()
                        );
                    }
                } else {
                    // Standard bulk / non-serialized issue
                    $this->stockMovementService->recordIssue(
                        item: $line->item,
                        warehouse: $materialRequest->warehouse,
                        quantity: $qtyToIssue,
                        performer: $user,
                        location: $location,
                        batch: $batch,
                        reference: $materialRequest,
                        projectId: $materialRequest->project_id,
                        ticketId: $materialRequest->ticket_id,
                        reason: "Material Request {$materialRequest->request_no} issue",
                        approver: $materialRequest->approver,
                        movedAt: now()
                    );
                }

                $line->update([
                    'quantity_issued' => bcadd((string) $line->quantity_issued, $qtyToIssue, CostingService::PRECISION),
                ]);
            }

            // Determine if request is now fully issued or partially issued
            $allLines = $materialRequest->lines()->get();
            $allIssued = $allLines->every(fn (InventoryMaterialRequestLine $l) => bccomp((string) $l->quantity_issued, (string) $l->quantity_requested, CostingService::PRECISION) >= 0);

            $newStatus = $allIssued ? DocumentStatus::Issued : DocumentStatus::PartiallyIssued;
            $materialRequest->update(['status' => $newStatus]);

            return $materialRequest->fresh(['lines.item', 'movements', 'warehouse']);
        });

        return response()->json([
            'message' => 'Materials issued successfully and deducted from warehouse stock.',
            'material_request' => $result,
        ]);
    }

    protected function generateRequestNumber(): string
    {
        try {
            return $this->idSequenceService->next('inventory_request');
        } catch (\Throwable) {
            return 'MRQ-'.now()->format('Y').'-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
    }
}
