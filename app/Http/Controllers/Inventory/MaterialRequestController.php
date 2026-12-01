<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ApproveMaterialRequestRequest;
use App\Http\Requests\Inventory\IssueMaterialRequestRequest;
use App\Http\Requests\Inventory\StoreMaterialRequestRequest;
use App\Models\InventoryItem;
use App\Models\InventoryMaterialRequest;
use App\Models\InventoryWarehouse;
use App\Models\OrganizationalUnit;
use App\Services\Inventory\Exceptions\InsufficientStockException;
use App\Services\Inventory\MaterialRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class MaterialRequestController extends Controller
{
    public function __construct(
        protected readonly MaterialRequestService $materialRequestService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('inventory.requests_view');

        $requests = $this->query($request)->get();
        $payload = [
            'requests' => $this->serializeRequests($requests),
            'warehouses' => $this->warehouseOptions(),
            'departments' => OrganizationalUnit::orderBy('name')->get(['id', 'name']),
            'items' => $this->itemOptions(),
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/material-requests/index', $payload + [
            'stats' => [
                ['label' => 'Total requests', 'value' => $requests->count()],
                ['label' => 'Submitted', 'value' => $requests->where('status', RequestStatus::Submitted)->count()],
                ['label' => 'Approved', 'value' => $requests->where('status', RequestStatus::Approved)->count()],
                [
                    'label' => 'Fulfilled',
                    'value' => $requests->whereIn('status', [RequestStatus::Fulfilled, RequestStatus::Closed])->count(),
                ],
            ],
            'can' => [
                'create' => $request->user()?->can('inventory.requests_create') ?? false,
                'approve' => $request->user()?->can('inventory.requests_approve') ?? false,
                'issue' => $request->user()?->can('inventory.requests_issue') ?? false,
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('inventory.requests_create');

        return Inertia::render('inventory/material-requests/create', [
            'warehouses' => $this->warehouseOptions(),
            'departments' => OrganizationalUnit::orderBy('name')->get(['id', 'name']),
            'items' => $this->itemOptions(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.requests_view');

        return response()->json([
            'requests' => $this->serializeRequests($this->query($request)->get()),
        ]);
    }

    public function store(StoreMaterialRequestRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validated();

        try {
            $materialRequest = $this->materialRequestService->create(
                $user,
                [
                    'warehouse_id' => (int) $validated['warehouse_id'],
                    'department_id' => isset($validated['department_id']) ? (int) $validated['department_id'] : null,
                    'required_date' => $validated['required_date'] ?? null,
                    'purpose' => $validated['purpose'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ],
                array_map(
                    fn (array $line): array => [
                        'item_id' => (int) $line['item_id'],
                        'quantity' => $line['quantity'],
                        'notes' => $line['notes'] ?? null,
                    ],
                    $validated['lines']
                )
            );
        } catch (InvalidArgumentException|InsufficientStockException $exception) {
            return $this->validationFailure($exception);
        }

        $message = "Material request [{$materialRequest->request_no}] created successfully.";

        if ($request->header('X-Inertia')) {
            return redirect()->route('inventory.material-requests.index')->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'request' => $this->serializeRequest($materialRequest->load(['requester', 'warehouse', 'department', 'lines'])),
        ], HttpResponse::HTTP_CREATED);
    }

    public function show(InventoryMaterialRequest $materialRequest): JsonResponse
    {
        Gate::authorize('inventory.requests_view');

        return response()->json([
            'request' => $this->serializeRequest($materialRequest->load([
                'requester:id,name',
                'warehouse:id,code,name',
                'department:id,name',
                'approver:id,name',
                'lines.item:id,code,name,unit',
            ])),
        ]);
    }

    public function submit(InventoryMaterialRequest $materialRequest, Request $request): JsonResponse
    {
        Gate::authorize('inventory.requests_create');

        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        try {
            $materialRequest = $this->materialRequestService->submit($materialRequest, $user);
        } catch (InvalidArgumentException|InsufficientStockException $exception) {
            return $this->validationFailure($exception);
        }

        return response()->json([
            'message' => "Material request [{$materialRequest->request_no}] submitted for approval.",
            'request' => $this->serializeRequest($materialRequest->load(['requester', 'warehouse', 'department', 'lines.item'])),
        ]);
    }

    public function approve(InventoryMaterialRequest $materialRequest, ApproveMaterialRequestRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validated();

        try {
            $materialRequest = $validated['action'] === 'reject'
                ? $this->materialRequestService->reject($materialRequest, $user, (string) $validated['reject_reason'])
                : $this->materialRequestService->approve($materialRequest, $user);
        } catch (InvalidArgumentException|InsufficientStockException $exception) {
            return $this->validationFailure($exception);
        }

        return response()->json([
            'message' => $validated['action'] === 'reject'
                ? "Material request [{$materialRequest->request_no}] rejected."
                : "Material request [{$materialRequest->request_no}] approved.",
            'request' => $this->serializeRequest($materialRequest->load(['requester', 'warehouse', 'department', 'approver', 'lines.item'])),
        ]);
    }

    public function issue(InventoryMaterialRequest $materialRequest, IssueMaterialRequestRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validated();
        $quantities = collect($validated['lines'])
            ->mapWithKeys(fn (array $line): array => [(int) $line['line_id'] => $line['quantity']])
            ->all();

        try {
            $materialRequest = $this->materialRequestService->issue($materialRequest, $user, $quantities);
        } catch (InvalidArgumentException|InsufficientStockException $exception) {
            return $this->validationFailure($exception);
        }

        return response()->json([
            'message' => "Materials issued for request [{$materialRequest->request_no}].",
            'request' => $this->serializeRequest($materialRequest->load(['requester', 'warehouse', 'department', 'lines.item'])),
        ]);
    }

    private function query(Request $request): Builder
    {
        $query = InventoryMaterialRequest::query()
            ->with([
                'requester:id,name',
                'warehouse:id,code,name',
                'department:id,name',
                'approver:id,name',
            ])
            ->withCount('lines')
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        return $query;
    }

    /** @return Collection<int, InventoryWarehouse> */
    private function warehouseOptions(): Collection
    {
        return InventoryWarehouse::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /** @return Collection<int, InventoryItem> */
    private function itemOptions(): Collection
    {
        return InventoryItem::query()
            ->with('category:id,name,code,track_individually')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'category_id', 'warehouse_id', 'quantity', 'unit']);
    }

    /** @param  Collection<int, InventoryMaterialRequest>  $requests */
    private function serializeRequests(Collection $requests): array
    {
        return $requests->map(fn (InventoryMaterialRequest $request): array => $this->serializeRequest($request))->all();
    }

    /** @return array<string, mixed> */
    private function serializeRequest(InventoryMaterialRequest $request): array
    {
        $status = $request->status;

        return [
            'id' => $request->id,
            'request_no' => $request->request_no,
            'created_at' => $request->created_at?->toDateString(),
            'requester' => $request->requester?->name ?? '-',
            'department' => $request->department?->name ?? '-',
            'warehouse' => $request->warehouse?->name ?? '-',
            'required_date' => $request->required_date?->toDateString(),
            'purpose' => $request->purpose,
            'notes' => $request->notes,
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_badge' => $status->badge(),
            'lines_count' => $request->lines_count ?? $request->lines()->count(),
            'lines' => $request->relationLoaded('lines')
                ? $request->lines->map(fn ($line): array => [
                    'id' => $line->id,
                    'item_id' => $line->item_id,
                    'item' => $line->item?->name ?? '-',
                    'quantity_requested' => $line->quantity_requested,
                    'quantity_reserved' => $line->quantity_reserved,
                    'quantity_issued' => $line->quantity_issued,
                ])->all()
                : [],
        ];
    }

    private function validationFailure(InvalidArgumentException|InsufficientStockException $exception): JsonResponse|RedirectResponse
    {
        if (request()->header('X-Inertia')) {
            return back()->withErrors(['message' => $exception->getMessage()])->withInput();
        }

        return response()->json(['message' => $exception->getMessage()], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
    }
}
