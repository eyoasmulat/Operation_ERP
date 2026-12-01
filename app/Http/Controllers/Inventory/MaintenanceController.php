<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\MaintenanceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreMaintenanceRequest;
use App\Http\Requests\Inventory\UpdateMaintenanceRequest;
use App\Models\InventoryItem;
use App\Models\InventoryMaintenance;
use App\Services\Inventory\MaintenanceService;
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

class MaintenanceController extends Controller
{
    public function __construct(
        protected readonly MaintenanceService $maintenanceService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('inventory.maintenance_view');

        $payload = $this->pageData($request);

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/maintenance/index', $payload);
    }

    public function create(): Response
    {
        Gate::authorize('inventory.maintenance_manage');

        return Inertia::render('inventory/maintenance/create', [
            'items' => $this->itemOptions(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('inventory.maintenance_view');

        return response()->json([
            'records' => $this->serializeRecords($this->query($request)->get()),
        ]);
    }

    public function show(InventoryMaintenance $maintenance): JsonResponse
    {
        Gate::authorize('inventory.maintenance_view');

        return response()->json([
            'record' => $this->serializeRecord($maintenance->load([
                'item:id,code,name,category_id,warehouse_id',
                'item.category:id,name,code',
                'item.warehouse:id,code,name',
                'reporter:id,name',
            ])),
        ]);
    }

    public function store(StoreMaintenanceRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validated();
        $item = InventoryItem::query()->findOrFail($validated['item_id']);

        try {
            $record = $this->maintenanceService->create($item, [
                'type' => $validated['type'] ?? null,
                'issue' => $validated['issue'],
                'reported_at' => $validated['reported_at'] ?? null,
                'technician' => $validated['technician'] ?? null,
                'technician_email' => $validated['technician_email'] ?? null,
                'estimated_cost' => $validated['estimated_cost'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ], $user);
        } catch (InvalidArgumentException $exception) {
            return $this->validationFailure($exception);
        }

        $message = "Maintenance record [{$record->maintenance_no}] created.";

        if ($request->header('X-Inertia')) {
            return redirect()->route('inventory.maintenance.index')->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'record' => $this->serializeRecord($record->load(['item', 'reporter'])),
        ], HttpResponse::HTTP_CREATED);
    }

    public function update(UpdateMaintenanceRequest $request, InventoryMaintenance $maintenance): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        $validated = $request->validated();

        try {
            $record = match ($validated['action']) {
                'start' => $this->maintenanceService->start($maintenance, $user),
                'complete' => $this->maintenanceService->complete($maintenance, $user, [
                    'work_performed' => $validated['work_performed'] ?? null,
                    'condition' => $validated['condition'] ?? null,
                    'retire' => $request->boolean('retire'),
                ]),
                'cancel' => $this->maintenanceService->cancel($maintenance, $user),
            };
        } catch (InvalidArgumentException $exception) {
            return $this->validationFailure($exception);
        }

        return response()->json([
            'message' => "Maintenance record [{$record->maintenance_no}] updated.",
            'record' => $this->serializeRecord($record->load(['item', 'reporter'])),
        ]);
    }

    public function destroy(Request $request, InventoryMaintenance $maintenance): JsonResponse|RedirectResponse
    {
        Gate::authorize('inventory.maintenance_manage');

        $user = $request->user();
        abort_unless($user !== null, HttpResponse::HTTP_FORBIDDEN);

        if ($maintenance->isOpen()) {
            try {
                $this->maintenanceService->cancel($maintenance, $user);
            } catch (InvalidArgumentException $exception) {
                return $this->validationFailure($exception);
            }
        }

        $number = $maintenance->maintenance_no;
        $maintenance->delete();

        return response()->json(['message' => "Maintenance record [{$number}] deleted."]);
    }

    /** @return array<string, mixed> */
    private function pageData(Request $request): array
    {
        $records = $this->query($request)->get();

        return [
            'records' => $this->serializeRecords($records),
            'items' => $this->itemOptions(),
            'stats' => [
                ['label' => 'Total records', 'value' => $records->count()],
                ['label' => 'Open', 'value' => $records->filter(fn (InventoryMaintenance $record): bool => $record->isOpen())->count()],
                ['label' => 'In progress', 'value' => $records->where('status', MaintenanceStatus::InProgress)->count()],
                ['label' => 'Completed', 'value' => $records->where('status', MaintenanceStatus::Completed)->count()],
            ],
            'can' => [
                'manage' => $request->user()?->can('inventory.maintenance_manage') ?? false,
            ],
        ];
    }

    private function query(Request $request): Builder
    {
        $query = InventoryMaintenance::query()
            ->with([
                'item:id,code,name,category_id,warehouse_id',
                'item.category:id,name,code',
                'item.warehouse:id,code,name',
                'reporter:id,name',
            ])
            ->latest('reported_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        return $query;
    }

    /** @return Collection<int, InventoryItem> */
    private function itemOptions(): Collection
    {
        return InventoryItem::query()
            ->with('category:id,name,code')
            ->whereHas('category', fn (Builder $query): Builder => $query->where('track_individually', true))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'category_id', 'item_status']);
    }

    /** @param  Collection<int, InventoryMaintenance>  $records */
    private function serializeRecords(Collection $records): array
    {
        return $records->map(fn (InventoryMaintenance $record): array => $this->serializeRecord($record))->all();
    }

    /** @return array<string, mixed> */
    private function serializeRecord(InventoryMaintenance $record): array
    {
        $status = $record->status;

        return [
            'id' => $record->id,
            'maintenance_no' => $record->maintenance_no,
            'created_at' => $record->created_at?->toDateString(),
            'item_id' => $record->item_id,
            'item_code' => $record->item?->code ?? '',
            'item_name' => $record->item?->name ?? '-',
            'type' => $record->type->value,
            'type_label' => $record->type->label(),
            'issue' => $record->issue,
            'reported_at' => $record->reported_at?->toDateString(),
            'technician' => $record->technician,
            'technician_email' => $record->technician_email,
            'estimated_cost' => $record->estimated_cost,
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_badge' => $status->badge(),
            'work_performed' => $record->work_performed,
            'started_at' => $record->started_at?->toDateString(),
            'completed_at' => $record->completed_at?->toDateString(),
            'action' => match ($status) {
                MaintenanceStatus::Reported, MaintenanceStatus::Pending => 'start',
                MaintenanceStatus::InProgress => 'complete',
                default => null,
            },
        ];
    }

    private function validationFailure(InvalidArgumentException $exception): JsonResponse|RedirectResponse
    {
        if (request()->header('X-Inertia')) {
            return back()->withErrors(['message' => $exception->getMessage()])->withInput();
        }

        return response()->json(['message' => $exception->getMessage()], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
    }
}
