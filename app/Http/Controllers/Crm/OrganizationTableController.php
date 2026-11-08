<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\OrganizationTableFilterRequest;
use App\Models\Organization;
use App\Services\Crm\OrganizationTableQuery;
use App\Support\DataTableHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class OrganizationTableController extends Controller
{
    public function __invoke(OrganizationTableFilterRequest $request, OrganizationTableQuery $tableQuery): JsonResponse
    {
        $this->authorize('viewAny', Organization::class);

        $filters = $request->filters();
        $organizations = $tableQuery->baseQuery($request->user());
        $organizations = $tableQuery->applyFilters($organizations, $filters);

        return DataTables::eloquent($organizations)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->addColumn('name', fn (Organization $organization) => DataTableHtml::personLink('/crm/organizations/'.$organization->id, (string) ($organization->name ?? '—'), $organization->email ?: $organization->number))
            ->editColumn('industry', fn (Organization $organization) => $organization->industry ?: '—')
            ->editColumn('city', fn (Organization $organization) => $organization->city ?: '—')
            ->addColumn('contacts', fn (Organization $organization) => (string) ($organization->contacts_count ?? 0))
            ->addColumn('customers', fn (Organization $organization) => (string) ($organization->customers_count ?? 0))
            ->editColumn('created_at', fn (Organization $organization) => DataTableHtml::shortDate($organization->created_at))
            ->addColumn('actions', fn (Organization $organization) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/organizations/'.$organization->id, 'View organization'),
            ]))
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
            ->orderColumn('name', 'name $1')
            ->orderColumn('industry', 'industry $1')
            ->orderColumn('city', 'city $1')
            ->orderColumn('contacts', 'contacts_count $1')
            ->orderColumn('customers', 'customers_count $1')
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['name', 'actions'])
            ->only(['name', 'industry', 'city', 'contacts', 'customers', 'created_at', 'actions'])
            ->toJson();
    }
}
