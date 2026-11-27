<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\MaintenanceStatus;
use App\Http\Controllers\Controller;
use App\Models\InventoryAsset;
use App\Models\InventoryAssetMaintenance;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class AssetMaintenanceController extends Controller
{
    public function __construct(
        protected readonly IdSequenceService $idSequenceService
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventoryAssetMaintenance::query()
                ->with(['asset:id,asset_tag', 'reporter:id,name', 'technician:id,name'])
                ->latest('reported_at');

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            if ($request->filled('type')) {
                $query->where('type', $request->input('type'));
            }

            if ($request->filled('asset_id')) {
                $query->where('asset_id', $request->input('asset_id'));
            }

            return response()->json($query->paginate($request->integer('per_page', 25)));
        }

        $stats = [
            ['label' => 'Total Records', 'value' => InventoryAssetMaintenance::count()],
            ['label' => 'Pending', 'value' => InventoryAssetMaintenance::where('status', MaintenanceStatus::Pending)->count()],
            ['label' => 'In Progress', 'value' => InventoryAssetMaintenance::where('status', MaintenanceStatus::InProgress)->count()],
            ['label' => 'Completed', 'value' => InventoryAssetMaintenance::where('status', MaintenanceStatus::Completed)
                ->whereMonth('completed_at', now()->month)->count()],
        ];

        return Inertia::render('inventory/asset-maintenance/index', [
            'assets' => InventoryAsset::orderBy('asset_tag')->get(['id', 'asset_tag']),
            'technicians' => User::orderBy('name')->get(['id', 'name']),
            'stats' => $stats,
            'can' => [
                'create' => $request->user()?->can('inventory_assets.edit') ?? true,
                'manage' => $request->user()?->can('inventory_assets.edit') ?? true,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('inventory/asset-maintenance/create', [
            'assets' => InventoryAsset::orderBy('asset_tag')->get(['id', 'asset_tag']),
            'technicians' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $maintenance = InventoryAssetMaintenance::query()
            ->with(['asset:id,asset_tag', 'reporter:id,name', 'technician:id,name'])
            ->select('inventory_asset_maintenance.*');

        if ($request->filled('status')) {
            $maintenance->where('status', $request->input('status'));
        }

        if ($request->filled('type')) {
            $maintenance->where('type', $request->input('type'));
        }

        if ($request->filled('asset_id')) {
            $maintenance->where('asset_id', $request->input('asset_id'));
        }

        return DataTables::eloquent($maintenance)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if (! empty($keyword)) {
                    $query->where(function ($q) use ($keyword): void {
                        $q->where('maintenance_no', 'like', "%{$keyword}%")
                            ->orWhere('problem_description', 'like', "%{$keyword}%")
                            ->orWhere('work_performed', 'like', "%{$keyword}%")
                            ->orWhereHas('asset', fn ($asset) => $asset->where('asset_tag', 'like', "%{$keyword}%"));
                    });
                }
            })
            ->addColumn('maintenance_info', function (InventoryAssetMaintenance $maintenance) {
                return '<div class="min-w-0"><span class="font-semibold text-primary font-mono block">'.e($maintenance->maintenance_no).'</span>'
                    .'<span class="text-xs text-muted-foreground">'.e(ucwords($maintenance->type)).' &bull; '.e($maintenance->asset?->asset_tag ?? 'N/A').'</span></div>';
            })
            ->addColumn('reporter_name', fn (InventoryAssetMaintenance $m) => e($m->reporter?->name ?? 'N/A'))
            ->addColumn('technician_name', fn (InventoryAssetMaintenance $m) => e($m->technician?->name ?? 'Unassigned'))
            ->addColumn('status_badge', function (InventoryAssetMaintenance $maintenance) {
                $val = is_object($maintenance->status) ? $maintenance->status->value : $maintenance->status;
                $tone = match ($val) {
                    'pending' => 'amber',
                    'in_progress' => 'blue',
                    'completed' => 'emerald',
                    'cancelled' => 'slate',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucwords(str_replace('_', ' ', $val)), $tone);
            })
            ->addColumn('cost_formatted', fn (InventoryAssetMaintenance $m) => $m->cost ? '$'.number_format($m->cost, 2) : '<span class="text-xs text-muted-foreground">—</span>')
            ->addColumn('dates', function (InventoryAssetMaintenance $maintenance) {
                $lines = [];
                if ($maintenance->reported_at) {
                    $lines[] = 'Rep: '.$maintenance->reported_at->format('M d, Y');
                }
                if ($maintenance->started_at) {
                    $lines[] = 'Start: '.$maintenance->started_at->format('M d, Y');
                }
                if ($maintenance->completed_at) {
                    $lines[] = 'Done: '.$maintenance->completed_at->format('M d, Y');
                }

                return '<span class="text-xs text-muted-foreground">'.implode('<br>', $lines).'</span>';
            })
            ->addColumn('actions', function (InventoryAssetMaintenance $maintenance) use ($request) {
                $buttons = [];
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$maintenance->id.'">View</button>';
                if ($request->user()?->can('inventory_assets.edit') ?? true) {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="edit" data-id="'.$maintenance->id.'">Edit</button>';
                }
                if ($request->user()?->can('inventory_assets.delete') ?? true) {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-rose-200 text-rose-600 hover:bg-rose-50" data-action="delete" data-id="'.$maintenance->id.'">Delete</button>';
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['maintenance_info', 'status_badge', 'cost_formatted', 'dates', 'actions'])
            ->make(true);
    }

    public function show(InventoryAssetMaintenance $maintenance): JsonResponse
    {
        $maintenance->load(['asset:id,asset_tag,brand,model', 'reporter:id,name', 'technician:id,name']);

        return response()->json(['maintenance' => $maintenance]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'exists:inventory_assets,id'],
            'type' => ['required', 'string', 'in:preventive,corrective,repair,inspection'],
            'problem_description' => ['required', 'string', 'max:1000'],
            'technician_id' => ['nullable', 'exists:users,id'],
            'external_provider' => ['nullable', 'string', 'max:255'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $maintenance = DB::transaction(function () use ($validated, $request) {
            try {
                $maintenanceNo = $this->idSequenceService->next('inventory_maintenance');
            } catch (\Throwable $e) {
                $maintenanceNo = 'MNT-'.date('Y').'-'.str_pad((string) (InventoryAssetMaintenance::max('id') + 1), 6, '0', STR_PAD_LEFT);
            }

            $maintenance = InventoryAssetMaintenance::create([
                'maintenance_no' => $maintenanceNo,
                'asset_id' => $validated['asset_id'],
                'type' => $validated['type'],
                'problem_description' => $validated['problem_description'],
                'reported_at' => now(),
                'reported_by' => $request->user()?->id ?? 1,
                'technician_id' => $validated['technician_id'] ?? null,
                'external_provider' => $validated['external_provider'] ?? null,
                'cost' => $validated['cost'] ?? null,
                'status' => MaintenanceStatus::Pending,
                'notes' => $validated['notes'] ?? null,
            ]);

            $asset = InventoryAsset::find($validated['asset_id']);
            if ($asset && $asset->status->value !== 'under_maintenance') {
                $asset->update(['status' => 'under_maintenance']);
            }

            return $maintenance;
        });

        return response()->json([
            'message' => 'Maintenance record created successfully',
            'maintenance' => $maintenance->load(['asset', 'reporter', 'technician']),
        ], HttpResponse::HTTP_CREATED);
    }

    public function update(Request $request, InventoryAssetMaintenance $maintenance): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['sometimes', 'required', 'string', 'in:preventive,corrective,repair,inspection'],
            'problem_description' => ['sometimes', 'required', 'string', 'max:1000'],
            'technician_id' => ['nullable', 'exists:users,id'],
            'external_provider' => ['nullable', 'string', 'max:255'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'status' => ['sometimes', 'required', Rule::enum(MaintenanceStatus::class)],
            'work_performed' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($validated, $maintenance) {
            if (isset($validated['status'])) {
                $newStatus = MaintenanceStatus::from($validated['status']);

                if ($newStatus === MaintenanceStatus::InProgress && ! $maintenance->started_at) {
                    $validated['started_at'] = now();
                }

                if ($newStatus === MaintenanceStatus::Completed && ! $maintenance->completed_at) {
                    $validated['completed_at'] = now();

                    $asset = $maintenance->asset;
                    if ($asset && $asset->status->value === 'under_maintenance') {
                        $asset->update(['status' => 'available']);
                    }
                }
            }

            $maintenance->update($validated);
        });

        return response()->json([
            'message' => 'Maintenance record updated successfully',
            'maintenance' => $maintenance->fresh(['asset', 'reporter', 'technician']),
        ]);
    }

    public function destroy(InventoryAssetMaintenance $maintenance): JsonResponse
    {
        DB::transaction(function () use ($maintenance) {
            $asset = $maintenance->asset;
            if ($asset && $maintenance->status !== MaintenanceStatus::Completed) {
                $otherActiveMaintenance = InventoryAssetMaintenance::where('asset_id', $asset->id)
                    ->where('id', '!=', $maintenance->id)
                    ->whereIn('status', [MaintenanceStatus::Pending, MaintenanceStatus::InProgress])
                    ->exists();

                if (! $otherActiveMaintenance && $asset->status->value === 'under_maintenance') {
                    $asset->update(['status' => 'available']);
                }
            }

            $maintenance->delete();
        });

        return response()->json(['message' => 'Maintenance record deleted successfully']);
    }

    public function assetHistory(InventoryAsset $asset): JsonResponse
    {
        $history = $asset->maintenance()
            ->with(['reporter:id,name', 'technician:id,name'])
            ->orderBy('reported_at', 'desc')
            ->get();

        return response()->json(['history' => $history]);
    }
}
