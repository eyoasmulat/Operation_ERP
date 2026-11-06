<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class OrganizationTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Organization::class);

        $industry = trim((string) $request->query('industry', ''));
        $city = trim((string) $request->query('city', ''));

        $organizations = Organization::query()->accessibleBy($request->user(), 'crm_organizations.view')
            ->withCount(['contacts', 'customers'])
            ->when($industry !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('industry', $industry)->orWhere('industry_id', $industry)))
            ->when($city !== '', fn ($q) => $q->where('city', $city))
            ->orderBy('name');

        return DataTables::eloquent($organizations)
            ->editColumn('name', fn (Organization $organization) => DataTableHtml::personLink('/crm/organizations/'.$organization->id, (string) ($organization->name ?? '—'), $organization->email ?: $organization->number))
            ->editColumn('industry', fn (Organization $organization) => $organization->industry ?: '—')
            ->editColumn('city', fn (Organization $organization) => $organization->city ?: '—')
            ->addColumn('contacts', fn (Organization $organization) => (string) $organization->contacts_count)
            ->addColumn('customers', fn (Organization $organization) => (string) $organization->customers_count)
            ->filterColumn('name', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(industry) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(city) LIKE ?', [$like]);
                });
            })
            ->orderColumn('contacts', 'contacts_count $1')
            ->orderColumn('customers', 'customers_count $1')
            ->rawColumns(['name'])
            ->only(['name', 'industry', 'city', 'contacts', 'customers'])
            ->toJson();
    }
}
