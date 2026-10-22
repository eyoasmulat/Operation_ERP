<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class OrganizationTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Organization::class);

        $organizations = Organization::query()->accessibleBy($request->user(), 'crm_organizations.view')
            ->with(['customers:id,organization_id,number'])
            ->orderBy('name');

        return DataTables::eloquent($organizations)
            ->editColumn('number', fn (Organization $organization) => '<a data-inertia-link href="/crm/organizations/'.e((string) $organization->id).'" class="font-medium text-brand-teal hover:text-brand-teal-hover">'
                .e($organization->number).'</a>')
            ->editColumn('name', fn (Organization $organization) => $organization->name ?? '—')
            ->editColumn('city', fn (Organization $organization) => $organization->city ?? '—')
            ->editColumn('email', fn (Organization $organization) => $organization->email ?? '—')
            ->addColumn('customer', fn (Organization $organization) => $organization->customers->first()?->number ?? '—')
            ->filterColumn('number', function ($query, string $keyword): void {
                $query->whereRaw('LOWER(number) LIKE ?', ['%'.Str::lower($keyword).'%']);
            })
            ->filterColumn('name', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(city) LIKE ?', [$like]);
                });
            })
            ->orderColumn('customer', 'number $1')
            ->rawColumns(['number'])
            ->only(['number', 'name', 'city', 'email', 'customer'])
            ->toJson();
    }
}
