<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\InventoryAsset;
use App\Models\InventorySoftwareLicense;
use App\Models\InventorySoftwareLicenseAssignment;
use App\Models\User;
use App\Services\IdSequenceService;
use App\Services\Inventory\SoftwareLicenseService;
use App\Support\DataTableHtml;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Yajra\DataTables\Facades\DataTables;

class SoftwareLicenseController extends Controller
{
    public function __construct(
        protected readonly SoftwareLicenseService $licenseService,
        protected readonly IdSequenceService $idSequenceService
    ) {}

    /**
     * Display software licenses list.
     */
    public function index(Request $request): Response|JsonResponse
    {
        if ($request->wantsJson()) {
            $query = InventorySoftwareLicense::query()
                ->withCount('activeAssignments')
                ->latest('id');

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            if ($request->filled('search')) {
                $search = $request->input('search');
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('vendor', 'like', "%{$search}%");
                });
            }

            return response()->json($query->paginate($request->integer('per_page', 25)));
        }

        $totalLicenses = InventorySoftwareLicense::count();
        $active = InventorySoftwareLicense::where('status', 'active')->count();
        $expiringSoon = InventorySoftwareLicense::where('status', 'active')
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [now(), now()->addDays(30)])
            ->count();

        return Inertia::render('inventory/software-licenses/index', [
            'stats' => [
                ['label' => 'Total Licenses', 'value' => $totalLicenses],
                ['label' => 'Active', 'value' => $active],
                ['label' => 'Expiring Soon', 'value' => $expiringSoon],
            ],
            'can' => [
                'create' => $request->user()?->can('inventory_licenses.manage') ?? true,
                'manage' => $request->user()?->can('inventory_licenses.manage') ?? true,
                'view_keys' => $request->user()?->can('inventory_licenses.view_keys') ?? false,
            ],
        ]);
    }

    /**
     * Show the form for creating a new software license.
     */
    public function create(): Response
    {
        return Inertia::render('inventory/software-licenses/create');
    }

    /**
     * Yajra DataTable endpoint for licenses.
     */
    public function data(Request $request): JsonResponse
    {
        $licenses = InventorySoftwareLicense::query()
            ->withCount('activeAssignments')
            ->select('inventory_software_licenses.*');

        if ($request->filled('status')) {
            $licenses->where('status', $request->input('status'));
        }

        return DataTables::eloquent($licenses)
            ->filter(function ($query) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword) {
                    $query->where(function ($q) use ($keyword) {
                        $q->where('name', 'like', "%{$keyword}%")
                            ->orWhere('vendor', 'like', "%{$keyword}%")
                            ->orWhere('license_no', 'like', "%{$keyword}%");
                    });
                }
            }, true)
            ->addColumn('license_info', function (InventorySoftwareLicense $l) {
                return '<div class="min-w-0"><span class="font-semibold text-foreground block">'.e($l->name).'</span>'
                    .'<span class="text-xs text-muted-foreground font-mono">'.e($l->license_no).'</span>'
                    .($l->vendor ? '<span class="text-xs text-muted-foreground block">'.e($l->vendor).'</span>' : '')
                    .'</div>';
            })
            ->editColumn('license_type', fn (InventorySoftwareLicense $l) => '<span class="text-xs">'.ucfirst(str_replace('_', ' ', $l->license_type)).'</span>')
            ->addColumn('seats_info', function (InventorySoftwareLicense $l) {
                $assigned = $l->active_assignments_count ?? 0;
                $available = $l->purchased_seats - $assigned;
                $tone = $available > 0 ? 'emerald' : 'rose';

                return '<span class="text-xs font-medium text-foreground">'.$assigned.' / '.$l->purchased_seats.' assigned</span><br>'
                    .DataTableHtml::badge($available.' available', $tone);
            })
            ->addColumn('expiry_info', function (InventorySoftwareLicense $l) {
                if (! $l->expiry_date) {
                    return '<span class="text-xs text-muted-foreground">Perpetual</span>';
                }
                $expiry = Carbon::parse($l->expiry_date);
                if ($expiry->isPast()) {
                    return DataTableHtml::badge('Expired: '.$expiry->format('j M Y'), 'rose');
                }
                if ($expiry->diffInDays(now()) <= 30) {
                    return DataTableHtml::badge('Expires: '.$expiry->format('j M Y'), 'amber');
                }

                return '<span class="text-xs text-muted-foreground">'.$expiry->format('j M Y').'</span>';
            })
            ->addColumn('status_badge', function (InventorySoftwareLicense $l) {
                $tone = match ($l->status) {
                    'active' => 'emerald',
                    'expired' => 'rose',
                    'cancelled', 'suspended' => 'slate',
                    default => 'slate',
                };

                return DataTableHtml::badge(ucfirst($l->status), $tone);
            })
            ->addColumn('actions', function (InventorySoftwareLicense $l) {
                $buttons = [];
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="view" data-id="'.$l->id.'">View</button>';
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-primary/40 text-primary hover:bg-primary/10" data-action="assign" data-id="'.$l->id.'">Assign Seat</button>';
                $buttons[] = '<button type="button" class="text-xs font-semibold px-2 py-1 rounded border border-input hover:bg-muted" data-action="edit" data-id="'.$l->id.'">Edit</button>';

                return DataTableHtml::actions($buttons);
            })
            ->rawColumns(['license_info', 'license_type', 'seats_info', 'expiry_info', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Store a newly created license.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'max:50'],
            'license_type' => ['required', 'string', 'in:perpetual,subscription,concurrent,named_user,device'],
            'purchased_seats' => ['required', 'integer', 'gte:1'],
            'purchase_date' => ['nullable', 'date'],
            'purchase_cost' => ['nullable', 'numeric', 'gte:0'],
            'expiry_date' => ['nullable', 'date', 'after:today'],
            'renewal_date' => ['nullable', 'date', 'after:today'],
            'renewal_cost' => ['nullable', 'numeric', 'gte:0'],
            'license_key' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
        ]);

        $validated['license_no'] = $this->generateLicenseNumber();
        $validated['status'] = 'active';

        if ($request->hasFile('document')) {
            $validated['document_path'] = $request->file('document')->store('inventory/licenses', 'private');
        }
        unset($validated['document']);

        $license = InventorySoftwareLicense::create($validated);

        return response()->json([
            'message' => "License [{$license->name}] created successfully.",
            'license' => $license,
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Display the specified license with assignments.
     */
    public function show(InventorySoftwareLicense $license, Request $request): JsonResponse
    {
        $license->load(['assignments.employee', 'assignments.asset', 'activeAssignments']);

        // Only return license key if user has permission
        $canViewKeys = $request->user()?->can('inventory_licenses.view_keys') ?? false;
        if (! $canViewKeys) {
            $license->makeHidden('license_key');
        }

        return response()->json(['license' => $license]);
    }

    /**
     * Update the specified license.
     */
    public function update(InventorySoftwareLicense $license, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'max:50'],
            'purchased_seats' => ['required', 'integer', 'gte:1'],
            'purchase_date' => ['nullable', 'date'],
            'purchase_cost' => ['nullable', 'numeric', 'gte:0'],
            'expiry_date' => ['nullable', 'date'],
            'renewal_date' => ['nullable', 'date'],
            'renewal_cost' => ['nullable', 'numeric', 'gte:0'],
            'status' => ['required', 'string', 'in:active,expired,cancelled,suspended'],
            'license_key' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
        ]);

        // Check that purchased_seats is not less than active assignments
        $activeCount = $license->activeAssignments()->count();
        if ($validated['purchased_seats'] < $activeCount) {
            return response()->json([
                'message' => "Cannot reduce seats below active assignments. Current active: {$activeCount}",
            ], HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($request->hasFile('document')) {
            if ($license->document_path && Storage::disk('private')->exists($license->document_path)) {
                Storage::disk('private')->delete($license->document_path);
            }
            $validated['document_path'] = $request->file('document')->store('inventory/licenses', 'private');
        }
        unset($validated['document']);

        $license->update($validated);

        return response()->json([
            'message' => "License [{$license->name}] updated successfully.",
            'license' => $license->fresh(),
        ]);
    }

    /**
     * Assign a license seat to an employee or asset.
     */
    public function assignSeat(InventorySoftwareLicense $license, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'required_without:asset_id', 'integer', 'exists:employees,id'],
            'asset_id' => ['nullable', 'required_without:employee_id', 'integer', 'exists:inventory_assets,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $employee = $validated['employee_id'] ? Employee::find($validated['employee_id']) : null;
        $asset = $validated['asset_id'] ? InventoryAsset::find($validated['asset_id']) : null;

        $assignment = $this->licenseService->assignSeat(
            license: $license,
            assignedBy: $user,
            employee: $employee,
            asset: $asset,
            notes: $validated['notes'] ?? null
        );

        return response()->json([
            'message' => 'License seat assigned successfully.',
            'assignment' => $assignment,
        ], HttpResponse::HTTP_CREATED);
    }

    /**
     * Revoke a license seat assignment.
     */
    public function revokeSeat(InventorySoftwareLicenseAssignment $assignment, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user() ?? (app()->environment('local', 'testing') ? User::first() : null);

        $revoked = $this->licenseService->revokeSeat(
            assignment: $assignment,
            revokedBy: $user,
            notes: $validated['notes'] ?? null
        );

        return response()->json([
            'message' => 'License seat revoked successfully.',
            'assignment' => $revoked,
        ]);
    }

    /**
     * Get expiring licenses.
     */
    public function expiring(Request $request): JsonResponse
    {
        $days = $request->integer('days', 30);
        $licenses = $this->licenseService->getExpiringSoon($days);

        return response()->json([
            'days' => $days,
            'count' => $licenses->count(),
            'licenses' => $licenses,
        ]);
    }

    /**
     * Generate a unique license number.
     */
    protected function generateLicenseNumber(): string
    {
        try {
            return $this->idSequenceService->next('inventory_license');
        } catch (\Throwable) {
            return 'LIC-'.now()->format('Y').'-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }
    }
}
