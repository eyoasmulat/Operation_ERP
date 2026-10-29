<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\DataTableHtml;
use App\Support\StatusTones;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class CustomerTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        $status = trim((string) $request->query('status', ''));
        $partyType = trim((string) $request->query('party_type', ''));
        $ownerId = $request->integer('owner_id') ?: null;

        $customers = Customer::query()->accessibleBy($request->user(), 'crm_customers.view')
            ->with(['organization:id,name', 'contact:id,first_name,last_name', 'owner:id,name'])
            ->when($ownerId !== null, fn (Builder $q) => $q->where('owner_id', $ownerId))
            ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($partyType !== '', fn (Builder $q) => $q->where('party_type', $partyType))
            ->orderByDesc('id');

        return DataTables::eloquent($customers)
            ->addColumn('party', fn (Customer $customer) => DataTableHtml::personLink('/crm/customers/'.$customer->id, $customer->displayName(), $customer->number, true))
            ->editColumn('party_type', fn (Customer $customer) => StatusTones::humanize($customer->party_type?->value ?? '—'))
            ->addColumn('owner', fn (Customer $customer) => $customer->owner?->name ?? '—')
            ->editColumn('status', function (Customer $customer): string {
                $value = $customer->status->value;

                return DataTableHtml::badge(StatusTones::humanize($value), $value === 'active' ? 'emerald' : 'slate');
            })
            ->editColumn('created_at', fn (Customer $customer) => DataTableHtml::shortDate($customer->created_at))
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
            ->orderColumn('created_at', 'created_at $1')
            ->rawColumns(['party', 'status'])
            ->only(['party', 'party_type', 'owner', 'status', 'created_at'])
            ->toJson();
    }
}
