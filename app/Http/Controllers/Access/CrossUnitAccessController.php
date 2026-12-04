<?php

namespace App\Http\Controllers\Access;

use App\Authorization\PermissionDefinition;
use App\Authorization\PermissionRegistry;
use App\Authorization\UnitLeadScope;
use App\Http\Requests\Access\StoreCrossUnitAccessRequest;
use App\Models\OrganizationalUnit;
use App\Models\OrganizationalUnitAccessGrant;
use App\Services\Access\AccessGrantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CrossUnitAccessController extends AccessController
{
    public function __construct(
        private readonly AccessGrantService $grants,
        private readonly PermissionRegistry $registry,
        private readonly UnitLeadScope $leadScope,
    ) {}

    public function index(Request $request): Response
    {
        abort_if($this->leadScope->hasLeadScope($request->user()), 403);

        return Inertia::render('access/cross-unit/index', [
            'grants' => OrganizationalUnitAccessGrant::query()
                ->with(['granteeUnit:id,name', 'targetUnit:id,name', 'permission:id,name'])
                ->latest('id')
                ->limit(200)
                ->get()
                ->map(fn (OrganizationalUnitAccessGrant $grant) => [
                    'id' => $grant->id,
                    'grantee' => $grant->granteeUnit?->name,
                    'target' => $grant->targetUnit?->name,
                    'permission' => $grant->permission->name,
                    'include_descendants' => $grant->include_descendants,
                    'reason' => $grant->reason,
                    'expires_at' => $grant->expires_at?->toIso8601String(),
                    'status' => $grant->activityStatus(),
                ])->all(),
            'units' => OrganizationalUnit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($unit) => ['id' => $unit->id, 'name' => $unit->name])->all(),
            // Critical and sensitive permissions cannot cross departments, so they are not offered.
            'permissions' => array_values(array_map(
                fn (PermissionDefinition $d) => ['name' => $d->name, 'description' => $d->description],
                array_filter($this->registry->all(), fn (PermissionDefinition $d) => ! $d->critical && ! $d->sensitive),
            )),
        ]);
    }

    public function store(StoreCrossUnitAccessRequest $request): RedirectResponse
    {
        abort_if($this->leadScope->hasLeadScope($request->user()), 403);

        $data = $request->validated();

        try {
            $this->grants->allowCrossUnitAccess(
                OrganizationalUnit::query()->findOrFail($data['grantee_unit_id']),
                OrganizationalUnit::query()->findOrFail($data['target_unit_id']),
                $data['permission'],
                $data['reason'],
                (bool) ($data['include_descendants'] ?? true),
                $this->toCarbon($data['expires_at'] ?? null),
                $request->user(),
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Cross-department access added.');
    }

    public function revoke(Request $request, OrganizationalUnitAccessGrant $grant): RedirectResponse
    {
        abort_if($this->leadScope->hasLeadScope($request->user()), 403);

        if ($grant->revoked_at === null) {
            $this->grants->revokeCrossUnitAccess($grant, $request->user());
        }

        return back()->with('status', 'Cross-department access revoked.');
    }
}
