<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Access\AccessController;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\ResourceShare;
use App\Models\User;
use App\Services\Access\AccessGrantService;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class EmployeeShareController extends AccessController
{
    private const SHAREABLE = ['employees.view', 'employees.update'];

    public function __construct(private readonly AccessGrantService $grants) {}

    public function store(Request $request, EmployeeProfile $employee): RedirectResponse
    {
        $type = $request->input('grantee_type');

        $data = $request->validate([
            'grantee_type' => [
                'required',
                Rule::in([
                    ResourceShare::GRANTEE_USER,
                    ResourceShare::GRANTEE_UNIT,
                ]),
            ],
            'grantee_id' => [
                'required',
                'integer',
                Rule::exists(
                    $type === ResourceShare::GRANTEE_UNIT
                        ? 'organizational_units'
                        : 'users',
                    'id'
                ),
            ],
            'permission' => ['required', Rule::in(self::SHAREABLE)],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        abort_unless(
            $request->user()->can($data['permission'], $employee),
            403
        );

        $grantee = $data['grantee_type'] === ResourceShare::GRANTEE_UNIT
            ? OrganizationalUnit::query()->findOrFail($data['grantee_id'])
            : User::query()->findOrFail($data['grantee_id']);

        try {
            $this->grants->share(
                $employee,
                $grantee,
                $data['permission'],
                $this->toCarbon($data['expires_at'] ?? null),
                $request->user()
            );
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Record shared.');
    }

    /**
     * Server-side rows for the Access and sharing table.
     */
    public function data(Request $request, EmployeeProfile $employee): JsonResponse
    {
        $shares = ResourceShare::query()
            ->where('shareable_type', $employee->getMorphClass())
            ->where('shareable_id', $employee->getKey())
            ->with('permission:id,name')
            ->latest('id')
            ->get();

        $users = User::query()
            ->whereIn(
                'id',
                $shares
                    ->where('grantee_type', ResourceShare::GRANTEE_USER)
                    ->pluck('grantee_id')
            )
            ->pluck('name', 'id');

        $units = OrganizationalUnit::query()
            ->whereIn(
                'id',
                $shares
                    ->where('grantee_type', ResourceShare::GRANTEE_UNIT)
                    ->pluck('grantee_id')
            )
            ->pluck('name', 'id');

        $tone = fn (string $status): string => match ($status) {
            'active' => 'green',
            'scheduled' => 'amber',
            default => 'slate',
        };

        $rows = $shares->map(fn (ResourceShare $share) => (object) [
            'id' => $share->id,

            'grantee' => $share->grantee_type === ResourceShare::GRANTEE_USER
                ? ($users[$share->grantee_id] ?? 'Unknown person')
                : 'Unit: '.($units[$share->grantee_id] ?? 'Unknown unit'),

            'permission' => $share->permission->name,
            'expires_at' => $share->expires_at?->format('Y-m-d H:i') ?? 'No expiry',
            'status' => $share->activityStatus(),
        ])->values();

        $revokeIcon = '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            .'<path d="M9 12l2 2 4-4"/>'
            .'<circle cx="12" cy="12" r="10"/>'
            .'</svg>';

        return DataTables::collection($rows)
            ->editColumn(
                'grantee',
                fn ($row) => '<span class="font-semibold text-foreground">'
                    .e($row->grantee)
                    .'</span>'
            )
            ->editColumn(
                'permission',
                fn ($row) => '<span class="font-mono text-xs text-muted-foreground">'
                    .e($row->permission)
                    .'</span>'
            )
            ->editColumn(
                'status',
                fn ($row) => DataTableHtml::badge(
                    ucfirst($row->status),
                    $tone($row->status)
                )
            )
            ->addColumn(
                'actions',
                fn ($row) => in_array(
                    $row->status,
                    ['active', 'scheduled'],
                    true
                )
                    ? DataTableHtml::actions([
                        DataTableHtml::iconAction(
                            'revoke-share',
                            $revokeIcon,
                            'Revoke access',
                            [
                                'id' => $row->id,
                                'name' => $row->grantee,
                            ],
                            'danger'
                        ),
                    ])
                    : ''
            )
            ->rawColumns([
                'grantee',
                'permission',
                'status',
                'actions',
            ])
            ->only([
                'grantee',
                'permission',
                'expires_at',
                'status',
                'actions',
            ])
            ->toJson();
    }

    public function revoke(
        Request $request,
        EmployeeProfile $employee,
        ResourceShare $share
    ): RedirectResponse {
        abort_unless(
            $share->shareable_type === $employee->getMorphClass()
                && (int) $share->shareable_id === (int) $employee->getKey(),
            404
        );

        if ($share->revoked_at === null) {
            $this->grants->revokeShare($share, $request->user());
        }

        return back()->with('status', 'Share revoked.');
    }
}
