<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\CustomerTableFilterRequest;
use App\Models\Customer;
use App\Services\Crm\CustomerTableQuery;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class CustomerTableController extends Controller
{
    public function __invoke(CustomerTableFilterRequest $request, CustomerTableQuery $tableQuery): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        $filters = $request->filters();
        $customers = $tableQuery->baseQuery($request->user());
        $customers = $tableQuery->applyFilters($customers, $filters);

        return DataTables::eloquent($customers)
            ->filter(function ($query) use ($tableQuery, $request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword && ! $request->has('columns')) {
                    $tableQuery->applySearch($query, $keyword);
                }
            }, true)
            ->addColumn('party', fn (Customer $customer) => DataTableHtml::personLink('/crm/customers/'.$customer->id, $customer->displayName(), $customer->number, true))
            ->editColumn('party_type', fn (Customer $customer) => StatusTones::humanize($customer->party_type?->value ?? (string) $customer->party_type))
            ->addColumn('owner', fn (Customer $customer) => $customer->owner?->name ?? '—')
            ->editColumn('status', function (Customer $customer): string {
                $value = $customer->status?->value ?? (string) $customer->status;

                return DataTableHtml::badge(StatusTones::humanize($value), $value === 'active' ? 'emerald' : 'slate');
            })
            ->editColumn('created_at', fn (Customer $customer) => DataTableHtml::shortDate($customer->created_at))
            ->addColumn('actions', fn (Customer $customer) => DataTableHtml::actions([
                DataTableHtml::eyeLink('/crm/customers/'.$customer->id, 'View customer'),
            ]))
            ->filterColumn('party', function ($query, string $keyword): void {
                $like = '%'.Str::lower($keyword).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereHas('organization', fn (Builder $org) => $org->whereRaw('LOWER(name) LIKE ?', [$like]))
                        ->orWhereHas('contact', function (Builder $contact) use ($like): void {
                            $contact->whereRaw('LOWER(first_name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(last_name) LIKE ?', [$like]);
                        })
                        ->orWhereRaw('LOWER(number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(notes) LIKE ?', [$like]);
                });
            })
            ->orderColumn('party', 'number $1')
            ->orderColumn('party_type', 'party_type $1')
            ->orderColumn('status', 'status $1')
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['party', 'status', 'actions'])
            ->only(['party', 'party_type', 'owner', 'status', 'created_at', 'actions'])
            ->toJson();
    }
}
