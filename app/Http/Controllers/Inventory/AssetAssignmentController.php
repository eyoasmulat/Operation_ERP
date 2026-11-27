<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\AssetStatus;
use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\InventoryAsset;
use App\Models\InventoryAssetAssignment;
use App\Models\User;
use App\Services\Inventory\AssetAssignmentService;
use App\Support\DataTableHtml;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class AssetAssignmentController extends Controller
{
    public function __construct(
        protected readonly AssetAssignmentService $assignmentService
    ) {}

    /**
     * Display asset assignment list.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventoryAssetAssignment::query()
                ->with(['asset.item', 'employee', 'issuer', 'receiver'])
                ->latest('assigned_at');

            if ($request->filled('employee_id')) {
                $query->where('employee_id', $request->input('employee_id'));
            }

            if ($request->filled('status')) {
                if ($request->input('status') === 'active') {
                    $query->whereNull('returned_at');
                } elseif ($request->input('status') === 'returned') {
                    $query->whereNotNull('returned_at');
                } elseif ($request->input('status') === 'overdue') {
                    $query->whereNull('returned_at')
                        ->whereNotNull('expected_return_at')
                        ->where('expected_return_at', '<', now());
                }
            }

            return response()->json($query->paginate($request->integer('per_page', 25)));
        }

        $totalActive = InventoryAssetAssignment::whereNull('returned_at')->count();
        $overdue = InventoryAssetAssignment::whereNull('returned_at')
            ->whereNotNull('expected_return_at')
            ->where('expected_return_at', '<', now())
            ->count();

        $availableAssets = InventoryAsset::query()
            ->whereIn('status', [AssetStatus::Available, AssetStatus::Received])
            ->whereDoesntHave('assignments', fn ($q) => $q->whereNull('returned_at'))
            ->with('item:id,sku,name')
            ->orderBy('asset_tag')
            ->get(['id', 'asset_tag', 'item_id', 'status']);

        return Inertia::render('inventory/asset-assignments/index', [
            'employees' => EmployeeProfile::where('employment_status', 'active')->orderBy('full_name')->get(['id', 'full_name as name']),
            'available_assets' => $availableAssets,
            'stats' => [
                ['label' => 'Active Assignments', 'value' => $totalActive],
                ['label' => 'Overdue Returns', 'value' => $overdue],
            ],
            'can' => [
                'assign' => $request->user()?->can('inventory_assets.assign') ?? true,
                'return' => $request->user()?->can('inventory_assets.return') ?? true,
            ],
        ]);
    }

    /**
     * Yajra DataTable endpoint for assignments.
     */
    public function data(Request $request): JsonResponse
    {
        $assignments = InventoryAssetAssignment::query()
            ->with(['asset.item', 'employee', 'issuer', 'receiver'])
            ->select('inventory_asset_assignments.*');

        if ($request->filled('employee_id')) {
            $assignments->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('status')) {
            if ($request->input('status') === 'active') {
                $assignments->whereNull('returned_at');
            } elseif ($request->input('status') === 'returned') {
                $assignments->whereNotNull('returned_at');
            } elseif ($request->input('status') === 'overdue') {
                $assignments->whereNull('returned_at')
                    ->whereNotNull('expected_return_at')
                    ->where('expected_return_at', '<', now());
            }
        }

        return DataTables::eloquent($assignments)
            ->addColumn('asset_info', function (InventoryAssetAssignment $a) {
                return '<div class="min-w-0"><span class="font-semibold text-primary font-mono block">'.e($a->asset?->asset_tag).'</span>'
                    .'<span class="text-xs text-muted-foreground">'.e($a->asset?->item?->name ?? '—').'</span></div>';
            })
            ->addColumn('employee_name', fn (InventoryAssetAssignment $a) => $a->employee?->name ?? '—')
            ->editColumn('assigned_at', fn (InventoryAssetAssignment $a) => Carbon::parse($a->assigned_at)->format('j M Y'))
            ->addColumn('return_info', function (InventoryAssetAssignment $a) {
                if ($a->returned_at) {
                    return '<span class="text-xs text-muted-foreground">'.Carbon::parse($a->returned_at)->format('j M Y').'</span>';
                }
                if ($a->expected_return_at) {
                    $expected = Carbon::parse($a->expected_return_at);
                    if ($expected->isPast()) {
                        return DataTableHtml::badge('Overdue: '.$expected->format('j M Y'), 'rose');
                    }

                    return '<span class="text-xs text-muted-foreground">Due: '.$expected->format('j M Y').'</span>';
                }

                return '<span class="text-xs text-muted-foreground">No due date</span>';
            })
            ->addColumn('status_badge', function (InventoryAssetAssignment $a) {
                if ($a->returned_at) {
                    return DataTableHtml::badge('Returned', 'slate');
                }
                if ($a->isOverdue()) {
                    return DataTableHtml::badge('Overdue', 'rose');
                }

                return DataTableHtml::badge('Active', 'emerald');
            })
            ->addColumn('actions', function (InventoryAssetAssignment $a) {
                $buttons = [];
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$a->id.'">View</button>';

                if ($a->isActive()) {
                    $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-primary/40 text-primary hover:bg-primary/10" data-action="return" data-id="'.$a->id.'">Process Return</button>';
                }

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['asset_info', 'return_info', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Display the specified asset assignment.
     */
    public function show(InventoryAssetAssignment $assignment): JsonResponse
    {
        $assignment->load(['asset.item', 'employee', 'issuer', 'receiver', 'approver']);

        return response()->json([
            'assignment' => $assignment,
        ]);
    }

    /**
     * Assign an asset to an employee.
     */
    public function assign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'integer', 'exists:inventory_assets,id'],
            'employee_id' => ['required', 'integer', 'exists:employee_profiles,id'],
            'expected_return_at' => ['nullable', 'date', 'after_or_equal:today'],
            'approved_by' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $asset = InventoryAsset::findOrFail($validated['asset_id']);
        $employee = EmployeeProfile::findOrFail($validated['employee_id']);
        $user = $request->user() ?? User::first();

        $approver = null;
        if (! empty($validated['approved_by'])) {
            $approver = User::find($validated['approved_by']);
        }

        $expectedReturn = null;
        if (! empty($validated['expected_return_at'])) {
            $expectedReturn = new \DateTime($validated['expected_return_at']);
        }

        $assignment = $this->assignmentService->assignToEmployee(
            asset: $asset,
            employee: $employee,
            assignedBy: $user,
            expectedReturnAt: $expectedReturn,
            approvedBy: $approver,
            notes: $validated['notes'] ?? null
        );

        return response()->json([
            'message' => "Asset [{$asset->asset_tag}] assigned to {$employee->full_name} successfully.",
            'assignment' => $assignment,
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Process an asset return.
     */
    public function return(InventoryAssetAssignment $assignment, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'return_condition' => ['required', 'string', 'in:good,fair,damaged,unusable'],
            'return_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $returned = $this->assignmentService->returnFromEmployee(
            assignment: $assignment,
            receivedBy: $user,
            returnCondition: $validated['return_condition'],
            returnNotes: $validated['return_notes'] ?? null
        );

        return response()->json([
            'message' => "Asset [{$returned->asset->asset_tag}] returned successfully.",
            'assignment' => $returned,
        ]);
    }

    /**
     * Get assignment history for an asset.
     */
    public function assetHistory(InventoryAsset $asset): JsonResponse
    {
        $history = $asset->assignments()
            ->with(['employee', 'issuer', 'receiver'])
            ->orderByDesc('assigned_at')
            ->get();

        return response()->json(['history' => $history]);
    }

    /**
     * Get active assignments for an employee.
     */
    public function employeeAssets(EmployeeProfile $employee): JsonResponse
    {
        $assignments = $this->assignmentService->getEmployeeAssignments($employee);

        return response()->json([
            'employee' => $employee->only(['id', 'name', 'email']),
            'assignments' => $assignments,
        ]);
    }

    /**
     * Get all overdue assignments.
     */
    public function overdue(): JsonResponse
    {
        $overdueAssignments = $this->assignmentService->getOverdueAssignments();

        return response()->json([
            'count' => $overdueAssignments->count(),
            'assignments' => $overdueAssignments,
        ]);
    }

    /**
     * Get all currently available and assignable assets for dropdowns.
     */
    public function availableAssets(): JsonResponse
    {
        $assets = InventoryAsset::query()
            ->whereIn('status', [AssetStatus::Available, AssetStatus::Received])
            ->whereDoesntHave('assignments', fn ($q) => $q->whereNull('returned_at'))
            ->with('item:id,sku,name')
            ->orderBy('asset_tag')
            ->get(['id', 'asset_tag', 'item_id', 'status']);

        return response()->json(['assets' => $assets]);
    }
}
